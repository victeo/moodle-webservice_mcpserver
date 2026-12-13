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
use core_external\external_single_structure;
use core_external\external_value;
use webservice_mcpserver\local\helper;

/**
 * How many students completed the course, by its course completion criteria.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_course_completion extends external_api {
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

        return self::build($course, $context);
    }

    /**
     * Report data, shared with report_course_summary.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @return array
     */
    public static function build(\stdClass $course, \context_course $context): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');

        $students = helper::get_students($context);
        $info = new \completion_info($course);
        $completed = 0;
        if ($students && $info->is_enabled()) {
            [$usql, $uparams] = $DB->get_in_or_equal(array_keys($students), SQL_PARAMS_NAMED);
            $completed = $DB->count_records_select(
                'course_completions',
                "course = :courseid AND timecompleted IS NOT NULL AND userid $usql",
                ['courseid' => $course->id] + $uparams
            );
        }

        return [
            'courseid' => (int) $course->id,
            'completionenabled' => (bool) $info->is_enabled(),
            'criteriaset' => (bool) $info->has_criteria(),
            'totalstudents' => count($students),
            'completed' => $completed,
            'percent' => helper::percent($completed, count($students)),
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
            'completionenabled' => new external_value(PARAM_BOOL, 'Completion tracking on for the course'),
            'criteriaset' => new external_value(PARAM_BOOL, 'Course completion criteria are set; if false nobody completes'),
            'totalstudents' => new external_value(PARAM_INT, 'Active enrolled students'),
            'completed' => new external_value(PARAM_INT, 'Students who completed the course'),
            'percent' => new external_value(PARAM_FLOAT, 'Completed as a percentage of students'),
        ]);
    }
}
