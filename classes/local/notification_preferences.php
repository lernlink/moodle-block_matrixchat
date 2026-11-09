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

/**
 * Per-course switch for the chat notifications of a user.
 *
 * Notifications are on by default; a user who turns them off for a course gets the user preference
 * block_matrixchat_notify_<courseid> with the value 0. The Moodle notification preferences of the
 * message provider newmessage still decide how (web, mobile, e-mail) notifications are delivered.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notification_preferences {
    /** @var string Prefix of the user preference, followed by the course id. */
    public const PREFIX = 'block_matrixchat_notify_';

    /**
     * Whether notifications are sent to the site at all (admin setting).
     *
     * @return bool
     */
    public static function site_enabled(): bool {
        return (bool) get_config('block_matrixchat', 'notificationsenabled');
    }

    /**
     * Whether the user wants notifications about the chat of a course.
     *
     * @param int $userid The user.
     * @param int $courseid The course.
     * @return bool
     */
    public static function is_enabled(int $userid, int $courseid): bool {
        return get_user_preferences(self::PREFIX . $courseid, '1', $userid) !== '0';
    }

    /**
     * Turn the notifications about the chat of a course on or off for a user.
     *
     * @param int $userid The user.
     * @param int $courseid The course.
     * @param bool $enabled Whether notifications are wanted.
     */
    public static function set_enabled(int $userid, int $courseid, bool $enabled): void {
        if ($enabled) {
            // On is the default, so no preference is stored.
            unset_user_preference(self::PREFIX . $courseid, $userid);
        } else {
            set_user_preference(self::PREFIX . $courseid, '0', $userid);
        }
    }

    /**
     * Users who turned the notifications of a course off.
     *
     * @param int $courseid The course.
     * @return int[] User ids.
     */
    public static function get_muted_userids(int $courseid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            'user_preferences',
            'userid',
            'name = :name AND value = :value',
            ['name' => self::PREFIX . $courseid, 'value' => '0'],
        ));
    }

    /**
     * Remove the preferences of a deleted course.
     *
     * @param int $courseid The course.
     */
    public static function delete_for_course(int $courseid): void {
        global $DB;
        $DB->delete_records('user_preferences', ['name' => self::PREFIX . $courseid]);
    }
}
