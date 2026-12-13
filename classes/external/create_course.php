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

/**
 * Creates a course, hidden from students, with completion tracking on.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_course extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'categoryid' => new external_value(PARAM_INT, 'Category id (see core_course_get_categories)'),
            'fullname' => new external_value(PARAM_TEXT, 'Full name'),
            'shortname' => new external_value(PARAM_TEXT, 'Short name, unique on the site'),
            'summary' => new external_value(PARAM_RAW, 'Summary (HTML)', VALUE_DEFAULT, ''),
            'startdate' => new external_value(PARAM_INT, 'Start date, Unix timestamp; 0 = today', VALUE_DEFAULT, 0),
            'enddate' => new external_value(PARAM_INT, 'End date, Unix timestamp; 0 = no end date', VALUE_DEFAULT, 0),
            'numsections' => new external_value(PARAM_INT, 'Number of empty sections to create', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Creates the course.
     *
     * @param int $categoryid
     * @param string $fullname
     * @param string $shortname
     * @param string $summary
     * @param int $startdate
     * @param int $enddate
     * @param int $numsections
     * @return array
     */
    public static function execute(
        int $categoryid,
        string $fullname,
        string $shortname,
        string $summary = '',
        int $startdate = 0,
        int $enddate = 0,
        int $numsections = 0
    ): array {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/course/lib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'categoryid' => $categoryid,
            'fullname' => $fullname,
            'shortname' => $shortname,
            'summary' => $summary,
            'startdate' => $startdate,
            'enddate' => $enddate,
            'numsections' => $numsections,
        ]);

        $category = \core_course_category::get($params['categoryid']);
        $context = \context_coursecat::instance($category->id);
        self::validate_context($context);
        require_capability('moodle/course:create', $context);

        if (trim($params['fullname']) === '' || trim($params['shortname']) === '') {
            throw new \invalid_parameter_exception('fullname and shortname cannot be empty.');
        }
        if ($params['numsections'] < 0 || $params['numsections'] > 52) {
            throw new \invalid_parameter_exception('numsections must be between 0 and 52.');
        }

        $startdate = $params['startdate'] ?: usergetmidnight(time());
        $data = (object) [
            'category' => $category->id,
            'fullname' => $params['fullname'],
            'shortname' => $params['shortname'],
            'summary' => $params['summary'],
            'summaryformat' => FORMAT_HTML,
            'startdate' => $startdate,
            'enddate' => $params['enddate'],
            'visible' => 0,
            'enablecompletion' => 1,
            'numsections' => $params['numsections'],
        ];
        $course = create_course($data);

        // Like course/edit.php: a course creator without rights inside the new course gets enrolled in it.
        $coursecontext = \context_course::instance($course->id);
        if (
            !empty($CFG->creatornewroleid) && !is_viewing($coursecontext, null, 'moodle/role:assign')
                && !is_enrolled($coursecontext, null, 'moodle/role:assign')
        ) {
            enrol_try_internal_enrol($course->id, $USER->id, $CFG->creatornewroleid);
        }

        return [
            'courseid' => (int) $course->id,
            'visible' => false,
            'url' => course_get_url($course)->out(false),
        ];
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'courseid' => new external_value(PARAM_INT, 'New course id'),
            'visible' => new external_value(PARAM_BOOL, 'Always false: publish it with set_visibility'),
            'url' => new external_value(PARAM_URL, 'Course URL'),
        ]);
    }
}
