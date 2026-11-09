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

namespace block_matrixchat\event;

/**
 * A chat message, attachment or reaction was deleted (redacted) from the course room.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - string eventid: Matrix id of the deleted event.
 *      - string eventtype: Matrix type of the deleted event.
 *      - bool moderated: Whether a moderator deleted the event of another participant.
 * }
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class message_deleted extends \core\event\base {
    /**
     * Init method.
     */
    protected function init() {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventmessagedeleted', 'block_matrixchat');
    }

    /**
     * Description for the logs (not translated, as for core events).
     *
     * @return string
     */
    public function get_description() {
        $eventid = s($this->other['eventid']);
        if (!empty($this->other['moderated'])) {
            $author = $this->relateduserid ? "of the user with id '{$this->relateduserid}' " : 'of another participant ';
            return "The user with id '{$this->userid}' deleted the chat message '{$eventid}' {$author}"
                . "in the course with id '{$this->courseid}' as a moderator.";
        }
        return "The user with id '{$this->userid}' deleted their chat event '{$eventid}' "
            . "in the course with id '{$this->courseid}'.";
    }

    /**
     * Link to the course page that shows the chat block.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/course/view.php', ['id' => $this->courseid]);
    }

    /**
     * Validate the event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if ($this->contextlevel != CONTEXT_COURSE) {
            throw new \coding_exception('The context must be a course context.');
        }
        foreach (['eventid', 'eventtype', 'moderated'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
    }

    /**
     * Mapping of the other data for backup and restore of logs.
     *
     * @return bool The values are Matrix ids, nothing to map.
     */
    public static function get_other_mapping() {
        return false;
    }
}
