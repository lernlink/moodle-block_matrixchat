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

// Maintenance page, shown next to the settings in the admin tree.
$ADMIN->add('blocksettings', new admin_externalpage(
    'block_matrixchat_repair',
    get_string('repair:menu', 'block_matrixchat'),
    new moodle_url('/blocks/matrixchat/repair.php'),
    'moodle/site:config',
));

if ($ADMIN->fulltree) {
    // Core adds the settings page of a communication provider (section "type_name") only while the
    // communication subsystem is enabled; without it the link goes to the page that enables it.
    if (\core_communication\api::is_available()) {
        $providerurl = new moodle_url('/admin/settings.php', ['section' => 'communication_matrix']);
        $connectiondesc = get_string('settings:communicationheading_desc', 'block_matrixchat', $providerurl->out());
    } else {
        $experimentalurl = new moodle_url('/admin/settings.php', ['section' => 'experimentalsettings']);
        $connectiondesc = get_string('settings:communicationheading_disabled', 'block_matrixchat', $experimentalurl->out());
    }
    $settings->add(new admin_setting_heading(
        'block_matrixchat/communicationheading',
        get_string('settings:communicationheading', 'block_matrixchat'),
        $connectiondesc,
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

    $settings->add(new admin_setting_configcheckbox(
        'block_matrixchat/avoidpagebuttons',
        get_string('settings:avoidpagebuttons', 'block_matrixchat'),
        get_string('settings:avoidpagebuttons_desc', 'block_matrixchat'),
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

    // This setting needs lang_string objects: core calls out() on the name when it renders the field.
    $settings->add(new admin_setting_filetypes(
        'block_matrixchat/allowedfiletypes',
        new lang_string('settings:allowedfiletypes', 'block_matrixchat'),
        new lang_string('settings:allowedfiletypes_desc', 'block_matrixchat'),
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

    $repairurl = new moodle_url('/blocks/matrixchat/repair.php');
    $settings->add(new admin_setting_heading(
        'block_matrixchat/repairheading',
        get_string('settings:repairheading', 'block_matrixchat'),
        get_string('settings:repairheading_desc', 'block_matrixchat', $repairurl->out()),
    ));
}
