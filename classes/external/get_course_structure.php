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

namespace webservice_mcpserver\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use webservice_mcpserver\local\helper;

/**
 * Compact outline of a course: its sections and the modules in each.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_course_structure extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
        ]);
    }

    /**
     * Returns the course outline visible to the current user.
     *
     * @param int $courseid
     * @return array
     */
    public static function execute(int $courseid): array {
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        [$course, $context] = helper::course_context($courseid);

        $modinfo = get_fast_modinfo($course);
        $format = course_get_format($course);
        $sections = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            if (!$section->uservisible) {
                continue;
            }
            $modules = [];
            foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
                $cm = $modinfo->get_cm($cmid);
                if (!$cm->uservisible || $cm->deletioninprogress) {
                    continue;
                }
                $modules[] = [
                    'cmid' => (int) $cm->id,
                    'modname' => $cm->modname,
                    'name' => $cm->get_formatted_name(),
                    'visible' => (bool) $cm->visible,
                    'url' => $cm->url ? $cm->url->out(false) : '',
                ];
            }
            $summary = content_to_text((string) $section->summary, $section->summaryformat);
            $sections[] = [
                'id' => (int) $section->id,
                'section' => (int) $section->section,
                'name' => $format->get_section_name($section),
                'visible' => (bool) $section->visible,
                'summary' => \core_text::substr(trim($summary), 0, 300),
                'modules' => $modules,
            ];
        }

        return [
            'course' => [
                'id' => (int) $course->id,
                'fullname' => format_string($course->fullname, true, ['context' => $context]),
                'shortname' => format_string($course->shortname, true, ['context' => $context]),
                'visible' => (bool) $course->visible,
                'completionenabled' => (bool) $course->enablecompletion,
                'url' => course_get_url($course)->out(false),
            ],
            'sections' => $sections,
        ];
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'course' => new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Course id'),
                'fullname' => new external_value(PARAM_TEXT, 'Full name'),
                'shortname' => new external_value(PARAM_TEXT, 'Short name'),
                'visible' => new external_value(PARAM_BOOL, 'Visible to students'),
                'completionenabled' => new external_value(PARAM_BOOL, 'Completion tracking enabled'),
                'url' => new external_value(PARAM_URL, 'Course URL'),
            ]),
            'sections' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Section id'),
                'section' => new external_value(PARAM_INT, 'Section number, used by the create_* tools'),
                'name' => new external_value(PARAM_TEXT, 'Section name'),
                'visible' => new external_value(PARAM_BOOL, 'Visible to students'),
                'summary' => new external_value(PARAM_TEXT, 'Summary as plain text, at most 300 characters'),
                'modules' => new external_multiple_structure(new external_single_structure([
                    'cmid' => new external_value(PARAM_INT, 'Course module id'),
                    'modname' => new external_value(PARAM_PLUGIN, 'Module type, such as page or assign'),
                    'name' => new external_value(PARAM_TEXT, 'Module name'),
                    'visible' => new external_value(PARAM_BOOL, 'Visible to students'),
                    'url' => new external_value(PARAM_URL, 'Module URL, empty for labels'),
                ])),
            ])),
        ]);
    }
}
