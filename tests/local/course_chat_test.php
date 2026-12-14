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
 * Tests for the course chat: access states, room isolation and room operations.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\local\course_chat::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\local\room_resolver::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\local\room::class)]
final class course_chat_test extends \advanced_testcase {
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
     * The status reflects configuration, capability, enrolment and Matrix account.
     */
    public function test_get_status(): void {
        $this->resetAfterTest();
        $this->mock_matrix([]);
        $generator = $this->getDataGenerator();

        $plain = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $plain->id, 'student');
        $this->assertSame(course_chat::STATUS_NOTCONFIGURED, course_chat::for_course($plain->id, $student)->get_status());

        $this->configure_matrix();
        $this->assertSame(course_chat::STATUS_NOTCONFIGURED, course_chat::for_course($plain->id, $student)->get_status());

        $course = $this->create_course_with_room(self::ROOM_A);
        $this->assertSame(course_chat::STATUS_NOACCESS, course_chat::for_course($course->id, $student)->get_status());

        $generator->enrol_user($student->id, $course->id, 'student');
        $this->assertSame(course_chat::STATUS_NOMATRIXUSER, course_chat::for_course($course->id, $student)->get_status());

        $this->set_matrix_userid($student, '@student:example.org');
        $this->assertSame(course_chat::STATUS_OK, course_chat::for_course($course->id, $student)->get_status());

        $suspended = $generator->create_user();
        $this->set_matrix_userid($suspended, '@suspended:example.org');
        $generator->enrol_user($suspended->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->assertSame(course_chat::STATUS_NOTENROLLED, course_chat::for_course($course->id, $suspended)->get_status());

        $admin = get_admin();
        $this->assertSame(course_chat::STATUS_NOTENROLLED, course_chat::for_course($course->id, $admin)->get_status());

        // Disabling the subsystem hides the chat again.
        set_config('enablecommunicationsubsystem', 0);
        $this->assertSame(course_chat::STATUS_NOTCONFIGURED, course_chat::for_course($course->id, $student)->get_status());
    }

    /**
     * The own sender has the same shape as senders of formatted messages, without contacting the homeserver.
     */
    public function test_get_self_sender(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $this->mock_matrix([]);
        $course = $this->create_course_with_room(self::ROOM_A);
        $student = $this->getDataGenerator()->create_user(['firstname' => 'Lena', 'lastname' => 'Schmidt']);
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@lena:example.org');

        $sender = course_chat::for_course($course->id, $student)->get_self_sender();

        $this->assertSame('@lena:example.org', $sender['matrixid']);
        $this->assertSame((int) $student->id, $sender['userid']);
        $this->assertSame('Lena Schmidt', $sender['name']);
        $this->assertNotEmpty($sender['avatarurl']);
        $this->assertSame([], $this->requested_uris());
    }

    /**
     * A user enrolled in two courses only ever reaches the room of the course they are in.
     */
    public function test_room_isolation(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $generator = $this->getDataGenerator();

        $coursea = $this->create_course_with_room(self::ROOM_A, 'Room A');
        $courseb = $this->create_course_with_room(self::ROOM_B, 'Room B');
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $coursea->id, 'student');
        $generator->enrol_user($student->id, $courseb->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);

        $this->mock_matrix([
            $this->json(200, ['access_token' => 'user-token']),
            $this->json(200, ['joined_rooms' => [self::ROOM_A, self::ROOM_B]]),
            $this->not_encrypted(),
            $this->json(200, ['chunk' => [$this->text_event('$a', '@x:example.org', 'In A', 1700000000)],
                'start' => 'sA', 'end' => 'eA']),
            $this->json(200, ['joined' => ['@student:example.org' => []]]),
        ]);

        $chata = course_chat::for_course($coursea->id, $student);
        $this->assertSame(self::ROOM_A, $chata->get_room()->roomid);
        $this->assertSame('Room A', $chata->get_room()->name);
        $page = $chata->fetch_history(null);
        $this->assertSame(['$a'], array_column($page['messages'], 'id'));
        $this->assertSame('sA', $page['since']);
        $this->assertSame('eA', $page['before']);
        $this->assertSame(['name' => 'Room A', 'membercount' => 1], $chata->get_room_summary());

        $uris = $this->requested_uris();
        $this->assertStringContainsString(rawurlencode(self::ROOM_A) . '/state/m.room.encryption', $uris[2]);
        $this->assertStringContainsString(rawurlencode(self::ROOM_A) . '/messages', $uris[3]);
        foreach ($uris as $uri) {
            $this->assertStringNotContainsString(rawurlencode(self::ROOM_B), $uri);
        }

        // The same user in course B reaches room B only; the token is reused, membership is checked per room.
        $this->mock_matrix([
            $this->json(200, ['joined_rooms' => [self::ROOM_A, self::ROOM_B]]),
            $this->not_encrypted(),
            $this->json(200, ['chunk' => [], 'start' => 'sB']),
            $this->json(200, ['joined' => []]),
        ]);
        $chatb = course_chat::for_course($courseb->id, $student);
        $this->assertSame(self::ROOM_B, $chatb->get_room()->roomid);
        $page = $chatb->fetch_history(null);
        $this->assertSame([], $page['messages']);
        $this->assertNull($page['before'], 'An empty page marks the start of the room');
        $this->assertStringContainsString(rawurlencode(self::ROOM_B) . '/messages', $this->requested_uris()[2]);
        foreach ($this->requested_uris() as $uri) {
            $this->assertStringNotContainsString(rawurlencode(self::ROOM_A), $uri);
        }
    }

    /**
     * A pending invitation is accepted on first use; the membership check is cached per session.
     */
    public function test_join_on_invite(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);

        $this->mock_matrix([
            $this->json(200, ['access_token' => 'user-token']),
            $this->json(200, ['joined_rooms' => []]),
            $this->json(200, ['room_id' => self::ROOM_A]),
            $this->not_encrypted(),
            $this->json(200, ['chunk' => [], 'start' => 's']),
            $this->json(200, ['joined' => []]),
            $this->json(200, ['chunk' => [], 'start' => 's']),
        ]);

        $chat = course_chat::for_course($course->id, $student);
        $chat->fetch_history(null);
        $chat->fetch_history(null);

        $uris = $this->requested_uris();
        $this->assertCount(7, $uris);
        $this->assertStringEndsWith('/_matrix/client/v3/joined_rooms', $uris[1]);
        $this->assertStringEndsWith('/_matrix/client/v3/join/' . rawurlencode(self::ROOM_A), $uris[2]);
        $this->assertSame('POST', $this->history[2]['request']->getMethod());
        $this->assertStringEndsWith('/state/m.room.encryption/', $uris[3]);
        $this->assertStringContainsString('/messages', $uris[4]);
        $this->assertStringContainsString('/joined_members', $uris[5]);
        $this->assertStringContainsString('/messages', $uris[6], 'The second page needs no membership check');
    }

    /**
     * A user the homeserver does not let in gets a "not member" error.
     */
    public function test_not_member(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);

        $this->mock_matrix([
            $this->json(200, ['access_token' => 'user-token']),
            $this->json(200, ['joined_rooms' => []]),
            $this->json(403, ['errcode' => 'M_FORBIDDEN', 'error' => 'You are not invited to this room.']),
        ]);

        $this->expectException(chat_exception::class);
        $this->expectExceptionMessage(get_string(chat_exception::NOTMEMBER, 'block_matrixchat'));
        course_chat::for_course($course->id, $student)->fetch_history(null);
    }

    /**
     * A rejected user token is replaced once and the call retried.
     */
    public function test_token_refresh_on_unknown_token(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);

        $this->mock_matrix([
            $this->json(200, ['access_token' => 'stale-token']),
            $this->json(200, ['joined_rooms' => [self::ROOM_A]]),
            $this->not_encrypted(),
            $this->json(401, ['errcode' => 'M_UNKNOWN_TOKEN', 'error' => 'expired']),
            $this->json(200, ['access_token' => 'fresh-token']),
            $this->json(200, ['event_id' => '$sent']),
        ]);

        $eventid = course_chat::for_course($course->id, $student)->send_text('Hello', 'txn1');

        $this->assertSame('$sent', $eventid);
        $this->assertSame('Bearer stale-token', $this->history[3]['request']->getHeaderLine('Authorization'));
        $this->assertSame('Bearer admin-token', $this->history[4]['request']->getHeaderLine('Authorization'));
        $this->assertSame('Bearer fresh-token', $this->history[5]['request']->getHeaderLine('Authorization'));
        $this->assertSame(
            ['msgtype' => 'm.text', 'body' => 'Hello'],
            json_decode((string) $this->history[5]['request']->getBody(), true),
        );
    }

    /**
     * A token rejected by the first request of a session (the membership check) is replaced as well.
     */
    public function test_token_refresh_during_membership_check(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);

        $this->mock_matrix([
            $this->json(200, ['access_token' => 'stale-token']),
            $this->json(401, ['errcode' => 'M_UNKNOWN_TOKEN', 'error' => 'Invalid access token passed.']),
            $this->json(200, ['access_token' => 'fresh-token']),
            $this->json(200, ['joined_rooms' => [self::ROOM_A]]),
            $this->not_encrypted(),
            $this->json(200, ['event_id' => '$sent']),
        ]);

        $eventid = course_chat::for_course($course->id, $student)->send_text('Hello', 'txn1');

        $this->assertSame('$sent', $eventid);
        $this->assertSame('Bearer stale-token', $this->history[1]['request']->getHeaderLine('Authorization'));
        $this->assertSame('Bearer admin-token', $this->history[2]['request']->getHeaderLine('Authorization'));
        $this->assertSame('Bearer fresh-token', $this->history[3]['request']->getHeaderLine('Authorization'));
        $this->assertSame('Bearer fresh-token', $this->history[5]['request']->getHeaderLine('Authorization'));
    }

    /**
     * Sending validates the body and the capability.
     */
    public function test_send_text_validation(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);
        $this->mock_matrix([]);
        $chat = course_chat::for_course($course->id, $student);

        try {
            $chat->send_text("  \n ", 'txn');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::EMPTYMESSAGE, $e->errorcode);
        }

        set_config('maxmessagelength', 5, 'block_matrixchat');
        try {
            $chat->send_text('Too long', 'txn');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::MESSAGETOOLONG, $e->errorcode);
        }

        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('block/matrixchat:post', CAP_PROHIBIT, $roleid, \context_course::instance($course->id)->id);
        role_assign($roleid, $student->id, \context_course::instance($course->id)->id);
        try {
            $chat->send_text('Hi', 'txn');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOACCESS, $e->errorcode);
        }
        $this->assertCount(0, $this->history, 'No request may reach the homeserver');
    }

    /**
     * Access errors are raised before any request is made.
     */
    public function test_require_access(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $this->mock_matrix([]);

        $outsider = $this->getDataGenerator()->create_user();
        try {
            course_chat::for_course($course->id, $outsider)->fetch_updates('cursor');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOACCESS, $e->errorcode);
        }

        try {
            course_chat::for_course($course->id, get_admin())->fetch_updates('cursor');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOTENROLLED, $e->errorcode);
        }

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        try {
            course_chat::for_course($course->id, $student)->fetch_updates('cursor');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOMATRIXUSER, $e->errorcode);
        }

        $this->set_matrix_userid($student, '@student:example.org');
        try {
            course_chat::for_course($course->id, $student)->fetch_updates('bad cursor!');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::INVALIDCURSOR, $e->errorcode);
        }
        try {
            course_chat::for_course($course->id, $student)->fetch_history('<script>');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::INVALIDCURSOR, $e->errorcode);
        }

        $this->assertCount(0, $this->history);
    }

    /**
     * Replies, reactions and deletions of own events.
     */
    public function test_react_reply_redact(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);

        $this->mock_matrix(array_merge($this->session_responses(self::ROOM_A), [
            $this->json(200, ['event_id' => '$reply']),
            $this->json(200, ['event_id' => '$reaction']),
            $this->json(200, ['event_id' => '$own', 'sender' => '@student:example.org', 'type' => 'm.room.message']),
            $this->json(200, ['event_id' => '$redaction']),
            $this->json(200, ['event_id' => '$foreign', 'sender' => '@other:example.org', 'type' => 'm.room.message']),
        ]));
        $chat = course_chat::for_course($course->id, $student);

        $this->assertSame('$reply', $chat->send_text('Yes', 'txn1', '$question'));
        $content = json_decode((string) $this->history[3]['request']->getBody(), true);
        $this->assertSame(['m.in_reply_to' => ['event_id' => '$question']], $content['m.relates_to']);

        $this->assertSame('$reaction', $chat->react('$question', '👍', 'txn2'));
        $request = $this->history[4]['request'];
        $this->assertStringContainsString('/send/m.reaction/txn2', $request->getUri()->getPath());
        $this->assertSame(
            ['m.relates_to' => ['rel_type' => 'm.annotation', 'event_id' => '$question', 'key' => '👍']],
            json_decode((string) $request->getBody(), true),
        );

        $this->assertSame('$redaction', $chat->redact('$own', 'txn3'));
        $this->assertStringContainsString('/event/%24own', $this->history[5]['request']->getUri()->getPath());
        $this->assertStringContainsString('/redact/%24own/txn3', $this->history[6]['request']->getUri()->getPath());

        try {
            $chat->redact('$foreign', 'txn4');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOTOWNEVENT, $e->errorcode);
        }
        $this->assertCount(8, $this->history, 'No redaction request for a foreign event');

        foreach (['', str_repeat('x', 40), "<script>", "a\x00b"] as $bad) {
            try {
                $chat->react('$question', $bad, 'txn5');
                $this->fail('Expected exception');
            } catch (chat_exception $e) {
                $this->assertSame(chat_exception::INVALIDREACTION, $e->errorcode);
            }
        }
        try {
            $chat->send_text('Yes', 'txn6', 'not an event');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::INVALIDCURSOR, $e->errorcode);
        }
        $this->assertCount(8, $this->history);
    }

    /**
     * Moderators delete messages of others with their own token; reactions of others and missing Matrix rights are refused.
     */
    public function test_moderation(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $teacher = $this->getDataGenerator()->create_user();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($teacher, '@teacher:example.org');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($teacher);

        $studentmessage = ['event_id' => '$msg', 'sender' => '@student:example.org', 'type' => 'm.room.message'];
        $this->mock_matrix(array_merge($this->session_responses(self::ROOM_A), [
            $this->json(200, $studentmessage),
            $this->json(200, ['event_id' => '$redaction']),
            $this->json(200, ['event_id' => '$reaction', 'sender' => '@student:example.org', 'type' => 'm.reaction']),
            $this->json(200, $studentmessage),
            $this->json(403, ['errcode' => 'M_FORBIDDEN', 'error' => 'You don\'t have permission to redact events']),
        ]));
        $chat = course_chat::for_course($course->id, $teacher);
        $this->assertTrue($chat->can_delete_any());

        $sink = $this->redirectEvents();
        $this->assertSame('$redaction', $chat->redact('$msg', 'txn1'));
        $this->assertStringContainsString('/redact/%24msg/txn1', $this->history[4]['request']->getUri()->getPath());
        $this->assertSame('Bearer user-token', $this->history[4]['request']->getHeaderLine('Authorization'));
        $events = $sink->get_events();
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\block_matrixchat\event\message_deleted::class, $events[0]);
        $this->assertSame((int) $student->id, (int) $events[0]->relateduserid);
        $this->assertTrue($events[0]->other['moderated']);
        $this->assertSame('$msg', $events[0]->other['eventid']);

        try {
            $chat->redact('$reaction', 'txn2');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOTOWNEVENT, $e->errorcode);
        }

        try {
            $chat->redact('$msg', 'txn3');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::MODERATIONFORBIDDEN, $e->errorcode);
        }
        $this->assertCount(8, $this->history);

        $this->assertFalse(course_chat::for_course($course->id, $student)->can_delete_any());
    }

    /**
     * Messages of the same second keep the order of the room, although the history arrives newest first.
     */
    public function test_fetch_history_order_within_a_second(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);

        $reply = $this->text_event('$reply', '@student:example.org', 'Me', 1700000060, [
            'm.relates_to' => ['m.in_reply_to' => ['event_id' => '$question']],
        ]);
        $this->mock_matrix(array_merge($this->session_responses(self::ROOM_A), [
            $this->json(200, ['chunk' => [
                $this->text_event('$later', '@student:example.org', 'Later', 1700000120),
                $reply,
                $this->text_event('$question', '@student:example.org', 'Who comes?', 1700000060),
                $this->text_event('$first', '@student:example.org', 'First', 1700000000),
            ], 'start' => 's', 'end' => 'e']),
            $this->json(200, ['joined' => []]),
        ]));

        $page = course_chat::for_course($course->id, $student)->fetch_history(null);
        $this->assertSame(['$first', '$question', '$reply', '$later'], array_column($page['messages'], 'id'));
    }

    /**
     * Updates are fetched forwards from the cursor and the cursor advances.
     */
    public function test_fetch_updates(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);

        $this->mock_matrix(array_merge($this->session_responses(self::ROOM_A), [
            $this->json(200, ['chunk' => [$this->text_event('$n', '@student:example.org', 'New', 1700000000)],
                'start' => 'c1', 'end' => 'c2']),
            $this->json(200, ['chunk' => [], 'start' => 'c2']),
            $this->json(200, ['joined' => []]),
        ]));

        $chat = course_chat::for_course($course->id, $student);
        $result = $chat->fetch_updates('c1');
        $this->assertSame(['$n'], array_column($result['messages'], 'id'));
        $this->assertTrue($result['messages'][0]['isown']);
        $this->assertSame('c2', $result['since']);

        $result = $chat->fetch_updates('c2');
        $this->assertSame([], $result['messages']);
        $this->assertSame('c2', $result['since'], 'Without an end token the cursor stays');

        parse_str($this->history[3]['request']->getUri()->getQuery(), $query);
        $this->assertSame('f', $query['dir']);
        $this->assertSame('c1', $query['from']);
        $this->assertSame((string) course_chat::MAX_PAGE_SIZE, $query['limit']);
    }

    /**
     * An end-to-end encrypted room is refused before any message is read or sent, on every call.
     */
    public function test_encrypted_room(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);

        $encryption = ['algorithm' => 'm.megolm.v1.aes-sha2'];
        $this->mock_matrix([
            $this->json(200, ['access_token' => 'user-token']),
            $this->json(200, ['joined_rooms' => [self::ROOM_A]]),
            $this->json(200, $encryption),
            $this->json(200, ['joined_rooms' => [self::ROOM_A]]),
            $this->json(200, $encryption),
        ]);
        $chat = course_chat::for_course($course->id, $student);

        foreach (['fetch_history', 'send_text'] as $method) {
            try {
                $method === 'fetch_history' ? $chat->fetch_history(null) : $chat->send_text('Hello', 'txn1');
                $this->fail('Expected exception');
            } catch (chat_exception $e) {
                $this->assertSame(chat_exception::ENCRYPTED, $e->errorcode);
            }
        }
        $uris = $this->requested_uris();
        $this->assertCount(5, $uris, 'Nothing is read or sent; the check is not cached');
        $this->assertStringEndsWith('/rooms/' . rawurlencode(self::ROOM_A) . '/state/m.room.encryption/', $uris[2]);
    }

    /**
     * Own plain text messages can be edited; messages of others, attachments, edits, deleted messages
     * and users without the capability are refused before anything is sent.
     */
    public function test_edit_text(): void {
        global $DB;
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);

        $own = $this->text_event('$own', '@student:example.org', 'Helo', 1700000000, [
            'm.relates_to' => ['m.in_reply_to' => ['event_id' => '$question']],
        ]);
        $image = $this->text_event('$image', '@student:example.org', 'photo.png', 1700000000, ['msgtype' => 'm.image']);
        $anedit = $this->text_event('$edit', '@student:example.org', '* Hello', 1700000000, [
            'm.new_content' => ['msgtype' => 'm.text', 'body' => 'Hello'],
            'm.relates_to' => ['rel_type' => 'm.replace', 'event_id' => '$own'],
        ]);
        $deleted = $this->text_event('$deleted', '@student:example.org', '', 1700000000);
        $deleted['content'] = [];
        $deleted['unsigned'] = ['redacted_because' => ['type' => 'm.room.redaction']];

        $this->mock_matrix(array_merge($this->session_responses(self::ROOM_A), [
            $this->json(200, $own),
            $this->json(200, ['event_id' => '$newedit']),
            $this->json(200, $this->text_event('$foreign', '@other:example.org', 'Hi', 1700000000)),
            $this->json(200, $image),
            $this->json(200, $anedit),
            $this->json(200, $deleted),
        ]));
        $chat = course_chat::for_course($course->id, $student);
        $this->assertTrue($chat->can_edit_own());

        $this->assertSame('$newedit', $chat->edit_text('$own', " Hello\r\nworld ", 'txn1'));
        $this->assertStringContainsString('/event/%24own', $this->history[3]['request']->getUri()->getPath());
        $request = $this->history[4]['request'];
        $this->assertStringContainsString('/send/m.room.message/txn1', $request->getUri()->getPath());
        $this->assertSame(
            [
                'msgtype' => 'm.text',
                'body' => "* Hello\nworld",
                'm.new_content' => ['msgtype' => 'm.text', 'body' => "Hello\nworld"],
                'm.relates_to' => ['rel_type' => 'm.replace', 'event_id' => '$own'],
            ],
            json_decode((string) $request->getBody(), true),
        );

        foreach (['$foreign', '$image', '$edit', '$deleted'] as $eventid) {
            try {
                $chat->edit_text($eventid, 'New text', 'txn2');
                $this->fail('Expected exception for ' . $eventid);
            } catch (chat_exception $e) {
                $this->assertSame(chat_exception::NOTEDITABLE, $e->errorcode);
            }
        }
        $this->assertCount(9, $this->history, 'Only the events were fetched, no edit was sent');

        // Validation happens before the homeserver is asked.
        foreach (['', "  \n "] as $empty) {
            try {
                $chat->edit_text('$own', $empty, 'txn3');
                $this->fail('Expected exception');
            } catch (chat_exception $e) {
                $this->assertSame(chat_exception::EMPTYMESSAGE, $e->errorcode);
            }
        }
        try {
            $chat->edit_text('not an event', 'Text', 'txn4');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::INVALIDCURSOR, $e->errorcode);
        }

        // Without the capability nothing is fetched or sent.
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('block/matrixchat:editown', CAP_PROHIBIT, $roleid, \context_course::instance($course->id));
        $chat = course_chat::for_course($course->id, $student);
        $this->assertFalse($chat->can_edit_own());
        try {
            $chat->edit_text('$own', 'New text', 'txn5');
            $this->fail('Expected exception');
        } catch (chat_exception $e) {
            $this->assertSame(chat_exception::NOACCESS, $e->errorcode);
        }
        $this->assertCount(9, $this->history);
    }
}
