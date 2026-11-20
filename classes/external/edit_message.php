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
 * Replace the text of an own message.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class edit_message extends chat_function {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'eventid' => new external_value(PARAM_RAW, 'Event id of the own message to edit'),
            'body' => new external_value(PARAM_RAW, 'New plain text of the message'),
            'txnid' => new external_value(PARAM_ALPHANUMEXT, 'Client transaction id, reused when retrying'),
        ]);
    }

    /**
     * Edit the message.
     *
     * @param int $courseid Course id.
     * @param string $eventid Event id of the message.
     * @param string $body New message text.
     * @param string $txnid Transaction id.
     * @return array
     */
    public static function execute(int $courseid, string $eventid, string $body, string $txnid): array {
        [
            'courseid' => $courseid,
            'eventid' => $eventid,
            'body' => $body,
            'txnid' => $txnid,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'eventid' => $eventid,
            'body' => $body,
            'txnid' => $txnid,
        ]);
        self::validate_txnid($txnid);

        $coursechat = self::prepare($courseid);
        return ['eventid' => $coursechat->edit_text($eventid, $body, $txnid)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'eventid' => new external_value(PARAM_RAW, 'The Matrix event id of the edit'),
        ]);
    }
}
