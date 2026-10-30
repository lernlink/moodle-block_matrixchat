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
 * Send a text message to the course room.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_message extends chat_function {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'body' => new external_value(PARAM_RAW, 'Plain text message'),
            'txnid' => new external_value(PARAM_ALPHANUMEXT, 'Client transaction id, reused when retrying'),
        ]);
    }

    /**
     * Send the message.
     *
     * @param int $courseid Course id.
     * @param string $body Message text.
     * @param string $txnid Transaction id.
     * @return array
     */
    public static function execute(int $courseid, string $body, string $txnid): array {
        [
            'courseid' => $courseid,
            'body' => $body,
            'txnid' => $txnid,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'body' => $body,
            'txnid' => $txnid,
        ]);

        if ($txnid === '' || \core_text::strlen($txnid) > 64) {
            throw new \invalid_parameter_exception('txnid must be 1 to 64 characters long');
        }

        $coursechat = self::prepare($courseid);
        $eventid = $coursechat->send_text($body, $txnid);

        return ['eventid' => $eventid];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'eventid' => new external_value(PARAM_RAW, 'The Matrix event id of the sent message'),
        ]);
    }
}
