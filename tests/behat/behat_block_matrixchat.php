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
use Behat\Mink\Exception\ExpectationException;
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

    /**
     * Give the message area a height the way the resize handle of the browser does it:
     * as a number of pixels in the style attribute of the element.
     *
     * @When I drag the message area of the chat to a height of :height pixels
     * @param int $height Height in pixels.
     */
    public function i_drag_the_message_area_of_the_chat_to_a_height_of(int $height): void {
        $this->execute_script(
            "document.querySelector('.block_matrixchat [data-region=\"log\"]').style.height = '{$height}px';"
        );
        // The height is stored a moment after the last change.
        $this->wait_for_pending_js();
    }

    /**
     * Check the height of the message area.
     *
     * @Then the message area of the chat should be :height pixels high
     * @param int $height Expected height in pixels.
     */
    public function the_message_area_of_the_chat_should_be_high(int $height): void {
        $this->spin(
            function () use ($height): bool {
                $actual = (int) $this->evaluate_script(
                    "document.querySelector('.block_matrixchat [data-region=\"log\"]').offsetHeight"
                );
                if ($actual !== $height) {
                    throw new ExpectationException(
                        "The message area is {$actual} pixels high, expected {$height}",
                        $this->getSession()
                    );
                }
                return true;
            }
        );
    }

    /**
     * Forget the heights stored in the browser. The local storage outlives a scenario, and the
     * next one starts with the same user and course ids.
     *
     * @Given I forget the chat heights stored in the browser
     */
    public function i_forget_the_chat_heights_stored_in_the_browser(): void {
        $this->execute_script(
            "try { Object.keys(window.localStorage).filter((key) => key.startsWith('block_matrixchat/'))" .
            ".forEach((key) => window.localStorage.removeItem(key)); } catch (error) { /* Nothing stored. */ }"
        );
    }
}
