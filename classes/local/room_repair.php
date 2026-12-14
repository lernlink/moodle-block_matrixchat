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

use block_matrixchat\event\room_reset;

/**
 * Finds course rooms that the homeserver does not know and lets Moodle create them again.
 *
 * After a homeserver was replaced or renamed, core_communication still holds the room ids of the old
 * server: the tasks of these courses fail on every cron run and neither saving the communication
 * settings nor switching them off and on helps. This class forgets the stored room id of such a
 * course, marks its members as not synchronised, removes the failing ad hoc tasks and asks core to
 * configure the room again, which then creates a new one.
 *
 * Only rooms that the homeserver explicitly reports as unknown are touched. Besides
 * {@see room_resolver} this is the only place that knows how core_communication stores rooms.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class room_repair {
    /** @var string Namespace of the ad hoc tasks of core_communication (their component column is empty). */
    protected const TASK_NAMESPACE = 'core_communication\\task\\';

    /** @var matrix_client The client used to ask the homeserver. */
    protected matrix_client $client;

    /** @var string Access token of the Matrix admin account that Moodle uses. */
    protected string $admintoken;

    /**
     * Constructor.
     *
     * @param matrix_client|null $client Client to use, by default the one of the configured homeserver.
     */
    public function __construct(?matrix_client $client = null) {
        $this->client = $client ?? matrix_client::from_config();
        $this->admintoken = (string) get_config('communication_matrix', 'matrixaccesstoken');
    }

    /**
     * URL of the homeserver that is asked.
     *
     * @return string
     */
    public function get_server_url(): string {
        return $this->client->get_server_url();
    }

    /**
     * Compare the course rooms stored in Moodle with the homeserver.
     *
     * @return array With "total" (number of stored course rooms), "pending" (number of active course
     *      instances without a room id, which cron still has to create) and "missing", a list of objects
     *      with commid, courseid, coursename, roomid, roomrecordid and active for every room the server
     *      does not know.
     * @throws chat_exception When the homeserver cannot be asked; nothing is reported as missing then.
     */
    public function scan(): array {
        $stored = $this->get_stored_rooms();
        $pending = $this->count_pending_rooms();
        if (empty($stored)) {
            return ['total' => 0, 'pending' => $pending, 'missing' => []];
        }

        // Fails when the server is unreachable or the token is not that of a server admin.
        $this->client->admin_count_rooms($this->admintoken);

        $missing = [];
        foreach ($stored as $room) {
            if (!$this->client->admin_room_exists($this->admintoken, $room->roomid)) {
                $missing[] = $room;
            }
        }
        return ['total' => count($stored), 'pending' => $pending, 'missing' => $missing];
    }

    /**
     * Reset every course room that the homeserver does not know, so that Moodle creates it again.
     *
     * The homeserver is asked again here; a list from an earlier request is never trusted.
     *
     * @return array The rooms that were reset, as returned in "missing" by {@see self::scan()}.
     * @throws chat_exception When the homeserver cannot be asked; nothing is changed then.
     */
    public function repair(): array {
        $missing = $this->scan()['missing'];
        if (empty($missing)) {
            return [];
        }
        $tasks = $this->get_pending_tasks();
        foreach ($missing as $room) {
            $this->reset_room($room, $tasks[$room->commid] ?? []);
        }
        return $missing;
    }

    /**
     * Number of active course instances of the Matrix provider that have no room id yet.
     *
     * @return int
     */
    protected function count_pending_rooms(): int {
        global $DB;

        $sql = "SELECT COUNT(c.id)
                  FROM {communication} c
                  JOIN {matrix_room} mr ON mr.commid = c.id
                 WHERE c.provider = :provider AND c.component = :component AND c.instancetype = :instancetype
                       AND c.active = 1 AND mr.roomid IS NULL";
        return $DB->count_records_sql($sql, [
            'provider' => room_resolver::PROVIDER,
            'component' => room_resolver::COMPONENT,
            'instancetype' => room_resolver::INSTANCETYPE,
        ]);
    }

    /**
     * Course rooms of the Matrix provider that have a room id.
     *
     * @return \stdClass[]
     */
    protected function get_stored_rooms(): array {
        global $DB;

        $sql = "SELECT c.id AS commid, c.instanceid AS courseid, c.active, mr.id AS roomrecordid, mr.roomid,
                       co.fullname AS coursename
                  FROM {communication} c
                  JOIN {matrix_room} mr ON mr.commid = c.id
                  JOIN {course} co ON co.id = c.instanceid
                 WHERE c.provider = :provider AND c.component = :component AND c.instancetype = :instancetype
                       AND mr.roomid IS NOT NULL
              ORDER BY co.fullname, c.id";
        $records = $DB->get_records_sql($sql, [
            'provider' => room_resolver::PROVIDER,
            'component' => room_resolver::COMPONENT,
            'instancetype' => room_resolver::INSTANCETYPE,
        ]);

        $rooms = [];
        foreach ($records as $record) {
            if ((string) $record->roomid === '') {
                continue;
            }
            $record->commid = (int) $record->commid;
            $record->courseid = (int) $record->courseid;
            $record->roomrecordid = (int) $record->roomrecordid;
            $record->active = !empty($record->active);
            $rooms[] = $record;
        }
        return $rooms;
    }

    /**
     * Forget the room of one course and queue its creation.
     *
     * @param \stdClass $room One entry of the "missing" list.
     * @param int[] $taskids Ids of the queued core_communication tasks of this communication instance.
     */
    protected function reset_room(\stdClass $room, array $taskids): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        $DB->set_field('matrix_room', 'roomid', null, ['id' => $room->roomrecordid]);
        $DB->set_field('communication', 'avatarsynced', 0, ['id' => $room->commid]);
        // Members waiting for their removal are in no room of the new server; all others are invited again.
        $DB->delete_records('communication_user', ['commid' => $room->commid, 'deleted' => 1]);
        $DB->set_field('communication_user', 'synced', 0, ['commid' => $room->commid]);
        // The queued tasks refer to the room of the old server and would fail on every run.
        if (!empty($taskids)) {
            $DB->delete_records_list('task_adhoc', 'id', $taskids);
        }
        $transaction->allow_commit();

        $context = \context_course::instance($room->courseid);
        room_reset::create([
            'context' => $context,
            'other' => ['roomid' => $room->roomid],
        ])->trigger();

        if ($room->active) {
            // The same call as saving the communication settings of the course: without a room id core
            // creates the room, and the enrolled users are added to it.
            $course = get_course($room->courseid);
            $course->selectedcommunication = room_resolver::PROVIDER;
            \core_communication\helper::update_course_communication_instance($course, false);
        }
    }

    /**
     * Queued ad hoc tasks of core_communication, grouped by communication instance.
     *
     * @return array Communication instance id => list of task ids.
     */
    protected function get_pending_tasks(): array {
        global $DB;

        $tasks = [];
        $records = $DB->get_recordset('task_adhoc', null, '', 'id, classname, customdata');
        foreach ($records as $record) {
            if (!str_starts_with(ltrim((string) $record->classname, '\\'), self::TASK_NAMESPACE)) {
                continue;
            }
            $data = json_decode((string) $record->customdata);
            // The tasks that add or remove members carry "commid" (and the user ids of one batch),
            // all other tasks of the subsystem carry "id".
            $commid = is_object($data) ? ($data->commid ?? $data->id ?? null) : null;
            if ($commid !== null) {
                $tasks[(int) $commid][] = (int) $record->id;
            }
        }
        $records->close();
        return $tasks;
    }
}
