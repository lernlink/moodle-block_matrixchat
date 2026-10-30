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

use block_matrixchat\local\course_chat;
use block_matrixchat\output\chat;
use block_matrixchat\output\notice;

/**
 * Course chat block backed by the Matrix room of the course.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_matrixchat extends block_base {
    /** @var string Default message area height in side regions. */
    public const DEFAULT_HEIGHT_SIDE = '520px';
    /** @var string Default message area height in content regions. */
    public const DEFAULT_HEIGHT_CONTENT = '70vh';

    /**
     * Initialise the block.
     */
    public function init(): void {
        $this->title = get_string('defaulttitle', 'block_matrixchat');
    }

    /**
     * Apply the instance configuration.
     */
    public function specialization(): void {
        if (!empty($this->config->title)) {
            $this->title = format_string($this->config->title, true, ['context' => $this->context]);
        }
    }

    /**
     * The block only makes sense on course pages.
     *
     * @return array
     */
    public function applicable_formats(): array {
        return [
            'course-view' => true,
            'site' => false,
            'my' => false,
            'mod' => false,
        ];
    }

    /**
     * One chat per course.
     *
     * @return bool
     */
    public function instance_allow_multiple(): bool {
        return false;
    }

    /**
     * The block has admin settings.
     *
     * @return bool
     */
    public function has_config(): bool {
        return true;
    }

    /**
     * Build the block content.
     *
     * No request to the homeserver is made here; the history is loaded by JavaScript.
     *
     * @return stdClass|null
     */
    public function get_content(): ?stdClass {
        global $USER;

        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = new stdClass();
        $this->content->text = '';
        $this->content->footer = '';

        // Note: $this->page->course is a magic property, empty() would always be true.
        $course = $this->page->course;
        if (!$course || $course->id == SITEID) {
            return $this->content;
        }

        $coursechat = course_chat::for_course((int) $course->id, $USER);
        $status = $coursechat->get_status();
        $renderer = $this->page->get_renderer('core');

        switch ($status) {
            case course_chat::STATUS_OK:
                $chat = new chat($coursechat, $this->get_height());
                $this->content->text = $renderer->render($chat);
                $this->page->requires->js_call_amd('block_matrixchat/chat', 'init', [$chat->get_js_config($this->instance->id)]);
                break;

            case course_chat::STATUS_NOTCONFIGURED:
                // Only people who can manage the block get the hint; everybody else sees no block at all.
                if (has_capability('block/matrixchat:addinstance', $this->context)) {
                    $this->content->text = $renderer->render(new notice('notconfigured', 'info'));
                }
                break;

            case course_chat::STATUS_NOTENROLLED:
                $this->content->text = $renderer->render(new notice('notenrolled', 'info'));
                break;

            case course_chat::STATUS_NOMATRIXUSER:
                $this->content->text = $renderer->render(new notice('settingup', 'info'));
                break;

            default:
                $this->content->text = $renderer->render(new notice('noaccess', 'warning'));
                break;
        }

        return $this->content;
    }

    /**
     * Message area height from the instance configuration or the region default.
     *
     * @return string A CSS length.
     */
    protected function get_height(): string {
        $configured = isset($this->config->height) ? trim((string) $this->config->height) : '';
        if ($configured !== '' && preg_match('/^\d{2,4}(px|vh|rem|em)$/', $configured)) {
            return $configured;
        }
        $region = $this->instance->region ?? '';
        if (str_starts_with($region, 'side-')) {
            return self::DEFAULT_HEIGHT_SIDE;
        }
        return self::DEFAULT_HEIGHT_CONTENT;
    }

    /**
     * Add the container class to the block element.
     *
     * @return array
     */
    public function html_attributes(): array {
        $attributes = parent::html_attributes();
        $attributes['class'] .= ' block_matrixchat-container';
        return $attributes;
    }
}
