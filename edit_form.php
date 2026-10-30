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
 * Instance configuration form for block_matrixchat.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_matrixchat_edit_form extends block_edit_form {
    /**
     * Instance specific fields.
     *
     * @param MoodleQuickForm $mform The form.
     */
    protected function specific_definition($mform): void {
        $mform->addElement('header', 'configheader', get_string('blocksettings', 'block'));

        $mform->addElement('text', 'config_title', get_string('config:title', 'block_matrixchat'));
        $mform->setType('config_title', PARAM_TEXT);
        $mform->setDefault('config_title', get_string('defaulttitle', 'block_matrixchat'));

        $mform->addElement('text', 'config_height', get_string('config:height', 'block_matrixchat'));
        $mform->setType('config_height', PARAM_ALPHANUM);
        $mform->addHelpButton('config_height', 'config:height', 'block_matrixchat');
    }

    /**
     * Validate the height as a simple CSS length.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors keyed by field name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $height = trim((string) ($data['config_height'] ?? ''));
        if ($height !== '' && !preg_match('/^\d{2,4}(px|vh|rem|em)$/', $height)) {
            $errors['config_height'] = get_string('config:height_desc', 'block_matrixchat');
        }
        return $errors;
    }
}
