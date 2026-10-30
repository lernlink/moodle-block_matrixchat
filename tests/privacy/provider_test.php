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

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\types\external_location;

/**
 * Tests for the privacy provider.
 *
 * @package    block_matrixchat
 * @category   test
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_matrixchat\privacy\provider
 */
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
}
