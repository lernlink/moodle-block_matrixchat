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
 * Admin settings for block_matrixchat.
 *
 * @package    block_matrixchat
 * @copyright  2026 lern.link GmbH | Vadym Nersesov <nersesov.vadim@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $providerurl = new moodle_url('/admin/settings.php', ['section' => 'communicationsettingmatrix']);
    $settings->add(new admin_setting_heading(
        'block_matrixchat/communicationheading',
        get_string('settings:communicationheading', 'block_matrixchat'),
        get_string('settings:communicationheading_desc', 'block_matrixchat', $providerurl->out()),
    ));

    $settings->add(new admin_setting_configtext(
        'block_matrixchat/pollinterval',
        get_string('settings:pollinterval', 'block_matrixchat'),
        get_string('settings:pollinterval_desc', 'block_matrixchat'),
        10,
        PARAM_INT,
    ));

    $settings->add(new admin_setting_configtext(
        'block_matrixchat/pagesize',
        get_string('settings:pagesize', 'block_matrixchat'),
        get_string('settings:pagesize_desc', 'block_matrixchat'),
        30,
        PARAM_INT,
    ));

    $settings->add(new admin_setting_configtext(
        'block_matrixchat/maxmessagelength',
        get_string('settings:maxmessagelength', 'block_matrixchat'),
        get_string('settings:maxmessagelength_desc', 'block_matrixchat'),
        4000,
        PARAM_INT,
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_matrixchat/ownmessagesright',
        get_string('settings:ownmessagesright', 'block_matrixchat'),
        get_string('settings:ownmessagesright_desc', 'block_matrixchat'),
        0,
    ));

    $settings->add(new admin_setting_heading(
        'block_matrixchat/uploadheading',
        get_string('settings:uploadheading', 'block_matrixchat'),
        get_string('settings:uploadheading_desc', 'block_matrixchat'),
    ));

    $settings->add(new admin_setting_configselect(
        'block_matrixchat/maxuploadsize',
        get_string('settings:maxuploadsize', 'block_matrixchat'),
        get_string('settings:maxuploadsize_desc', 'block_matrixchat'),
        \block_matrixchat\local\upload_manager::DEFAULT_MAX_BYTES,
        get_max_upload_sizes($CFG->maxbytes),
    ));

    $settings->add(new admin_setting_filetypes(
        'block_matrixchat/allowedfiletypes',
        get_string('settings:allowedfiletypes', 'block_matrixchat'),
        get_string('settings:allowedfiletypes_desc', 'block_matrixchat'),
        \block_matrixchat\local\upload_manager::DEFAULT_FILETYPES,
    ));

    $settings->add(new admin_setting_heading(
        'block_matrixchat/notificationheading',
        get_string('settings:notificationheading', 'block_matrixchat'),
        get_string('settings:notificationheading_desc', 'block_matrixchat'),
    ));

    $settings->add(new admin_setting_configcheckbox(
        'block_matrixchat/notificationsenabled',
        get_string('settings:notificationsenabled', 'block_matrixchat'),
        get_string('settings:notificationsenabled_desc', 'block_matrixchat'),
        1,
    ));

    $settings->add(new admin_setting_configtext(
        'block_matrixchat/tokenlifetime',
        get_string('settings:tokenlifetime', 'block_matrixchat'),
        get_string('settings:tokenlifetime_desc', 'block_matrixchat'),
        24,
        PARAM_INT,
    ));
}
