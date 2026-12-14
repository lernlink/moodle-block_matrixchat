<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace block_matrixchat\local;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../matrix_test_helper_trait.php');

use block_matrixchat\matrix_test_helper_trait;

/**
 * Tests for file uploads.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\local\upload_manager::class)]
final class upload_manager_test extends \advanced_testcase {
    use matrix_test_helper_trait;

    /** @var string Room id. */
    protected const ROOM = '!room:example.org';

    /** @var \stdClass The student. */
    protected \stdClass $student;

    /** @var \stdClass The course. */
    protected \stdClass $course;

    /**
     * Reset the mocked client.
     */
    protected function tearDown(): void {
        $this->reset_matrix_mock();
        parent::tearDown();
    }

    /**
     * Prepare a course chat for an enrolled student.
     *
     * @return course_chat
     */
    protected function prepare_chat(): course_chat {
        $this->configure_matrix();
        $this->course = $this->create_course_with_room(self::ROOM);
        $this->student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($this->student->id, $this->course->id, 'student');
        $this->set_matrix_userid($this->student, '@student:example.org');
        $this->setUser($this->student);
        return course_chat::for_course($this->course->id, $this->student);
    }

    /**
     * Write content to a temporary file and describe it like PHP's $_FILES does.
     *
     * @param string $name File name.
     * @param string $content Content.
     * @return array
     */
    protected function fake_upload(string $name, string $content): array {
        $path = make_request_directory() . '/' . md5($name);
        file_put_contents($path, $content);
        return ['name' => $name, 'type' => '', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)];
    }

    /**
     * A small PNG.
     *
     * @return string
     */
    protected function png(): string {
        $image = imagecreatetruecolor(4, 3);
        ob_start();
        imagepng($image);
        return ob_get_clean();
    }

    /**
     * Validation covers capability, size, type and PHP upload errors.
     */
    public function test_validate(): void {
        $this->resetAfterTest();
        $chat = $this->prepare_chat();
        $this->mock_matrix(array_merge($this->session_responses(self::ROOM), [
            $this->json(200, ['m.upload.size' => 2048]),
        ]));
        $manager = new upload_manager($chat);
        $this->assertTrue($manager->is_enabled());

        set_config('maxuploadsize', 4096, 'block_matrixchat');
        $this->assertSame(2048, $manager->get_max_bytes(), 'The homeserver limit wins when lower');
        $this->assertSame(4096, $manager->get_max_bytes(false));

        try {
            $manager->validate($this->fake_upload('big.png', str_repeat('x', 3000)));
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::FILETOOLARGE, $e->errorcode);
        }

        try {
            $manager->validate($this->fake_upload('script.exe', 'MZ'));
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::FILETYPENOTALLOWED, $e->errorcode);
        }

        try {
            $manager->validate(['name' => 'x.png', 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL, 'size' => 1]);
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::UPLOADFAILED, $e->errorcode);
        }

        try {
            $manager->validate(['name' => 'x.png', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0]);
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::FILETOOLARGE, $e->errorcode);
        }

        $manager->validate($this->fake_upload('notes.pdf', 'pdf'));

        $roleid = $this->getDataGenerator()->create_role();
        $contextid = \context_course::instance($this->course->id)->id;
        assign_capability('block/matrixchat:upload', CAP_PROHIBIT, $roleid, $contextid);
        role_assign($roleid, $this->student->id, $contextid);
        $this->assertFalse($manager->is_enabled());
        try {
            $manager->validate($this->fake_upload('notes.pdf', 'pdf'));
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOACCESS, $e->errorcode);
        }
    }

    /**
     * Images are uploaded and posted as m.image with dimensions, other files as m.file.
     */
    public function test_send(): void {
        $this->resetAfterTest();
        $chat = $this->prepare_chat();
        set_config('allowedfiletypes', 'image,.txt', 'block_matrixchat');
        $this->mock_matrix(array_merge($this->session_responses(self::ROOM), [
            $this->json(200, ['m.upload.size' => 1048576]),
            $this->json(200, ['content_uri' => 'mxc://matrix.example.org/img1']),
            $this->json(200, ['event_id' => '$img']),
            $this->json(200, ['content_uri' => 'mxc://matrix.example.org/txt1']),
            $this->json(200, ['event_id' => '$txt']),
            $this->json(200, ['content_uri' => 'mxc://matrix.example.org/fake']),
            $this->json(200, ['event_id' => '$fake']),
        ]));
        $manager = new upload_manager($chat);

        $this->assertSame('$img', $manager->send($this->fake_upload('Foto <1>.png', $this->png()), 'txn1'));
        $upload = $this->history[4]['request'];
        $this->assertSame('POST', $upload->getMethod());
        $this->assertSame('/_matrix/media/v3/upload', $upload->getUri()->getPath());
        $this->assertSame('image/png', $upload->getHeaderLine('Content-Type'));
        $this->assertSame('Bearer user-token', $upload->getHeaderLine('Authorization'));
        parse_str($upload->getUri()->getQuery(), $query);
        $this->assertSame('Foto 1.png', $query['filename']);
        $send = $this->history[5]['request'];
        $this->assertStringEndsWith('/send/m.room.message/txn1', $send->getUri()->getPath());
        $content = json_decode((string) $send->getBody(), true);
        $this->assertSame('m.image', $content['msgtype']);
        $this->assertSame('Foto 1.png', $content['body']);
        $this->assertSame('mxc://matrix.example.org/img1', $content['url']);
        $this->assertSame(['mimetype' => 'image/png', 'size' => strlen($this->png()), 'w' => 4, 'h' => 3], $content['info']);

        $this->assertSame('$txt', $manager->send($this->fake_upload('readme.txt', 'hello'), 'txn2'));
        $content = json_decode((string) $this->history[7]['request']->getBody(), true);
        $this->assertSame('m.file', $content['msgtype']);
        $this->assertSame('text/plain', $content['info']['mimetype']);
        $this->assertArrayNotHasKey('w', $content['info']);

        // A file named like an image but without image content is sent as a generic file.
        $this->assertSame('$fake', $manager->send($this->fake_upload('fake.png', 'not an image'), 'txn3'));
        $this->assertSame('application/octet-stream', $this->history[8]['request']->getHeaderLine('Content-Type'));
        $content = json_decode((string) $this->history[9]['request']->getBody(), true);
        $this->assertSame('m.file', $content['msgtype']);
    }

    /**
     * The accept attribute lists the extensions of the allowed types, or nothing when all are allowed.
     */
    public function test_get_accept(): void {
        $this->resetAfterTest();

        set_config('allowedfiletypes', '.pdf,.txt', 'block_matrixchat');
        $this->assertSame('.pdf,.txt', upload_manager::get_accept());

        set_config('allowedfiletypes', 'image', 'block_matrixchat');
        $accept = explode(',', upload_manager::get_accept());
        $this->assertContains('.png', $accept);
        $this->assertContains('.jpg', $accept);

        set_config('allowedfiletypes', '*', 'block_matrixchat');
        $this->assertSame('', upload_manager::get_accept());
    }
}
