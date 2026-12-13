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
 * Counts students who have not opened a course in the last N days.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_inactive_students extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'days' => new external_value(PARAM_INT, 'A student is inactive after this many days without access', VALUE_DEFAULT, 7),
            'includenames' => new external_value(PARAM_BOOL, 'Also list the inactive students by name', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Runs the report.
     *
     * @param int $courseid
     * @param int $days
     * @param bool $includenames
     * @return array
     */
    public static function execute(int $courseid, int $days = 7, bool $includenames = false): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'days' => $days, 'includenames' => $includenames]
        );
        if ($params['days'] < 1) {
            throw new \invalid_parameter_exception('days must be 1 or more.');
        }
        [$course, $context] = helper::course_context($params['courseid']);
        helper::require_report_access($context, $params['includenames']);

        return self::build($course, $context, $params['days'], $params['includenames']);
    }

    /**
     * Report data, shared with report_course_summary.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param int $days
     * @param bool $includenames
     * @return array
     */
    public static function build(\stdClass $course, \context_course $context, int $days, bool $includenames): array {
        global $DB;

        $students = helper::get_students($context);
        $lastaccess = [];
        if ($students) {
            [$usql, $uparams] = $DB->get_in_or_equal(array_keys($students), SQL_PARAMS_NAMED);
            $lastaccess = $DB->get_records_select_menu(
                'user_lastaccess',
                "courseid = :courseid AND userid $usql",
                ['courseid' => $course->id] + $uparams,
                '',
                'userid, timeaccess'
            );
        }

        $cutoff = time() - $days * DAYSECS;
        $never = 0;
        $inactive = [];
        foreach ($students as $student) {
            $time = (int) ($lastaccess[$student->id] ?? 0);
            if ($time === 0) {
                $never++;
            }
            if ($time < $cutoff) {
                $inactive[] = [
                    'userid' => (int) $student->id,
                    'fullname' => fullname($student),
                    'lastaccess' => $time,
                ];
            }
        }

        return [
            'courseid' => (int) $course->id,
            'days' => $days,
            'totalstudents' => count($students),
            'activestudents' => count($students) - count($inactive),
            'inactivestudents' => count($inactive),
            'neveraccessed' => $never,
            'inactivepercent' => helper::percent(count($inactive), count($students)),
            'students' => $includenames ? $inactive : [],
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
            'days' => new external_value(PARAM_INT, 'Days without access used for the count'),
            'totalstudents' => new external_value(PARAM_INT, 'Active enrolled students'),
            'activestudents' => new external_value(PARAM_INT, 'Students who opened the course within the period'),
            'inactivestudents' => new external_value(PARAM_INT, 'Students without access in the period, including never'),
            'neveraccessed' => new external_value(PARAM_INT, 'Students who never opened the course'),
            'inactivepercent' => new external_value(PARAM_FLOAT, 'Inactive students as a percentage of all students'),
            'students' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'User id'),
                'fullname' => new external_value(PARAM_TEXT, 'Full name'),
                'lastaccess' => new external_value(PARAM_INT, 'Last access to the course, Unix timestamp; 0 = never'),
            ]), 'Inactive students; empty unless includenames is true'),
        ]);
    }
}
