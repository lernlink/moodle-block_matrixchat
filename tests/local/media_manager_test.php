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
 * Tests for the media proxy logic.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\local\media_manager::class)]
final class media_manager_test extends \advanced_testcase {
    use matrix_test_helper_trait;

    /** @var string Room id. */
    protected const ROOM = '!room:example.org';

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
        $course = $this->create_course_with_room(self::ROOM);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);
        return course_chat::for_course($course->id, $student);
    }

    /**
     * mxc URIs are parsed strictly.
     */
    public function test_parse_mxc(): void {
        $this->assertSame(
            ['server' => 'matrix.example.org', 'mediaid' => 'AbC_123-x'],
            media_manager::parse_mxc('mxc://matrix.example.org/AbC_123-x'),
        );
        $this->assertSame(
            ['server' => 'localhost:8008', 'mediaid' => 'id'],
            media_manager::parse_mxc('mxc://localhost:8008/id'),
        );
        $this->assertNull(media_manager::parse_mxc('https://matrix.example.org/id'));
        $this->assertNull(media_manager::parse_mxc('mxc://matrix.example.org/../etc'));
        $this->assertNull(media_manager::parse_mxc('mxc://matrix.example.org/id/extra'));
        $this->assertNull(media_manager::parse_mxc('mxc:///id'));
    }

    /**
     * Proxy URLs carry course, event and media and never the raw mxc URI.
     */
    public function test_build_url(): void {
        $url = media_manager::build_url(7, '$event', 'mxc://matrix.example.org/media1', 'Bild <1>.png', true);
        $this->assertInstanceOf(\moodle_url::class, $url);
        $this->assertStringContainsString('/blocks/matrixchat/media.php', $url->out(false));
        $this->assertSame('7', $url->get_param('course'));
        $this->assertSame('$event', $url->get_param('event'));
        $this->assertSame('matrix.example.org', $url->get_param('server'));
        $this->assertSame('media1', $url->get_param('media'));
        $this->assertSame('1', $url->get_param('thumb'));
        $this->assertStringNotContainsString('<', $url->get_param('name'));
        $this->assertNull(media_manager::build_url(7, '$event', 'http://evil/x', 'a', false));
    }

    /**
     * Media is served only when the event of the course room references it.
     */
    public function test_verify(): void {
        $this->resetAfterTest();
        $chat = $this->prepare_chat();
        $imageevent = $this->json(200, [
            'type' => 'm.room.message',
            'event_id' => '$img',
            'sender' => '@a:example.org',
            'content' => ['msgtype' => 'm.image', 'body' => 'cat.png', 'url' => 'mxc://matrix.example.org/cat'],
        ]);
        $this->mock_matrix(array_merge($this->session_responses(self::ROOM), [
            $imageevent,
            // Every (event, media) pair is verified once; the second lookup of $img is for another media id.
            $imageevent,
            $this->json(200, [
                'type' => 'm.room.message',
                'event_id' => '$text',
                'sender' => '@a:example.org',
                'content' => ['msgtype' => 'm.text', 'body' => 'no media here'],
            ]),
            $this->json(404, ['errcode' => 'M_NOT_FOUND', 'error' => 'Event not found.']),
        ]));
        $manager = new media_manager($chat);

        $content = $manager->verify('$img', 'matrix.example.org', 'cat');
        $this->assertSame('m.image', $content['msgtype']);
        $this->assertStringContainsString('/rooms/' . rawurlencode(self::ROOM) . '/event/%24img', $this->requested_uris()[3]);

        // Verified once per session: no second request for the same media.
        $manager->verify('$img', 'matrix.example.org', 'cat');
        $this->assertCount(4, $this->history);

        // Same event, other media: refused.
        try {
            $manager->verify('$img', 'matrix.example.org', 'dog');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOACCESS, $e->errorcode);
        }

        // An event without media: refused.
        try {
            $manager->verify('$text', 'matrix.example.org', 'cat');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOACCESS, $e->errorcode);
        }

        // Unknown event (e.g. from another room): refused.
        try {
            $manager->verify('$other', 'matrix.example.org', 'cat');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOACCESS, $e->errorcode);
        }

        // Malformed event ids never reach the homeserver.
        $count = count($this->history);
        try {
            $manager->verify('not-an-event', 'matrix.example.org', 'cat');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::INVALIDCURSOR, $e->errorcode);
        }
        $this->assertCount($count, $this->history);
    }

    /**
     * Downloads use the authenticated media API and fall back to the legacy one.
     */
    public function test_download_media(): void {
        $this->resetAfterTest();
        $chat = $this->prepare_chat();
        $this->mock_matrix(array_merge($this->session_responses(self::ROOM), [
            new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'image/png'], 'PNGDATA'),
            $this->json(404, ['errcode' => 'M_UNRECOGNIZED', 'error' => 'Unrecognized request']),
            new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'image/png'], 'LEGACY'),
            $this->json(404, ['errcode' => 'M_NOT_FOUND', 'error' => 'Not found']),
        ]));

        $response = $chat->download_media('matrix.example.org', 'cat', true);
        $this->assertSame('PNGDATA', (string) $response->getBody());
        $uri = $this->history[3]['request']->getUri();
        $this->assertSame('/_matrix/client/v1/media/thumbnail/matrix.example.org/cat', $uri->getPath());
        parse_str($uri->getQuery(), $query);
        $this->assertSame((string) media_manager::THUMB_WIDTH, $query['width']);
        $this->assertSame('scale', $query['method']);

        $response = $chat->download_media('matrix.example.org', 'cat', false);
        $this->assertSame('LEGACY', (string) $response->getBody());
        $this->assertSame(
            '/_matrix/client/v1/media/download/matrix.example.org/cat',
            $this->history[4]['request']->getUri()->getPath(),
        );
        $this->assertSame(
            '/_matrix/media/v3/download/matrix.example.org/cat',
            $this->history[5]['request']->getUri()->getPath(),
        );

        $this->expectException(matrix_api_exception::class);
        $chat->download_media('matrix.example.org', 'missing', false);
    }
}
