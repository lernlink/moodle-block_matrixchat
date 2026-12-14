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
use core_privacy\local\metadata\types\external_location;
use core_privacy\local\request\writer;

/**
 * Tests for the privacy provider.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\privacy\provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_matrixchat\observer::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * The metadata declares the Matrix homeserver as an external location.
     */
    public function test_get_metadata(): void {
        $collection = new collection('block_matrixchat');
        $collection = provider::get_metadata($collection);
        $items = $collection->get_collection();

        $this->assertNotEmpty($items);
        $external = array_values(array_filter($items, static fn($item) => $item instanceof external_location));
        $this->assertCount(1, $external);
        $this->assertSame('matrix_homeserver', $external[0]->get_name());
        $this->assertArrayHasKey('message', $external[0]->get_privacy_fields());
        $this->assertSame('privacy:metadata:matrix', $external[0]->get_summary());
    }

    /**
     * The per-course notification switches are exported as user preferences, other preferences are not.
     */
    public function test_export_user_preferences(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Chemistry']);
        $user = $this->getDataGenerator()->create_user();
        notification_preferences::set_enabled((int) $user->id, (int) $course->id, false);
        set_user_preference('block_matrixchat_other', 'x', $user);

        provider::export_user_preferences((int) $user->id);

        $writer = writer::with_context(\context_system::instance());
        $this->assertTrue($writer->has_any_data());
        $preferences = (array) $writer->get_user_preferences('block_matrixchat');
        $name = notification_preferences::PREFIX . $course->id;
        $this->assertSame([$name], array_keys($preferences));
        $this->assertSame(get_string('no'), $preferences[$name]->value);
        $this->assertStringContainsString('Chemistry', $preferences[$name]->description);
    }

    /**
     * Deleting a course removes its notification switches and cursor.
     */
    public function test_course_deletion_cleans_up(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        notification_preferences::set_enabled((int) $user->id, (int) $course->id, false);
        $DB->insert_record('block_matrixchat_cursors', (object) [
            'courseid' => $course->id, 'roomid' => '!r:example.org', 'lastcursor' => 'c', 'timemodified' => time(),
        ]);

        delete_course($course, false);

        $this->assertFalse($DB->record_exists('user_preferences', ['name' => notification_preferences::PREFIX . $course->id]));
        $this->assertFalse($DB->record_exists('block_matrixchat_cursors', ['courseid' => $course->id]));
    }
}
