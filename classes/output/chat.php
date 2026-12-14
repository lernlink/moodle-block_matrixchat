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
use block_matrixchat\local\notification_preferences;
use block_matrixchat\local\upload_manager;
use renderable;
use renderer_base;
use templatable;

/**
 * The chat shell rendered into the block; messages are loaded by JavaScript.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chat implements renderable, templatable {
    /** @var int Default poll interval in seconds. */
    public const DEFAULT_POLL_INTERVAL = 10;
    /** @var int Smallest poll interval an admin may configure. */
    public const MIN_POLL_INTERVAL = 3;

    /** @var string Unique id suffix for element ids. */
    protected string $uniqid;

    /**
     * Constructor.
     *
     * @param course_chat $coursechat The course chat of the current user.
     * @param string $height CSS height of the message area.
     */
    public function __construct(
        /** @var course_chat The course chat. */
        protected course_chat $coursechat,
        /** @var string CSS height of the message area. */
        protected string $height,
    ) {
        $this->uniqid = 'block_matrixchat_' . $coursechat->get_course()->id;
    }

    /**
     * Template context.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $USER;
        $room = $this->coursechat->get_room();
        $context = $this->coursechat->get_context();
        return [
            'uniqid' => $this->uniqid,
            'courseid' => (int) $this->coursechat->get_course()->id,
            'roomname' => format_string($room ? $room->name : '', true, ['context' => $context]),
            'height' => $this->height,
            'shownotifytoggle' => notification_preferences::site_enabled(),
            'notifyon' => notification_preferences::is_enabled((int) $USER->id, (int) $this->coursechat->get_course()->id),
            'ownright' => (bool) get_config('block_matrixchat', 'ownmessagesright'),
            'canpost' => $this->coursechat->can_post(),
            'maxlength' => course_chat::get_max_message_length(),
            'uploadenabled' => $this->is_upload_enabled(),
            'uploadaccept' => $this->is_upload_enabled() ? upload_manager::get_accept() : '',
            'emojienabled' => true,
            'candelete' => $this->coursechat->can_delete_own(),
            'sesskey' => sesskey(),
        ];
    }

    /**
     * Configuration passed to the JavaScript module.
     *
     * @param int $instanceid The block instance id.
     * @return array
     */
    public function get_js_config(int $instanceid): array {
        $pollinterval = (int) get_config('block_matrixchat', 'pollinterval');
        if ($pollinterval < self::MIN_POLL_INTERVAL) {
            $pollinterval = self::DEFAULT_POLL_INTERVAL;
        }
        return [
            'rootId' => $this->uniqid,
            'instanceId' => $instanceid,
            'courseId' => (int) $this->coursechat->get_course()->id,
            'pollInterval' => $pollinterval,
            'pageSize' => (int) get_config('block_matrixchat', 'pagesize') ?: course_chat::DEFAULT_PAGE_SIZE,
            'maxLength' => course_chat::get_max_message_length(),
            'canPost' => $this->coursechat->can_post(),
            'uploadEnabled' => $this->is_upload_enabled(),
            'canEdit' => $this->coursechat->can_edit_own(),
            'canDelete' => $this->coursechat->can_delete_own(),
            'canModerate' => $this->coursechat->can_delete_any(),
            'self' => $this->coursechat->get_self_sender(),
            'avoidPageButtons' => (bool) get_config('block_matrixchat', 'avoidpagebuttons'),
            'uploadUrl' => (new \moodle_url('/blocks/matrixchat/upload.php'))->out(false),
            // The homeserver limit is checked server-side; the browser only pre-checks the plugin limit.
            'maxUploadBytes' => (new upload_manager($this->coursechat))->get_max_bytes(false),
        ];
    }

    /**
     * Whether the current user may upload files.
     *
     * @return bool
     */
    protected function is_upload_enabled(): bool {
        return $this->coursechat->can_post() && $this->coursechat->can_upload();
    }
}
