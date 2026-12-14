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

namespace block_matrixchat\task;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../matrix_test_helper_trait.php');

use block_matrixchat\local\matrix_client;
use block_matrixchat\local\notification_preferences;
use block_matrixchat\matrix_test_helper_trait;

/**
 * Tests for the notification task.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\task\notify_new_messages::class)]
final class notify_new_messages_test extends \advanced_testcase {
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
     * Add the block to a course page.
     *
     * @param \stdClass $course The course.
     */
    protected function add_block(\stdClass $course): void {
        $this->getDataGenerator()->create_block('matrixchat', [
            'parentcontextid' => \context_course::instance($course->id)->id,
            'pagetypepattern' => 'course-view-*',
            'defaultregion' => 'side-pre',
        ]);
    }

    /**
     * The first run records the position, later runs notify everybody but the authors.
     */
    public function test_execute(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->configure_matrix();
        set_config('notificationsenabled', 1, 'block_matrixchat');
        // The task reports through mtrace().
        $this->expectOutputRegex('/notified 1 user/');

        $course = $this->create_course_with_room(self::ROOM, 'Course room');
        $this->add_block($course);
        $generator = $this->getDataGenerator();
        $author = $generator->create_user(['firstname' => 'Maria', 'lastname' => 'Mustermann']);
        $reader = $generator->create_user();
        $muted = $generator->create_user();
        $suspended = $generator->create_user();
        $generator->enrol_user($author->id, $course->id, 'student');
        $generator->enrol_user($reader->id, $course->id, 'student');
        $generator->enrol_user($muted->id, $course->id, 'student');
        notification_preferences::set_enabled((int) $muted->id, (int) $course->id, false);
        $generator->enrol_user($suspended->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->set_matrix_userid($author, '@maria:example.org');
        $this->set_matrix_userid($reader, '@reader:example.org');

        // A course without a block is ignored.
        $this->create_course_with_room('!other:example.org');

        $client = new matrix_client($this->homeserverurl, $this->mock_matrix([
            // First run: initialise the cursor.
            $this->json(200, ['chunk' => [$this->text_event('$old', '@maria:example.org', 'old', 1700000000)],
                'start' => 'pos1', 'end' => 'older']),
            // Second run: two new messages, one of them a redacted one that must not count.
            $this->json(200, [
                'chunk' => [
                    $this->text_event('$n1', '@maria:example.org', 'Hello <everyone>', 1700000100),
                    [
                        'type' => 'm.room.message', 'event_id' => '$gone', 'sender' => '@maria:example.org',
                        'origin_server_ts' => 1700000200000, 'content' => [],
                        'unsigned' => ['redacted_because' => []],
                    ],
                    $this->text_event('$n2', '@maria:example.org', 'Second message', 1700000300),
                ],
                'start' => 'pos1',
                'end' => 'pos2',
            ]),
            // Third run: nothing new.
            $this->json(200, ['chunk' => [], 'start' => 'pos2']),
        ]));
        $task = new notify_new_messages();
        $task->set_client($client);

        $sink = $this->redirectMessages();
        $task->execute();
        $this->assertSame(0, $sink->count(), 'The first run must not notify about history');
        $record = $DB->get_record('block_matrixchat_cursors', ['courseid' => $course->id]);
        $this->assertSame('pos1', $record->lastcursor);
        $this->assertSame(self::ROOM, $record->roomid);
        $this->assertCount(1, $this->history);
        $this->assertSame('Bearer admin-token', $this->history[0]['request']->getHeaderLine('Authorization'));

        $task->execute();
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages, 'Only the reader is notified: not the author, the muted or the suspended user');
        $this->assertEquals($reader->id, $messages[0]->useridto);
        $this->assertSame('block_matrixchat', $messages[0]->component);
        $this->assertSame('newmessage', $messages[0]->eventtype);
        $this->assertStringContainsString('2 new message', $messages[0]->subject);
        $this->assertStringContainsString($course->fullname, $messages[0]->subject);
        $this->assertStringContainsString('Maria Mustermann', $messages[0]->fullmessage);
        $this->assertStringContainsString('Second message', $messages[0]->fullmessage);
        $this->assertStringContainsString('course/view.php?id=' . $course->id, $messages[0]->contexturl);
        $this->assertSame('pos2', $DB->get_field('block_matrixchat_cursors', 'lastcursor', ['courseid' => $course->id]));
        parse_str($this->history[1]['request']->getUri()->getQuery(), $query);
        $this->assertSame('f', $query['dir']);
        $this->assertSame('pos1', $query['from']);

        $sink->clear();
        $task->execute();
        $this->assertSame(0, $sink->count());
        $this->assertCount(3, $this->history);

        // Disabled: no request at all.
        set_config('notificationsenabled', 0, 'block_matrixchat');
        $task->execute();
        $this->assertCount(3, $this->history);
        $sink->close();
    }
}
