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

namespace block_matrixchat\external;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../matrix_test_helper_trait.php');

use block_matrixchat\local\chat_exception;
use block_matrixchat\local\notification_preferences;
use block_matrixchat\matrix_test_helper_trait;
use core_external\external_api;

/**
 * Tests for the external functions.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\external\chat_function::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\external\edit_message::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\external\get_messages::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\external\get_updates::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\external\mark_read::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\external\react::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\external\redact_event::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\external\send_message::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\external\set_notifications::class)]
final class external_functions_test extends \advanced_testcase {
    use matrix_test_helper_trait;

    /** @var string Room id of course A. */
    protected const ROOM_A = '!roomA:example.org';
    /** @var string Room id of course B. */
    protected const ROOM_B = '!roomB:example.org';

    /**
     * Reset the mocked client.
     */
    protected function tearDown(): void {
        $this->reset_matrix_mock();
        parent::tearDown();
    }

    /**
     * Create a course with a room and an enrolled student with a Matrix id.
     *
     * @param string $roomid Room id.
     * @return array{0: \stdClass, 1: \stdClass} Course and student.
     */
    protected function create_course_and_student(string $roomid): array {
        $course = $this->create_course_with_room($roomid);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        return [$course, $student];
    }

    /**
     * The full round trip: history, send, updates, with validated return structures.
     */
    public function test_round_trip(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        [$course, $student] = $this->create_course_and_student(self::ROOM_A);
        $this->setUser($student);

        $this->mock_matrix(array_merge($this->session_responses(self::ROOM_A), [
            $this->json(200, [
                'chunk' => [$this->text_event('$old', '@other:example.org', 'Hello', 1700000000)],
                'start' => 'newest',
                'end' => 'older',
            ]),
            $this->json(200, ['joined' => ['@student:example.org' => [], '@other:example.org' => []]]),
            $this->json(200, ['event_id' => '$old']),
            $this->json(200, ['event_id' => '$sent']),
            $this->json(200, [
                'chunk' => [$this->text_event('$sent', '@student:example.org', 'Hi there', 1700000100)],
                'start' => 'newest',
                'end' => 'newer',
            ]),
        ]));

        $result = external_api::clean_returnvalue(
            get_messages::execute_returns(),
            get_messages::execute($course->id, '', 0),
        );
        $this->assertSame('older', $result['before']);
        $this->assertSame('newest', $result['since']);
        $this->assertSame('$old', $result['readmarker']);
        $this->assertStringEndsWith('/account_data/m.fully_read', $this->history[5]['request']->getUri()->getPath());
        $this->assertSame(['name' => 'Course room', 'membercount' => 2], $result['room']);
        $this->assertTrue($result['canpost']);
        $this->assertCount(1, $result['messages']);
        $this->assertSame('$old', $result['messages'][0]['id']);
        $this->assertFalse($result['messages'][0]['isown']);
        $this->assertFalse($result['messages'][0]['editable']);
        $this->assertArrayNotHasKey('text', $result['messages'][0]);
        $this->assertTrue($result['canedit']);

        $result = external_api::clean_returnvalue(
            send_message::execute_returns(),
            send_message::execute($course->id, "Hi there\r\n", 'txn123'),
        );
        $this->assertSame('$sent', $result['eventid']);

        $result = external_api::clean_returnvalue(
            get_updates::execute_returns(),
            get_updates::execute($course->id, 'newest'),
        );
        $this->assertSame('newer', $result['since']);
        $this->assertCount(1, $result['messages']);
        $this->assertTrue($result['messages'][0]['isown']);
        $this->assertSame('Hi there', $result['messages'][0]['html']);
        $this->assertTrue($result['messages'][0]['editable']);
        $this->assertSame('Hi there', $result['messages'][0]['text']);

        $this->assertSame([], $result['reactions']);
        $this->assertSame([], $result['redactions']);

        $this->queue_responses([$this->json(200, new \stdClass())]);
        $result = external_api::clean_returnvalue(
            mark_read::execute_returns(),
            mark_read::execute($course->id, '$sent'),
        );
        $this->assertTrue($result['status']);

        $this->queue_responses([$this->json(200, ['event_id' => '$r'])]);
        $result = external_api::clean_returnvalue(react::execute_returns(), react::execute($course->id, '$old', '👍', 'txnr'));
        $this->assertSame('$r', $result['eventid']);

        $this->queue_responses([
            $this->json(200, ['event_id' => '$sent', 'sender' => '@student:example.org', 'type' => 'm.room.message']),
            $this->json(200, ['event_id' => '$x']),
        ]);
        $result = external_api::clean_returnvalue(
            redact_event::execute_returns(),
            redact_event::execute($course->id, '$sent', 'txnx'),
        );
        $this->assertSame('$x', $result['redactionid']);
        $request = $this->history[8]['request'];
        $this->assertStringEndsWith('/rooms/' . rawurlencode(self::ROOM_A) . '/read_markers', $request->getUri()->getPath());
        $this->assertSame(['m.fully_read' => '$sent', 'm.read' => '$sent'], json_decode((string) $request->getBody(), true));

        $this->queue_responses([
            $this->json(200, $this->text_event('$sent', '@student:example.org', 'Hi there', 1700000100)),
            $this->json(200, ['event_id' => '$e']),
        ]);
        $result = external_api::clean_returnvalue(
            edit_message::execute_returns(),
            edit_message::execute($course->id, '$sent', 'Hi there!', 'txne'),
        );
        $this->assertSame('$e', $result['eventid']);

        try {
            mark_read::execute($course->id, 'junk');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::INVALIDCURSOR, $e->errorcode);
        }
    }

    /**
     * A user who is enrolled in course A but not in course B cannot read room B through course B's id,
     * and a user enrolled in both only reaches the room of the course named in the call.
     */
    public function test_room_isolation(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        [$coursea, $student] = $this->create_course_and_student(self::ROOM_A);
        $courseb = $this->create_course_with_room(self::ROOM_B);
        $this->setUser($student);
        $this->mock_matrix([]);

        try {
            get_messages::execute($courseb->id);
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOTENROLLED, $e->errorcode);
        }
        $this->assertCount(0, $this->history);

        $this->getDataGenerator()->enrol_user($student->id, $courseb->id, 'student');
        $this->mock_matrix(array_merge($this->session_responses(self::ROOM_B), [
            $this->json(200, ['chunk' => [], 'start' => 's']),
            $this->json(200, ['joined' => []]),
            $this->json(404, ['errcode' => 'M_NOT_FOUND', 'error' => 'No read marker']),
        ]));
        get_messages::execute($courseb->id);
        $this->assertStringContainsString(rawurlencode(self::ROOM_B) . '/messages', $this->requested_uris()[3]);
        foreach ($this->requested_uris() as $uri) {
            $this->assertStringNotContainsString(rawurlencode(self::ROOM_A), $uri);
        }
    }

    /**
     * Users without the post capability cannot send, and parameters are validated.
     */
    public function test_send_message_access(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        [$course, $student] = $this->create_course_and_student(self::ROOM_A);
        $this->setUser($student);
        $this->mock_matrix([]);

        $roleid = $this->getDataGenerator()->create_role();
        $contextid = \context_course::instance($course->id)->id;
        assign_capability('block/matrixchat:post', CAP_PROHIBIT, $roleid, $contextid);
        role_assign($roleid, $student->id, $contextid);

        try {
            send_message::execute($course->id, 'Hello', 'txn');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOACCESS, $e->errorcode);
        }

        $this->expectException(\invalid_parameter_exception::class);
        send_message::execute($course->id, 'Hello', 'not valid!');
    }

    /**
     * Guests and users of a course without a room get the matching errors.
     */
    public function test_errors_before_matrix(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $this->mock_matrix([]);
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        try {
            get_updates::execute($course->id, 'cursor');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOTCONFIGURED, $e->errorcode);
        }

        $this->setUser(null);
        $this->expectException(\require_login_exception::class);
        get_updates::execute($course->id, 'cursor');
    }

    /**
     * Participants switch the notifications of a course chat off and on; outsiders cannot.
     */
    public function test_set_notifications(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $this->mock_matrix([]);
        [$course, $student] = $this->create_course_and_student(self::ROOM_A);
        $this->setUser($student);

        $result = external_api::clean_returnvalue(
            set_notifications::execute_returns(),
            set_notifications::execute($course->id, false),
        );
        $this->assertFalse($result['enabled']);
        $this->assertFalse(notification_preferences::is_enabled((int) $student->id, (int) $course->id));
        $this->assertSame([(int) $student->id], notification_preferences::get_muted_userids((int) $course->id));

        $result = set_notifications::execute($course->id, true);
        $this->assertTrue($result['enabled']);
        $this->assertSame([], notification_preferences::get_muted_userids((int) $course->id));
        $this->assertCount(0, $this->history, 'No homeserver request is needed');

        $outsider = $this->getDataGenerator()->create_user();
        $this->setUser($outsider);
        try {
            set_notifications::execute($course->id, false);
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOTENROLLED, $e->errorcode);
        }
        $this->assertTrue(notification_preferences::is_enabled((int) $outsider->id, (int) $course->id));
    }
}
