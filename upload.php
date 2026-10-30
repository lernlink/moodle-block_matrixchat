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
 * Receives a file upload and posts it to the course room.
 *
 * Multipart uploads cannot go through core/ajax, so this endpoint answers
 * with JSON in the same shape: {"eventid": "..."} or an exception object.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_matrixchat\local\course_chat;
use block_matrixchat\local\upload_manager;

define('AJAX_SCRIPT', true);

// phpcs:ignore moodle.Files.RequireLogin.Missing -- require_login() is called below with the course.
require_once(__DIR__ . '/../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$txnid = required_param('txnid', PARAM_ALPHANUMEXT);

$course = get_course($courseid);
require_login($course, false, null, false, true);
require_sesskey();
$context = context_course::instance($course->id);
require_capability('block/matrixchat:post', $context);
require_capability('block/matrixchat:upload', $context);

if ($txnid === '' || core_text::strlen($txnid) > 64) {
    throw new invalid_parameter_exception('txnid must be 1 to 64 characters long');
}

// Uploaded files only exist in $_FILES; the upload manager validates every field of the entry.
$file = $_FILES['file'] ?? null; // phpcs:ignore moodle.PHP.ForbiddenGlobalUse.Found
if (!is_array($file)) {
    throw new invalid_parameter_exception('No file uploaded');
}

$chat = course_chat::for_course($course->id);
$manager = new upload_manager($chat);
$eventid = $manager->send($file, $txnid);

echo json_encode(['eventid' => $eventid]);
