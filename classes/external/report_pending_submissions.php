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
 * For each assignment: submitted, missing and waiting for grading.
 *
 * Counts individual submissions; group submissions are not counted.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_pending_submissions extends external_api {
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
        global $DB;

        $students = helper::get_students($context);
        $total = count($students);
        $assignments = [];
        $modinfo = get_fast_modinfo($course);

        foreach ($modinfo->get_instances_of('assign') as $cm) {
            if ($cm->deletioninprogress) {
                continue;
            }
            $submitted = 0;
            $needsgrading = 0;
            if ($students) {
                [$usql, $uparams] = $DB->get_in_or_equal(array_keys($students), SQL_PARAMS_NAMED);
                $sql = "SELECT COUNT(1) AS submitted,
                               SUM(CASE WHEN g.id IS NULL OR g.grade IS NULL OR g.grade < 0
                                             OR g.timemodified < s.timemodified THEN 1 ELSE 0 END) AS needsgrading
                          FROM {assign_submission} s
                     LEFT JOIN {assign_grades} g
                               ON g.assignment = s.assignment AND g.userid = s.userid AND g.attemptnumber = s.attemptnumber
                         WHERE s.assignment = :assignid AND s.latest = 1 AND s.status = :status AND s.userid $usql";
                $row = $DB->get_record_sql(
                    $sql,
                    ['assignid' => $cm->instance, 'status' => 'submitted'] + $uparams
                );
                $submitted = (int) $row->submitted;
                $needsgrading = (int) $row->needsgrading;
            }
            $assignments[] = [
                'cmid' => (int) $cm->id,
                'name' => $cm->get_formatted_name(),
                'duedate' => (int) ($cm->customdata['duedate'] ?? 0),
                'visible' => (bool) $cm->visible,
                'submitted' => $submitted,
                'notsubmitted' => $total - $submitted,
                'needsgrading' => $needsgrading,
            ];
        }

        return [
            'courseid' => (int) $course->id,
            'totalstudents' => $total,
            'assignments' => $assignments,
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
            'assignments' => new external_multiple_structure(new external_single_structure([
                'cmid' => new external_value(PARAM_INT, 'Course module id'),
                'name' => new external_value(PARAM_TEXT, 'Assignment name'),
                'duedate' => new external_value(PARAM_INT, 'Due date, Unix timestamp; 0 = none'),
                'visible' => new external_value(PARAM_BOOL, 'Visible to students'),
                'submitted' => new external_value(PARAM_INT, 'Students who submitted'),
                'notsubmitted' => new external_value(PARAM_INT, 'Students who have not submitted'),
                'needsgrading' => new external_value(PARAM_INT, 'Submissions waiting for a grade'),
            ])),
        ]);
    }
}
