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

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Load a page of the course room history.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_messages extends chat_function {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'before' => new external_value(
                PARAM_RAW,
                'Cursor "before" of the previous page, empty for the newest page',
                VALUE_DEFAULT,
                ''
            ),
            'limit' => new external_value(PARAM_INT, 'Page size, 0 for the site default', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Load the page.
     *
     * @param int $courseid Course id.
     * @param string $before Cursor of the previous page or empty.
     * @param int $limit Page size.
     * @return array
     */
    public static function execute(int $courseid, string $before = '', int $limit = 0): array {
        [
            'courseid' => $courseid,
            'before' => $before,
            'limit' => $limit,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'before' => $before,
            'limit' => $limit,
        ]);

        $coursechat = self::prepare($courseid);
        $page = $coursechat->fetch_history($before === '' ? null : $before, $limit);
        $summary = $coursechat->get_room_summary();
        $readmarker = $before === '' ? $coursechat->get_read_marker() : null;

        return [
            'messages' => $page['messages'],
            'reactions' => $page['reactions'],
            'redactions' => $page['redactions'],
            'before' => $page['before'],
            'since' => $page['since'],
            'room' => [
                'name' => format_string($summary['name'], true, ['context' => $coursechat->get_context()]),
                'membercount' => $summary['membercount'],
            ],
            'canpost' => $coursechat->can_post(),
            'canedit' => $coursechat->can_edit_own(),
            'candelete' => $coursechat->can_delete_own(),
            'canmoderate' => $coursechat->can_delete_any(),
            'readmarker' => $readmarker,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'messages' => self::messages_structure(),
            'reactions' => self::reactions_structure(),
            'redactions' => self::redactions_structure(),
            'before' => new external_value(
                PARAM_RAW,
                'Cursor for the next older page, null at the start of the room',
                VALUE_OPTIONAL
            ),
            'since' => new external_value(PARAM_RAW, 'Cursor for get_updates, only set on the newest page', VALUE_OPTIONAL),
            'room' => new external_single_structure([
                'name' => new external_value(PARAM_TEXT, 'Room name'),
                'membercount' => new external_value(PARAM_INT, 'Number of joined members'),
            ]),
            'canpost' => new external_value(PARAM_BOOL, 'Whether the user may send messages'),
            'canedit' => new external_value(PARAM_BOOL, 'Whether the user may edit own text messages'),
            'candelete' => new external_value(PARAM_BOOL, 'Whether the user may delete own messages'),
            'canmoderate' => new external_value(PARAM_BOOL, 'Whether the user may delete messages of other participants'),
            'readmarker' => new external_value(
                PARAM_RAW,
                'Event id the user has read up to, only on the newest page',
                VALUE_OPTIONAL
            ),
        ]);
    }
}
