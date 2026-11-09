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

namespace block_matrixchat\privacy;

use block_matrixchat\local\notification_preferences;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;

/**
 * Privacy provider for block_matrixchat.
 *
 * Messages live on the Matrix homeserver configured for the Matrix
 * communication provider; export and deletion of message content are handled
 * there. Moodle holds short-lived caches (encrypted user tokens, room member
 * names) and one user preference per course for users who turned the chat
 * notifications of that course off.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Describe where personal data flows.
     *
     * @param collection $collection The collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_external_location_link('matrix_homeserver', [
            'matrixuserid' => 'privacy:metadata:matrix:matrixuserid',
            'message' => 'privacy:metadata:matrix:message',
            'file' => 'privacy:metadata:matrix:file',
            'timestamp' => 'privacy:metadata:matrix:timestamp',
        ], 'privacy:metadata:matrix');

        $collection->add_subsystem_link('core_cache', [], 'privacy:metadata:cache:usertokens');
        $collection->add_subsystem_link('core_cache', [], 'privacy:metadata:cache:roommembers');

        $collection->add_user_preference(
            notification_preferences::PREFIX . '<courseid>',
            'privacy:metadata:preference:notify',
        );

        return $collection;
    }

    /**
     * Export the per-course notification switches of a user.
     *
     * @param int $userid The user.
     */
    public static function export_user_preferences(int $userid): void {
        global $DB;
        $preferences = $DB->get_records_select(
            'user_preferences',
            'userid = :userid AND ' . $DB->sql_like('name', ':prefix'),
            ['userid' => $userid, 'prefix' => $DB->sql_like_escape(notification_preferences::PREFIX) . '%'],
        );
        foreach ($preferences as $preference) {
            $courseid = (int) substr($preference->name, strlen(notification_preferences::PREFIX));
            $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname');
            $coursename = $course
                ? format_string($course->fullname, true, ['context' => \context_course::instance($courseid)])
                : (string) $courseid;
            writer::export_user_preference(
                'block_matrixchat',
                $preference->name,
                $preference->value === '0' ? get_string('no') : get_string('yes'),
                get_string('privacy:preference:notify', 'block_matrixchat', $coursename),
            );
        }
    }
}
