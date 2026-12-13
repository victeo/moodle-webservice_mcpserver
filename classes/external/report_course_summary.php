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
 * One call overview of a course: students, inactivity, progress, completion and grading backlog.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_course_summary extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'days' => new external_value(PARAM_INT, 'A student is inactive after this many days without access', VALUE_DEFAULT, 7),
        ]);
    }

    /**
     * Runs the report.
     *
     * @param int $courseid
     * @param int $days
     * @return array
     */
    public static function execute(int $courseid, int $days = 7): array {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'days' => $days]);
        if ($params['days'] < 1) {
            throw new \invalid_parameter_exception('days must be 1 or more.');
        }
        [$course, $context] = helper::course_context($params['courseid']);
        helper::require_report_access($context, false);

        $inactive = report_inactive_students::build($course, $context, $params['days'], false);
        $progress = report_student_progress::build($course, $context, false);
        $completion = report_course_completion::build($course, $context);
        $pending = report_pending_submissions::build($course, $context);

        return [
            'courseid' => (int) $course->id,
            'fullname' => format_string($course->fullname, true, ['context' => $context]),
            'visible' => (bool) $course->visible,
            'totalstudents' => $inactive['totalstudents'],
            'days' => $params['days'],
            'inactivestudents' => $inactive['inactivestudents'],
            'neveraccessed' => $inactive['neveraccessed'],
            'totalactivities' => $progress['totalactivities'],
            'averagecompletionpercent' => $progress['averagepercent'],
            'coursecompleted' => $completion['completed'],
            'assignments' => count($pending['assignments']),
            'submissionsneedinggrading' => array_sum(array_column($pending['assignments'], 'needsgrading')),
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
            'fullname' => new external_value(PARAM_TEXT, 'Course name'),
            'visible' => new external_value(PARAM_BOOL, 'Visible to students'),
            'totalstudents' => new external_value(PARAM_INT, 'Active enrolled students'),
            'days' => new external_value(PARAM_INT, 'Days without access used for inactivity'),
            'inactivestudents' => new external_value(PARAM_INT, 'Students without access in the period'),
            'neveraccessed' => new external_value(PARAM_INT, 'Students who never opened the course'),
            'totalactivities' => new external_value(PARAM_INT, 'Activities that track completion'),
            'averagecompletionpercent' => new external_value(PARAM_FLOAT, 'Average activity completion, as a percentage'),
            'coursecompleted' => new external_value(PARAM_INT, 'Students who completed the course'),
            'assignments' => new external_value(PARAM_INT, 'Assignments in the course'),
            'submissionsneedinggrading' => new external_value(PARAM_INT, 'Assignment submissions waiting for a grade'),
        ]);
    }
}
