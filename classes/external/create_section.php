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

use core_courseformat\formatactions;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use webservice_mcpserver\local\helper;

/**
 * Adds a section (a unit, week or topic) to the end of a course, hidden from students.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_section extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'name' => new external_value(PARAM_TEXT, 'Section name'),
            'summary' => new external_value(PARAM_RAW, 'Section summary (HTML)', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Creates the section.
     *
     * @param int $courseid
     * @param string $name
     * @param string $summary
     * @return array
     */
    public static function execute(int $courseid, string $name, string $summary = ''): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'name' => $name, 'summary' => $summary]
        );
        [$course, $context] = helper::course_context($params['courseid']);
        require_capability('moodle/course:update', $context);
        require_capability('moodle/course:sectionvisibility', $context);

        $actions = formatactions::section($course);
        $record = $actions->create();
        $sectioninfo = get_fast_modinfo($course->id)->get_section_info_by_id($record->id, MUST_EXIST);
        $actions->update($sectioninfo, [
            'name' => $params['name'],
            'summary' => $params['summary'],
            'summaryformat' => FORMAT_HTML,
            'visible' => 0,
        ]);

        return [
            'sectionid' => (int) $record->id,
            'section' => (int) $record->section,
            'visible' => false,
        ];
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'sectionid' => new external_value(PARAM_INT, 'Section id'),
            'section' => new external_value(PARAM_INT, 'Section number, to use in the create_* tools'),
            'visible' => new external_value(PARAM_BOOL, 'Always false: publish it with set_visibility'),
        ]);
    }
}
