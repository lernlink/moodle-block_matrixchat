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
 * Fetch course room events newer than a cursor.
 *
 * The cursor is opaque to the client. Today it is a Matrix pagination token
 * used with /messages?dir=f; it may become a /sync token with long polling
 * later without changing this interface.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_updates extends chat_function {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'since' => new external_value(PARAM_RAW, 'Cursor returned by get_messages or a previous call'),
        ]);
    }

    /**
     * Fetch the updates.
     *
     * @param int $courseid Course id.
     * @param string $since The cursor.
     * @return array
     */
    public static function execute(int $courseid, string $since): array {
        [
            'courseid' => $courseid,
            'since' => $since,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'since' => $since,
        ]);

        $coursechat = self::prepare($courseid);
        $result = $coursechat->fetch_updates($since);

        return [
            'messages' => $result['messages'],
            'reactions' => $result['reactions'],
            'redactions' => $result['redactions'],
            'since' => $result['since'],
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
            'since' => new external_value(PARAM_RAW, 'Cursor for the next call'),
        ]);
    }
}
