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
 * Immutable description of the Matrix room bound to a course.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class room {
    /**
     * Constructor.
     *
     * @param string $roomid The Matrix room id, e.g. "!abc:example.org".
     * @param string $name The room name as known to Moodle.
     */
    public function __construct(
        /** @var string The Matrix room id. */
        public readonly string $roomid,
        /** @var string The room name. */
        public readonly string $name,
    ) {
    }

    /**
     * Key safe for use with simplekeys caches.
     *
     * @return string
     */
    public function get_cache_key(): string {
        return md5($this->roomid);
    }
}
