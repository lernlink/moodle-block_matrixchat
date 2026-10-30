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

use core_communication\api as communication_api;
use core_communication\processor;

/**
 * Resolves the Matrix room of a course through the core communication API.
 *
 * This is the only place that knows how core_communication stores rooms, so
 * API changes between Moodle versions are isolated here. The room id is never
 * taken from the client; it is always derived from the course id.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class room_resolver {
    /** @var string The provider component this block supports. */
    public const PROVIDER = 'communication_matrix';
    /** @var string Component of course communication instances. */
    public const COMPONENT = 'core_course';
    /** @var string Instance type of course communication instances. */
    public const INSTANCETYPE = 'coursecommunication';

    /**
     * Whether the communication subsystem and the Matrix provider are usable site-wide.
     *
     * @return bool
     */
    public static function is_provider_available(): bool {
        if (!communication_api::is_available()) {
            return false;
        }
        if (!processor::is_provider_available(self::PROVIDER)) {
            return false;
        }
        return (string) get_config('communication_matrix', 'matrixhomeserverurl') !== '';
    }

    /**
     * Get the Matrix room of a course, or null when the course has none (yet).
     *
     * Does not contact the homeserver.
     *
     * @param int $courseid The course id.
     * @param \context_course|null $context The course context, resolved when omitted.
     * @return room|null
     */
    public static function get_course_room(int $courseid, ?\context_course $context = null): ?room {
        if (!self::is_provider_available()) {
            return null;
        }
        $context = $context ?? \context_course::instance($courseid, IGNORE_MISSING);
        if (!$context) {
            return null;
        }

        $api = communication_api::load_by_instance(
            context: $context,
            component: self::COMPONENT,
            instancetype: self::INSTANCETYPE,
            instanceid: $courseid,
            provider: self::PROVIDER,
        );
        $processor = $api->get_processor();
        if ($processor === null || !$processor->is_instance_active()) {
            return null;
        }

        $provider = $processor->get_room_provider();
        if (!$provider instanceof \communication_matrix\communication_feature) {
            return null;
        }
        $roomid = $provider->get_room_id();
        if (empty($roomid)) {
            return null;
        }

        $name = (string) ($processor->get_room_name() ?? '');
        if ($name === '') {
            $name = format_string(get_course($courseid)->fullname, true, ['context' => $context]);
        }

        return new room($roomid, $name);
    }
}
