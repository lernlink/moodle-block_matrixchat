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

// phpcs:disable moodle.NamingConventions.ValidFunctionName.LowercaseMethod

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Gherkin\Node\TableNode;
use communication_matrix\matrix_room;
use communication_matrix\matrix_user_manager;
use core_communication\processor;

/**
 * Behat steps for block_matrixchat.
 *
 * The steps fake the state the Matrix communication provider leaves behind
 * (a course bound to a room, users with Matrix ids) without a homeserver.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_block_matrixchat extends behat_base {
    /**
     * Point the Matrix provider at an unreachable fake homeserver.
     *
     * @Given the Matrix communication provider is configured with a fake homeserver
     */
    public function the_matrix_provider_is_configured_with_a_fake_homeserver(): void {
        set_config('enablecommunicationsubsystem', 1);
        set_config('matrixhomeserverurl', 'http://127.0.0.1:1', 'communication_matrix');
        set_config('matrixhomeservername', 'example.org', 'communication_matrix');
        set_config('matrixaccesstoken', 'fake-admin-token', 'communication_matrix');
        set_config('matrixelementurl', 'http://127.0.0.1:1', 'communication_matrix');
        matrix_user_manager::create_matrix_user_profile_fields();
    }

    /**
     * Bind courses to Matrix rooms.
     *
     * | course | roomid              | roomname    |
     * | C1     | !room1:example.org  | Course chat |
     *
     * @Given the following Matrix course rooms exist:
     * @param TableNode $data The rooms.
     */
    public function the_following_matrix_course_rooms_exist(TableNode $data): void {
        global $DB;
        foreach ($data->getHash() as $row) {
            $course = $DB->get_record('course', ['shortname' => $row['course']], '*', MUST_EXIST);
            $processor = processor::create_instance(
                context: context_course::instance($course->id),
                provider: 'communication_matrix',
                instanceid: (int) $course->id,
                component: 'core_course',
                instancetype: 'coursecommunication',
                roomname: $row['roomname'] ?? $course->fullname,
            );
            matrix_room::create_room_record($processor->get_id(), null, $row['roomid']);
        }
    }

    /**
     * Give users a Matrix id.
     *
     * | user     | matrixuserid         |
     * | student1 | @student1:example.org |
     *
     * @Given the following users have Matrix accounts:
     * @param TableNode $data The users.
     */
    public function the_following_users_have_matrix_accounts(TableNode $data): void {
        global $DB;
        foreach ($data->getHash() as $row) {
            $user = $DB->get_record('user', ['username' => $row['user']], '*', MUST_EXIST);
            matrix_user_manager::set_matrix_userid_in_moodle((int) $user->id, $row['matrixuserid']);
        }
    }
}
