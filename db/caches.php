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

/**
 * Cache definitions for block_matrixchat.
 *
 * No message content is ever cached. The plugin only caches short-lived
 * per-user Matrix access tokens (encrypted), room membership flags and the
 * joined member list of a room (display names and member count).
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [
    // Encrypted per-user Matrix access tokens, keyed by Moodle user id.
    'usertokens' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'staticacceleration' => true,
        'staticaccelerationsize' => 10,
        'ttl' => DAYSECS,
        'canuselocalstore' => false,
    ],

    // Joined member list of a room (display names, avatars, member count), keyed by hashed room id.
    'roommembers' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'staticacceleration' => true,
        'staticaccelerationsize' => 10,
        'ttl' => 5 * MINSECS,
        'canuselocalstore' => true,
    ],

    // Upload size limit announced by the homeserver, keyed by hashed server URL.
    'uploadlimit' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'staticacceleration' => true,
        'ttl' => HOURSECS,
    ],

    // Per-session record that a media item was verified to belong to an event the user can read.
    'mediaverify' => [
        'mode' => cache_store::MODE_SESSION,
        'simplekeys' => true,
        'simpledata' => false,
        'ttl' => HOURSECS,
    ],

    // Per-session flag that the current user has joined a room, keyed by hashed room id.
    'membership' => [
        'mode' => cache_store::MODE_SESSION,
        'simplekeys' => true,
        'simpledata' => true,
        'ttl' => 10 * MINSECS,
    ],
];
