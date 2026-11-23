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
 * Admin page: recreate the course rooms that the Matrix homeserver does not know.
 *
 * To be used after the homeserver was replaced or renamed. The page first shows which stored course
 * rooms are missing on the server; the reset needs a second, confirmed request with the session key.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_matrixchat\local\chat_exception;
use block_matrixchat\local\room_repair;
use block_matrixchat\local\room_resolver;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

// Requires login and the capability of the page (moodle/site:config).
admin_externalpage_setup('block_matrixchat_repair');

$action = optional_param('action', '', PARAM_ALPHA);
$pageurl = new moodle_url('/blocks/matrixchat/repair.php');
$title = get_string('repair:title', 'block_matrixchat');

if (!room_resolver::is_provider_available()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->notification(get_string('repair:notavailable', 'block_matrixchat'), 'warning', false);
    echo $OUTPUT->footer();
    exit;
}

core_php_time_limit::raise(300);
// Error text for the administrator, with the technical details of the failed request.
$describe = static function (chat_exception $e): string {
    // With debugging on, the message already ends with the debug information.
    $message = $e->getMessage();
    if (!empty($e->debuginfo) && !str_contains($message, $e->debuginfo)) {
        $message .= " ({$e->debuginfo})";
    }
    return s($message);
};
$repair = new room_repair();
$server = $repair->get_server_url();

if ($action === 'reset') {
    require_sesskey();
    try {
        $count = count($repair->repair());
    } catch (chat_exception $e) {
        redirect(
            $pageurl,
            get_string('repair:error', 'block_matrixchat', $describe($e)),
            null,
            \core\output\notification::NOTIFY_ERROR,
        );
    }
    redirect(
        $pageurl,
        get_string('repair:done', 'block_matrixchat', $count),
        null,
        \core\output\notification::NOTIFY_SUCCESS,
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

try {
    $result = $repair->scan();
} catch (chat_exception $e) {
    echo $OUTPUT->notification(get_string('repair:error', 'block_matrixchat', $describe($e)), 'error', false);
    echo $OUTPUT->footer();
    exit;
}
$missing = $result['missing'];
$counts = ['total' => $result['total'], 'missing' => count($missing), 'server' => $server];
$pending = '';
if ($result['pending'] > 0) {
    $pending = html_writer::tag('p', get_string('repair:pending', 'block_matrixchat', $result['pending']));
}

if ($action === 'confirm' && !empty($missing)) {
    echo $OUTPUT->confirm(
        get_string('repair:confirm', 'block_matrixchat', $counts),
        new single_button(
            new moodle_url($pageurl, ['action' => 'reset', 'sesskey' => sesskey()]),
            get_string('repair:button', 'block_matrixchat', count($missing)),
            'post',
            single_button::BUTTON_DANGER,
        ),
        $pageurl,
    );
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::tag('p', get_string('repair:intro', 'block_matrixchat'));

if ($result['total'] === 0) {
    echo $pending;
    echo $OUTPUT->notification(get_string('repair:norooms', 'block_matrixchat'), 'info', false);
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::tag('p', get_string('repair:summary', 'block_matrixchat', $counts));
echo $pending;

if (empty($missing)) {
    echo $OUTPUT->notification(get_string('repair:nothing', 'block_matrixchat'), 'success', false);
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->heading(get_string('repair:missingheading', 'block_matrixchat'), 3);
$items = [];
foreach ($missing as $room) {
    $name = format_string($room->coursename, true, ['context' => context_course::instance($room->courseid)]);
    $link = html_writer::link(new moodle_url('/course/view.php', ['id' => $room->courseid]), $name);
    $items[] = $room->active ? $link : get_string('repair:inactive', 'block_matrixchat', $link);
}
echo html_writer::alist($items);
echo $OUTPUT->single_button(
    new moodle_url($pageurl, ['action' => 'confirm']),
    get_string('repair:button', 'block_matrixchat', count($missing)),
    'get',
);
echo $OUTPUT->footer();
