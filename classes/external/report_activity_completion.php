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
 * For each activity that tracks completion: how many students completed it.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_activity_completion extends external_api {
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
     * Runs the report.
     *
     * @param int $courseid
     * @return array
     */
    public static function execute(int $courseid): array {
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        [$course, $context] = helper::course_context($courseid);
        helper::require_report_access($context, false);

        $students = helper::get_students($context);
        [$cms, $bycm] = helper::completion_counts($course, array_keys($students));
        $total = count($students);

        $activities = [];
        foreach ($cms as $cm) {
            $activities[] = [
                'cmid' => (int) $cm->id,
                'modname' => $cm->modname,
                'name' => $cm->get_formatted_name(),
                'section' => (int) $cm->sectionnum,
                'visible' => (bool) $cm->visible,
                'completed' => $bycm[$cm->id],
                'notcompleted' => $total - $bycm[$cm->id],
                'percent' => helper::percent($bycm[$cm->id], $total),
            ];
        }

        return [
            'courseid' => (int) $course->id,
            'completionenabled' => (bool) $course->enablecompletion,
            'totalstudents' => $total,
            'activities' => $activities,
        ];
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'completionenabled' => new external_value(
                PARAM_BOOL,
                'Completion tracking on for the course; if false the list is empty'
            ),
            'totalstudents' => new external_value(PARAM_INT, 'Active enrolled students'),
            'activities' => new external_multiple_structure(new external_single_structure([
                'cmid' => new external_value(PARAM_INT, 'Course module id'),
                'modname' => new external_value(PARAM_PLUGIN, 'Module type'),
                'name' => new external_value(PARAM_TEXT, 'Activity name'),
                'section' => new external_value(PARAM_INT, 'Section number'),
                'visible' => new external_value(PARAM_BOOL, 'Visible to students'),
                'completed' => new external_value(PARAM_INT, 'Students who completed it'),
                'notcompleted' => new external_value(PARAM_INT, 'Students who did not'),
                'percent' => new external_value(PARAM_FLOAT, 'Completed as a percentage of students'),
            ]), 'Activities that track completion, in course order'),
        ]);
    }
}
