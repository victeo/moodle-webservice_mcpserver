<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Admin settings.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_description(
        'webservice_mcpserver/endpoint',
        get_string('endpoint', 'webservice_mcpserver'),
        get_string(
            'endpoint_desc',
            'webservice_mcpserver',
            (new moodle_url('/webservice/mcpserver/server.php'))->out(false)
        )
    ));

    $settings->add(new admin_setting_configcheckbox(
        'webservice_mcpserver/allowurltoken',
        get_string('allowurltoken', 'webservice_mcpserver'),
        get_string('allowurltoken_desc', 'webservice_mcpserver'),
        0
    ));

    $settings->add(new admin_setting_configtextarea(
        'webservice_mcpserver/allowedorigins',
        get_string('allowedorigins', 'webservice_mcpserver'),
        get_string('allowedorigins_desc', 'webservice_mcpserver'),
        '',
        PARAM_RAW_TRIMMED
    ));

    $settings->add(new admin_setting_configtextarea(
        'webservice_mcpserver/instructions',
        get_string('instructions', 'webservice_mcpserver'),
        get_string('instructions_desc', 'webservice_mcpserver'),
        '',
        PARAM_RAW_TRIMMED
    ));
}
