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

namespace block_matrixchat\output;

use block_matrixchat\local\course_chat;
use block_matrixchat\matrix_test_helper_trait;

/**
 * Tests for the chat renderable.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\output\chat::class)]
final class chat_test extends \advanced_testcase {
    use matrix_test_helper_trait;

    /**
     * The block makes room for pinned page buttons only when the admin setting is on.
     */
    public function test_avoid_page_buttons_setting(): void {
        $this->resetAfterTest();
        $this->configure_matrix();
        $course = $this->create_course_with_room('!room:example.org');
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->set_matrix_userid($student, '@student:example.org');
        $this->setUser($student);
        // The configuration is built without asking the homeserver.
        $this->mock_matrix([]);

        $chat = new chat(course_chat::for_course($course->id, $student), '520px');
        $this->assertFalse($chat->get_js_config(1)['avoidPageButtons'], 'Off without a stored value');

        set_config('avoidpagebuttons', 1, 'block_matrixchat');
        $this->assertTrue($chat->get_js_config(1)['avoidPageButtons']);

        set_config('avoidpagebuttons', 0, 'block_matrixchat');
        $this->assertFalse($chat->get_js_config(1)['avoidPageButtons']);
        $this->assertCount(0, $this->history, 'No request to the homeserver');
    }
}
