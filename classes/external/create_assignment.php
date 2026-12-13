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
 * Creates an Assignment (mod_assign), hidden from students.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_assignment extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'section' => new external_value(PARAM_INT, 'Section number (see get_course_structure)'),
            'name' => new external_value(PARAM_TEXT, 'Assignment title'),
            'instructions' => new external_value(PARAM_RAW, 'What students must do (HTML)'),
            'duedate' => new external_value(PARAM_INT, 'Due date, Unix timestamp; 0 = none', VALUE_DEFAULT, 0),
            'maxgrade' => new external_value(PARAM_INT, 'Maximum grade; 0 = not graded', VALUE_DEFAULT, 100),
            'onlinetext' => new external_value(PARAM_BOOL, 'Students may type their answer online', VALUE_DEFAULT, true),
            'filesubmissions' => new external_value(PARAM_BOOL, 'Students may upload files', VALUE_DEFAULT, true),
        ]);
    }

    /**
     * Creates the assignment.
     *
     * @param int $courseid
     * @param int $section
     * @param string $name
     * @param string $instructions
     * @param int $duedate
     * @param int $maxgrade
     * @param bool $onlinetext
     * @param bool $filesubmissions
     * @return array
     */
    public static function execute(
        int $courseid,
        int $section,
        string $name,
        string $instructions,
        int $duedate = 0,
        int $maxgrade = 100,
        bool $onlinetext = true,
        bool $filesubmissions = true
    ): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'section' => $section, 'name' => $name, 'instructions' => $instructions,
            'duedate' => $duedate, 'maxgrade' => $maxgrade, 'onlinetext' => $onlinetext,
            'filesubmissions' => $filesubmissions,
        ]);
        if (!$params['onlinetext'] && !$params['filesubmissions']) {
            throw new \invalid_parameter_exception('Allow at least one of onlinetext or filesubmissions.');
        }
        if ($params['maxgrade'] < 0) {
            throw new \invalid_parameter_exception('maxgrade cannot be negative.');
        }
        [$course] = helper::course_context($params['courseid']);

        $fields = [
            'name' => $params['name'],
            'alwaysshowdescription' => 1,
            'submissiondrafts' => 0,
            'requiresubmissionstatement' => 0,
            'sendnotifications' => 0,
            'sendlatenotifications' => 0,
            'sendstudentnotifications' => 1,
            'duedate' => $params['duedate'],
            'allowsubmissionsfromdate' => 0,
            'cutoffdate' => 0,
            'gradingduedate' => 0,
            'grade' => $params['maxgrade'],
            'teamsubmission' => 0,
            'requireallteammemberssubmit' => 0,
            'teamsubmissiongroupingid' => 0,
            'blindmarking' => 0,
            'hidegrader' => 0,
            'attemptreopenmethod' => 'untilpass',
            'maxattempts' => 1,
            'markingworkflow' => 0,
            'markingallocation' => 0,
            'markinganonymous' => 0,
            'preventsubmissionnotingroup' => 0,
            'activityformat' => 0,
            'timelimit' => 0,
            'submissionattachments' => 0,
            'assignsubmission_onlinetext_enabled' => (int) $params['onlinetext'],
            'assignsubmission_file_enabled' => (int) $params['filesubmissions'],
            'assignsubmission_file_maxfiles' => 5,
            'assignsubmission_file_maxsizebytes' => 0,
            'assignfeedback_comments_enabled' => 1,
        ];

        $moduleinfo = helper::create_hidden_module(
            $course,
            $params['section'],
            'assign',
            $fields,
            $params['instructions'],
            true,
            ['completionsubmit' => 1]
        );

        return helper::module_result($moduleinfo);
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return create_url::module_returns();
    }
}
