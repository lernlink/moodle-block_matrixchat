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

use block_matrixchat\event\room_reset;
use block_matrixchat\matrix_test_helper_trait;
use core_communication\processor;
use core_communication\task\add_members_to_room_task;
use core_communication\task\update_room_task;

/**
 * Tests for the repair of course rooms that the homeserver does not know.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\local\room_repair::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\event\room_reset::class)]
final class room_repair_test extends \advanced_testcase {
    use matrix_test_helper_trait;

    /** @var string Room id of course A. */
    protected const ROOM_A = '!roomA:old.example.org';
    /** @var string Room id of course B. */
    protected const ROOM_B = '!roomB:old.example.org';

    /**
     * Reset the mocked client.
     */
    protected function tearDown(): void {
        $this->reset_matrix_mock();
        parent::tearDown();
    }

    /**
     * Id of the communication instance of a course.
     *
     * @param \stdClass $course The course.
     * @return int
     */
    protected function get_commid(\stdClass $course): int {
        global $DB;
        return (int) $DB->get_field('communication', 'id', [
            'instanceid' => $course->id,
            'component' => 'core_course',
            'instancetype' => 'coursecommunication',
        ], MUST_EXIST);
    }

    /**
     * Queued core_communication task classes for a communication instance.
     *
     * @param int $commid Id of the communication instance.
     * @return string[] Class names, sorted.
     */
    protected function get_queued_tasks(int $commid): array {
        global $DB;
        $classes = [];
        foreach ($DB->get_records('task_adhoc') as $task) {
            $iscommunication = str_starts_with(ltrim($task->classname, '\\'), 'core_communication\\task\\');
            $data = json_decode($task->customdata);
            if ($iscommunication && (int) ($data->commid ?? $data->id ?? 0) === $commid) {
                $classes[] = ltrim($task->classname, '\\');
            }
        }
        sort($classes);
        return $classes;
    }

    /**
     * Response of the admin room list.
     *
     * @return \GuzzleHttp\Psr7\Response
     */
    protected function room_list(): \GuzzleHttp\Psr7\Response {
        return $this->json(200, ['rooms' => [], 'total_rooms' => 0]);
    }

    /**
     * Response of the admin API for a room the server does not know.
     *
     * @return \GuzzleHttp\Psr7\Response
     */
    protected function room_not_found(): \GuzzleHttp\Psr7\Response {
        return $this->json(404, ['errcode' => 'M_NOT_FOUND', 'error' => 'Room not found']);
    }

    /**
     * Without stored rooms the homeserver is not asked at all.
     */
    public function test_scan_without_rooms(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $this->mock_matrix([]);
        $this->getDataGenerator()->create_course();

        $this->assertSame(['total' => 0, 'pending' => 0, 'missing' => []], (new room_repair())->scan());
        $this->assertCount(0, $this->history);
    }

    /**
     * Only rooms that the homeserver reports as unknown are listed.
     */
    public function test_scan(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $coursea = $this->create_course_with_room(self::ROOM_A);
        $courseb = $this->create_course_with_room(self::ROOM_B);
        $this->mock_matrix([
            $this->room_list(),
            $this->json(200, ['room_id' => self::ROOM_A]),
            $this->room_not_found(),
        ]);

        $result = (new room_repair())->scan();

        $this->assertSame(2, $result['total']);
        $this->assertSame(0, $result['pending']);
        $this->assertCount(1, $result['missing']);
        $missing = reset($result['missing']);
        $roomids = [$coursea->id => self::ROOM_A, $courseb->id => self::ROOM_B];
        $this->assertSame($roomids[$missing->courseid], $missing->roomid);
        $this->assertTrue($missing->active);

        $this->assertCount(3, $this->history);
        $this->assertSame('/_synapse/admin/v1/rooms', $this->history[0]['request']->getUri()->getPath());
        $this->assertSame('limit=1', $this->history[0]['request']->getUri()->getQuery());
        foreach ($this->history as $entry) {
            $this->assertSame('GET', $entry['request']->getMethod());
            $this->assertSame('Bearer admin-token', $entry['request']->getHeaderLine('Authorization'));
        }
    }

    /**
     * Answers that do not say "room not found" abort the scan instead of counting as missing rooms.
     *
     * @param array $responses Status and body of the responses of the homeserver, in order.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unusable_answers_provider')]
    public function test_repair_changes_nothing_without_a_clear_answer(array $responses): void {
        global $DB;
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $commid = $this->get_commid($course);
        $this->mock_matrix(array_map(fn(array $r) => $this->json($r[0], $r[1]), $responses));

        try {
            (new room_repair())->repair();
            $this->fail('Expected an exception');
        } catch (chat_exception $e) {
            $this->assertSame(self::ROOM_A, $DB->get_field('matrix_room', 'roomid', ['commid' => $commid]));
            $this->assertSame([], $this->get_queued_tasks($commid));
        }
    }

    /**
     * Data provider for {@see self::test_repair_changes_nothing_without_a_clear_answer()}.
     *
     * @return array
     */
    public static function unusable_answers_provider(): array {
        $list = [200, ['rooms' => [], 'total_rooms' => 0]];
        return [
            'token rejected' => [[[401, ['errcode' => 'M_UNKNOWN_TOKEN', 'error' => 'Invalid access token passed.']]]],
            'not a server admin' => [[[403, ['errcode' => 'M_FORBIDDEN', 'error' => 'You are not a server admin']]]],
            'room list is not the admin API' => [[[200, ['something' => 'else']]]],
            'admin API hidden by a proxy' => [[$list, [404, []]]],
            'endpoint unknown' => [[$list, [404, ['errcode' => 'M_UNRECOGNIZED', 'error' => 'Unrecognized request']]]],
            'server error' => [[$list, [500, ['errcode' => 'M_UNKNOWN', 'error' => 'Internal server error']]]],
        ];
    }

    /**
     * A missing room is forgotten, its members are queued again and the failing tasks are removed.
     */
    public function test_repair(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->configure_matrix();
        $generator = $this->getDataGenerator();

        $missing = $this->create_course_with_room(self::ROOM_A);
        $healthy = $this->create_course_with_room(self::ROOM_B);
        $missingid = $this->get_commid($missing);
        $healthyid = $this->get_commid($healthy);

        $student = $generator->create_user();
        $leaving = $generator->create_user();
        $other = $generator->create_user();
        $generator->enrol_user($student->id, $missing->id, 'student');
        $generator->enrol_user($other->id, $healthy->id, 'student');
        // The enrolment observers of core queued their own rows and tasks; start from a defined state.
        $DB->delete_records('communication_user');
        $DB->delete_records('task_adhoc');
        $DB->insert_record('communication_user', ['commid' => $missingid, 'userid' => $student->id, 'synced' => 1, 'deleted' => 0]);
        $DB->insert_record('communication_user', ['commid' => $missingid, 'userid' => $leaving->id, 'synced' => 1, 'deleted' => 1]);
        $DB->insert_record('communication_user', ['commid' => $healthyid, 'userid' => $other->id, 'synced' => 1, 'deleted' => 0]);
        // Tasks that fail against the new server, one of them for the healthy course.
        \core_communication\task\remove_members_from_room::queue(processor::load_by_id($missingid));
        update_room_task::queue(processor::load_by_id($healthyid));

        // The scan asks for the rooms in the order of the course names.
        $names = $DB->get_records_menu('course', null, 'fullname, id', 'id, fullname');
        $responses = [$this->room_list()];
        foreach (array_keys($names) as $courseid) {
            if ((int) $courseid === (int) $missing->id) {
                $responses[] = $this->room_not_found();
            } else if ((int) $courseid === (int) $healthy->id) {
                $responses[] = $this->json(200, ['room_id' => self::ROOM_B]);
            }
        }
        $this->mock_matrix($responses);

        $sink = $this->redirectEvents();
        $reset = (new room_repair())->repair();
        $events = array_filter($sink->get_events(), fn($event) => $event instanceof room_reset);
        $sink->close();

        $this->assertCount(1, $reset);
        $this->assertSame((int) $missing->id, reset($reset)->courseid);

        // The room id is gone, the member is waiting for the new room, the pending removal is dropped.
        $this->assertNull($DB->get_field('matrix_room', 'roomid', ['commid' => $missingid]));
        $rows = $DB->get_records('communication_user', ['commid' => $missingid], '', 'userid, synced, deleted');
        $this->assertSame([(int) $student->id], array_map('intval', array_keys($rows)));
        $this->assertEquals(0, $rows[$student->id]->synced);
        $this->assertEquals(0, $rows[$student->id]->deleted);

        // The failing task is replaced by the tasks that create the room and add the members.
        $this->assertSame(
            [add_members_to_room_task::class, update_room_task::class],
            $this->get_queued_tasks($missingid),
        );

        $this->mock_matrix([$this->room_list(), $this->json(200, ['room_id' => self::ROOM_B])]);
        $this->assertSame(['total' => 1, 'pending' => 1, 'missing' => []], (new room_repair())->scan());

        // The course whose room exists is untouched.
        $this->assertSame(self::ROOM_B, $DB->get_field('matrix_room', 'roomid', ['commid' => $healthyid]));
        $this->assertEquals(1, $DB->get_field('communication_user', 'synced', ['commid' => $healthyid]));
        $this->assertSame([update_room_task::class], $this->get_queued_tasks($healthyid));

        // The reset is logged for the course.
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertSame(\context_course::instance($missing->id)->id, $event->contextid);
        $this->assertSame(self::ROOM_A, $event->other['roomid']);
        $this->assertStringContainsString(self::ROOM_A, $event->get_description());
    }

    /**
     * A course with communication switched off loses the stale room id but gets no new room.
     */
    public function test_repair_inactive_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->configure_matrix();
        $course = $this->create_course_with_room(self::ROOM_A);
        $commid = $this->get_commid($course);
        $DB->set_field('communication', 'active', 0, ['id' => $commid]);
        $DB->delete_records('task_adhoc');
        $this->mock_matrix([$this->room_list(), $this->room_not_found()]);

        $reset = (new room_repair())->repair();

        $this->assertCount(1, $reset);
        $this->assertFalse(reset($reset)->active);
        $this->assertNull($DB->get_field('matrix_room', 'roomid', ['commid' => $commid]));
        $this->assertEquals(0, $DB->get_field('communication', 'active', ['id' => $commid]));
        $this->assertSame([], $this->get_queued_tasks($commid));
    }
}
