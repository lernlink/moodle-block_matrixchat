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

use block_matrixchat\local\notification_preferences;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Turn the notifications about the chat of a course on or off for the current user.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_notifications extends chat_function {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'enabled' => new external_value(PARAM_BOOL, 'Whether the user wants notifications about this chat'),
        ]);
    }

    /**
     * Store the choice of the user.
     *
     * @param int $courseid Course id.
     * @param bool $enabled Whether notifications are wanted.
     * @return array
     */
    public static function execute(int $courseid, bool $enabled): array {
        global $USER;
        [
            'courseid' => $courseid,
            'enabled' => $enabled,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'enabled' => $enabled,
        ]);

        $coursechat = self::prepare($courseid);
        $coursechat->require_access();
        notification_preferences::set_enabled((int) $USER->id, $courseid, $enabled);

        return ['enabled' => notification_preferences::is_enabled((int) $USER->id, $courseid)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'enabled' => new external_value(PARAM_BOOL, 'Whether notifications about this chat are now on'),
        ]);
    }
}
