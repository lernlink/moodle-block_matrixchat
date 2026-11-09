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

use block_matrixchat\local\chat_exception;
use block_matrixchat\local\event_formatter;
use block_matrixchat\local\matrix_client;
use block_matrixchat\local\notification_preferences;
use block_matrixchat\local\room_resolver;
use block_matrixchat\local\user_mapper;
use core\task\scheduled_task;

/**
 * Sends one Moodle notification per course and run about new chat messages.
 *
 * The room is read with the admin token of the Matrix provider (the admin
 * account created the room and is a member). The position reached is stored
 * per course in block_matrixchat_cursors; the first run only records the
 * current position and sends nothing.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notify_new_messages extends scheduled_task {
    /** @var int Events read per course and run. */
    public const PAGE_SIZE = 100;
    /** @var int Length of the excerpt in the notification. */
    public const EXCERPT_LENGTH = 160;

    /** @var matrix_client|null Client injected for tests. */
    protected ?matrix_client $client = null;

    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:notifynewmessages', 'block_matrixchat');
    }

    /**
     * Inject a client (unit tests).
     *
     * @param matrix_client $client The client.
     */
    public function set_client(matrix_client $client): void {
        $this->client = $client;
    }

    /**
     * Run the task.
     */
    public function execute(): void {
        if (!get_config('block_matrixchat', 'notificationsenabled')) {
            mtrace('block_matrixchat: notifications disabled');
            return;
        }
        if (!room_resolver::is_provider_available()) {
            mtrace('block_matrixchat: Matrix provider not available');
            return;
        }
        $admintoken = (string) get_config('communication_matrix', 'matrixaccesstoken');
        $client = $this->client ?? matrix_client::from_config();

        foreach ($this->get_course_ids() as $courseid) {
            try {
                $this->process_course($client, $admintoken, $courseid);
            } catch (chat_exception $e) {
                mtrace("block_matrixchat: course {$courseid} skipped: " . $e->getMessage());
            }
        }
    }

    /**
     * Courses that have a chat block.
     *
     * @return int[]
     */
    protected function get_course_ids(): array {
        global $DB;
        $sql = "SELECT DISTINCT ctx.instanceid
                  FROM {block_instances} bi
                  JOIN {context} ctx ON ctx.id = bi.parentcontextid AND ctx.contextlevel = :contextlevel
                 WHERE bi.blockname = :blockname";
        return array_map('intval', $DB->get_fieldset_sql($sql, [
            'contextlevel' => CONTEXT_COURSE,
            'blockname' => 'matrixchat',
        ]));
    }

    /**
     * Process one course: read new events since the stored cursor and notify.
     *
     * @param matrix_client $client The client.
     * @param string $admintoken The admin token.
     * @param int $courseid The course id.
     */
    protected function process_course(matrix_client $client, string $admintoken, int $courseid): void {
        global $DB;

        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course) {
            return;
        }
        $context = \context_course::instance($courseid);
        $room = room_resolver::get_course_room($courseid, $context);
        if ($room === null) {
            return;
        }

        $record = $DB->get_record('block_matrixchat_cursors', ['courseid' => $courseid]);
        if (!$record || $record->roomid !== $room->roomid) {
            // First run (or a new room): remember the current position, do not notify about history.
            $page = $client->get_room_messages($admintoken, $room->roomid, 'b', null, 1, ['types' => ['m.room.message']]);
            if ($page['start'] !== null) {
                $this->save_cursor($courseid, $room->roomid, $page['start'], $record);
            }
            mtrace("block_matrixchat: course {$courseid} initialised");
            return;
        }

        $page = $client->get_room_messages(
            $admintoken,
            $room->roomid,
            'f',
            $record->lastcursor,
            self::PAGE_SIZE,
            ['types' => ['m.room.message']],
        );
        $formatter = new event_formatter($context, new user_mapper($context, false));
        $messages = array_values(array_filter(
            $formatter->format_events($page['chunk']),
            static fn(array $m): bool => $m['kind'] !== event_formatter::KIND_REDACTED && $m['replaces'] === null,
        ));

        if (!empty($messages)) {
            $this->notify($course, $context, $messages);
        }
        if ($page['end'] !== null) {
            $this->save_cursor($courseid, $room->roomid, $page['end'], $record);
        }
        mtrace("block_matrixchat: course {$courseid}: " . count($messages) . ' new message(s)');
    }

    /**
     * Send the notification to every participant who did not write any of the messages and did not
     * turn the notifications of this course chat off.
     *
     * @param \stdClass $course The course.
     * @param \context_course $context The course context.
     * @param array $messages Formatted messages, oldest first.
     */
    protected function notify(\stdClass $course, \context_course $context, array $messages): void {
        $authors = [];
        foreach ($messages as $message) {
            if (!empty($message['sender']['userid'])) {
                $authors[(int) $message['sender']['userid']] = true;
            }
        }
        $latest = end($messages);
        $recipients = get_enrolled_users($context, 'block/matrixchat:view', 0, 'u.*', null, 0, 0, true);
        $muted = array_flip(notification_preferences::get_muted_userids((int) $course->id));
        $url = new \moodle_url('/course/view.php', ['id' => $course->id]);
        $sent = 0;

        foreach ($recipients as $recipient) {
            if (isset($authors[(int) $recipient->id]) || isset($muted[(int) $recipient->id])) {
                continue;
            }
            $a = (object) [
                'count' => count($messages),
                'course' => format_string($course->fullname, true, ['context' => $context]),
                'sender' => $latest['sender']['name'],
                'excerpt' => shorten_text(
                    html_entity_decode(strip_tags($latest['html']), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    self::EXCERPT_LENGTH,
                ),
            ];
            $lang = $recipient->lang ?: null;
            $strings = get_string_manager();
            $subject = count($messages) === 1
                ? $strings->get_string('notification:subjectone', 'block_matrixchat', $a, $lang)
                : $strings->get_string('notification:subject', 'block_matrixchat', $a, $lang);
            $full = $strings->get_string('notification:full', 'block_matrixchat', $a, $lang);

            $message = new \core\message\message();
            $message->component = 'block_matrixchat';
            $message->name = 'newmessage';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $recipient;
            $message->subject = $subject;
            $message->fullmessage = $full . "\n" . $url->out(false);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '<p>' . s($full) . '</p><p><a href="' . $url->out() . '">'
                . s($strings->get_string('notification:open', 'block_matrixchat', null, $lang)) . '</a></p>';
            $message->smallmessage = $strings->get_string('notification:small', 'block_matrixchat', $a, $lang);
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = $a->course;
            $message->courseid = (int) $course->id;
            if (message_send($message)) {
                $sent++;
            }
        }
        mtrace("block_matrixchat: course {$course->id}: notified {$sent} user(s)");
    }

    /**
     * Store the cursor of a course.
     *
     * @param int $courseid The course id.
     * @param string $roomid The room id.
     * @param string $cursor The pagination token.
     * @param \stdClass|false $record Existing record, if any.
     */
    protected function save_cursor(int $courseid, string $roomid, string $cursor, $record): void {
        global $DB;
        $data = (object) [
            'courseid' => $courseid,
            'roomid' => $roomid,
            'lastcursor' => \core_text::substr($cursor, 0, 512),
            'timemodified' => time(),
        ];
        if ($record) {
            $data->id = $record->id;
            $DB->update_record('block_matrixchat_cursors', $data);
        } else {
            $DB->insert_record('block_matrixchat_cursors', $data);
        }
    }
}
