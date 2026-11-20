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
 * External function definitions for block_matrixchat.
 *
 * All functions take a course id and resolve the Matrix room on the server.
 * Room ids and Matrix tokens never cross the browser boundary.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'block_matrixchat_get_messages' => [
        'classname' => \block_matrixchat\external\get_messages::class,
        'description' => 'Load a page of the course room history (newest first) and the update cursor.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'block/matrixchat:view',
    ],
    'block_matrixchat_get_updates' => [
        'classname' => \block_matrixchat\external\get_updates::class,
        'description' => 'Fetch course room events newer than the given cursor.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'block/matrixchat:view',
    ],
    'block_matrixchat_mark_read' => [
        'classname' => \block_matrixchat\external\mark_read::class,
        'description' => 'Set the read marker of the course room to an event.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'block/matrixchat:view',
    ],
    'block_matrixchat_react' => [
        'classname' => \block_matrixchat\external\react::class,
        'description' => 'React to a message of the course room with an emoji.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'block/matrixchat:post',
    ],
    'block_matrixchat_edit_message' => [
        'classname' => \block_matrixchat\external\edit_message::class,
        'description' => 'Replace the text of an own message.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'block/matrixchat:post, block/matrixchat:editown',
    ],
    'block_matrixchat_redact_event' => [
        'classname' => \block_matrixchat\external\redact_event::class,
        'description' => 'Delete an own message, attachment or reaction, or (moderators) a message of another participant.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'block/matrixchat:deleteown, block/matrixchat:deleteany',
    ],
    'block_matrixchat_set_notifications' => [
        'classname' => \block_matrixchat\external\set_notifications::class,
        'description' => 'Turn the notifications about the chat of a course on or off for the current user.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'block/matrixchat:view',
    ],
    'block_matrixchat_send_message' => [
        'classname' => \block_matrixchat\external\send_message::class,
        'description' => 'Send a text message to the course room.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'block/matrixchat:post',
    ],
];
