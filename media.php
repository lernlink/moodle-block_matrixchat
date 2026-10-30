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
 * Serves an image or file of a course room message through Moodle.
 *
 * The media must be referenced by the given event of the course room and the
 * user must be allowed to read that room; see media_manager.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_matrixchat\local\chat_exception;
use block_matrixchat\local\course_chat;
use block_matrixchat\local\media_manager;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- require_login() is called below with the course.
require_once(__DIR__ . '/../../config.php');

$courseid = required_param('course', PARAM_INT);
$eventid = required_param('event', PARAM_RAW_TRIMMED);
$server = required_param('server', PARAM_RAW_TRIMMED);
$mediaid = required_param('media', PARAM_ALPHANUMEXT);
$name = optional_param('name', 'file', PARAM_FILE);
$thumb = optional_param('thumb', 0, PARAM_BOOL);

$course = get_course($courseid);
try {
    require_login($course, false, null, false, true);
    $context = context_course::instance($course->id);
    require_capability('block/matrixchat:view', $context);
} catch (require_login_exception | required_capability_exception $e) {
    // Media URLs are loaded by <img> tags: answer with a status code instead of a login page.
    header('HTTP/1.1 403 Forbidden');
    die;
}

if (
    !preg_match(course_chat::EVENTID_PATTERN, $eventid)
    || media_manager::parse_mxc("mxc://{$server}/{$mediaid}") === null
) {
    send_header_404();
    die;
}

try {
    $chat = course_chat::for_course($course->id);
    $manager = new media_manager($chat);
    $manager->serve($eventid, $server, $mediaid, $name, $thumb);
} catch (chat_exception $e) {
    if ($e->errorcode === chat_exception::NOACCESS || $e->errorcode === chat_exception::NOTENROLLED) {
        send_header_404();
        die;
    }
    throw $e;
}
