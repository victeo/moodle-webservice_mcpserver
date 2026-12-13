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
 * How many activities each student completed, summarised, with names only on request.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_student_progress extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'includenames' => new external_value(PARAM_BOOL, 'Also list each student with their count', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Runs the report.
     *
     * @param int $courseid
     * @param bool $includenames
     * @return array
     */
    public static function execute(int $courseid, bool $includenames = false): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'includenames' => $includenames]
        );
        [$course, $context] = helper::course_context($params['courseid']);
        helper::require_report_access($context, $params['includenames']);

        return self::build($course, $context, $params['includenames']);
    }

    /**
     * Report data, shared with report_course_summary.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param bool $includenames
     * @return array
     */
    public static function build(\stdClass $course, \context_course $context, bool $includenames): array {
        $students = helper::get_students($context);
        [$cms, , $byuser] = helper::completion_counts($course, array_keys($students));
        $totalactivities = count($cms);
        $total = count($students);

        $none = 0;
        $all = 0;
        $list = [];
        foreach ($students as $student) {
            $done = $byuser[$student->id] ?? 0;
            if ($done === 0) {
                $none++;
            }
            if ($totalactivities > 0 && $done === $totalactivities) {
                $all++;
            }
            $list[] = [
                'userid' => (int) $student->id,
                'fullname' => fullname($student),
                'completed' => $done,
                'percent' => helper::percent($done, $totalactivities),
            ];
        }

        return [
            'courseid' => (int) $course->id,
            'totalstudents' => $total,
            'totalactivities' => $totalactivities,
            'averagecompleted' => $total ? round(array_sum($byuser) / $total, 1) : 0.0,
            'averagepercent' => $total ? helper::percent(array_sum($byuser), $total * $totalactivities) : 0.0,
            'nonecompleted' => $none,
            'allcompleted' => $all,
            'students' => $includenames ? $list : [],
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
            'totalstudents' => new external_value(PARAM_INT, 'Active enrolled students'),
            'totalactivities' => new external_value(PARAM_INT, 'Activities that track completion'),
            'averagecompleted' => new external_value(PARAM_FLOAT, 'Average activities completed per student'),
            'averagepercent' => new external_value(PARAM_FLOAT, 'Average completion, as a percentage'),
            'nonecompleted' => new external_value(PARAM_INT, 'Students who completed no activity'),
            'allcompleted' => new external_value(PARAM_INT, 'Students who completed every activity'),
            'students' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'User id'),
                'fullname' => new external_value(PARAM_TEXT, 'Full name'),
                'completed' => new external_value(PARAM_INT, 'Activities completed'),
                'percent' => new external_value(PARAM_FLOAT, 'Completed as a percentage of activities'),
            ]), 'One row per student; empty unless includenames is true'),
        ]);
    }
}
