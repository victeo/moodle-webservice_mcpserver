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
 * External functions and the predefined "MCP server" service.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'webservice_mcpserver_get_course_structure' => [
        'classname' => 'webservice_mcpserver\external\get_course_structure',
        'description' => 'Outline of a course: its sections (with the section number the create tools need) and the '
            . 'modules in each. Call it before adding content.',
        'type' => 'read',
    ],
    'webservice_mcpserver_create_course' => [
        'classname' => 'webservice_mcpserver\external\create_course',
        'description' => 'Create a course in a category. It is created hidden from students, with completion tracking on.',
        'type' => 'write',
        'capabilities' => 'moodle/course:create',
    ],
    'webservice_mcpserver_create_section' => [
        'classname' => 'webservice_mcpserver\external\create_section',
        'description' => 'Add a section (unit, week or topic) at the end of a course, hidden from students. '
            . 'Returns the section number to use with the create tools.',
        'type' => 'write',
        'capabilities' => 'moodle/course:update, moodle/course:sectionvisibility',
    ],
    'webservice_mcpserver_create_page' => [
        'classname' => 'webservice_mcpserver\external\create_page',
        'description' => 'Add a Page resource (HTML content) to a course section, hidden from students.',
        'type' => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/page:addinstance',
    ],
    'webservice_mcpserver_create_url' => [
        'classname' => 'webservice_mcpserver\external\create_url',
        'description' => 'Add a URL resource (link to an external site) to a course section, hidden from students.',
        'type' => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/url:addinstance',
    ],
    'webservice_mcpserver_create_label' => [
        'classname' => 'webservice_mcpserver\external\create_label',
        'description' => 'Add a Text and media area (text shown on the course page itself) to a section, hidden from students.',
        'type' => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/label:addinstance',
    ],
    'webservice_mcpserver_create_file' => [
        'classname' => 'webservice_mcpserver\external\create_file',
        'description' => 'Add a File resource (PDF, slides, audio...) sent as base64 to a course section, hidden from students.',
        'type' => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/resource:addinstance',
    ],
    'webservice_mcpserver_create_assignment' => [
        'classname' => 'webservice_mcpserver\external\create_assignment',
        'description' => 'Add an Assignment (online text and/or file submission, due date, maximum grade) to a course '
            . 'section, hidden from students.',
        'type' => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/assign:addinstance',
    ],
    'webservice_mcpserver_set_visibility' => [
        'classname' => 'webservice_mcpserver\external\set_visibility',
        'description' => 'Show or hide a course, a section or a module for students. Everything the create tools make '
            . 'starts hidden; use this to publish it after a person has reviewed it.',
        'type' => 'write',
    ],
    'webservice_mcpserver_report_inactive_students' => [
        'classname' => 'webservice_mcpserver\external\report_inactive_students',
        'description' => 'Count students who have not opened a course in the last N days, and those who never did. '
            . 'Names only when includenames is true.',
        'type' => 'read',
        'capabilities' => 'webservice/mcpserver:viewreports',
    ],
    'webservice_mcpserver_report_activity_completion' => [
        'classname' => 'webservice_mcpserver\external\report_activity_completion',
        'description' => 'For each activity that tracks completion, how many students completed it.',
        'type' => 'read',
        'capabilities' => 'webservice/mcpserver:viewreports',
    ],
    'webservice_mcpserver_report_student_progress' => [
        'classname' => 'webservice_mcpserver\external\report_student_progress',
        'description' => 'How many activities each student completed: averages, students with none and with all. '
            . 'Per-student rows only when includenames is true.',
        'type' => 'read',
        'capabilities' => 'webservice/mcpserver:viewreports',
    ],
    'webservice_mcpserver_report_course_completion' => [
        'classname' => 'webservice_mcpserver\external\report_course_completion',
        'description' => 'How many students completed the course, according to its course completion criteria.',
        'type' => 'read',
        'capabilities' => 'webservice/mcpserver:viewreports',
    ],
    'webservice_mcpserver_report_pending_submissions' => [
        'classname' => 'webservice_mcpserver\external\report_pending_submissions',
        'description' => 'For each assignment: students who submitted, who have not, and submissions waiting for a grade.',
        'type' => 'read',
        'capabilities' => 'webservice/mcpserver:viewreports',
    ],
    'webservice_mcpserver_report_course_summary' => [
        'classname' => 'webservice_mcpserver\external\report_course_summary',
        'description' => 'Overview of a course in one call: students, inactive students, average progress, course '
            . 'completions and submissions waiting for a grade.',
        'type' => 'read',
        'capabilities' => 'webservice/mcpserver:viewreports',
    ],
];

$services = [
    'MCP server' => [
        'shortname' => 'webservice_mcpserver',
        'functions' => [
            'core_webservice_get_site_info',
            'core_course_get_categories',
            'core_course_search_courses',
            'webservice_mcpserver_get_course_structure',
            'webservice_mcpserver_create_course',
            'webservice_mcpserver_create_section',
            'webservice_mcpserver_create_page',
            'webservice_mcpserver_create_url',
            'webservice_mcpserver_create_label',
            'webservice_mcpserver_create_file',
            'webservice_mcpserver_create_assignment',
            'webservice_mcpserver_set_visibility',
            'webservice_mcpserver_report_inactive_students',
            'webservice_mcpserver_report_activity_completion',
            'webservice_mcpserver_report_student_progress',
            'webservice_mcpserver_report_course_completion',
            'webservice_mcpserver_report_pending_submissions',
            'webservice_mcpserver_report_course_summary',
        ],
        'enabled' => 0,
        'restrictedusers' => 1,
        'downloadfiles' => 0,
        'uploadfiles' => 0,
    ],
];
