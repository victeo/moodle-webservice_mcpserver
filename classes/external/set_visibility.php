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
 * Shows or hides a course, a section or a course module for students.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_visibility extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'type' => new external_value(PARAM_ALPHA, 'What to change: course, section or module'),
            'id' => new external_value(PARAM_INT, 'courseid for course, sectionid for section, cmid for module'),
            'visible' => new external_value(PARAM_BOOL, 'true shows it to students, false hides it'),
            'includecontents' => new external_value(
                PARAM_BOOL,
                'For a section: also show or hide every module in it',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Changes the visibility.
     *
     * @param string $type
     * @param int $id
     * @param bool $visible
     * @param bool $includecontents
     * @return array
     */
    public static function execute(string $type, int $id, bool $visible, bool $includecontents = false): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        $params = self::validate_parameters(
            self::execute_parameters(),
            ['type' => $type, 'id' => $id, 'visible' => $visible, 'includecontents' => $includecontents]
        );
        $visible = (bool) $params['visible'];
        $changed = 0;

        switch ($params['type']) {
            case 'course':
                [$course, $context] = helper::course_context($params['id']);
                require_capability('moodle/course:visibility', $context);
                course_change_visibility($course->id, $visible);
                $changed = 1;
                break;

            case 'section':
                $courseid = $DB->get_field('course_sections', 'course', ['id' => $params['id']], MUST_EXIST);
                [$course, $context] = helper::course_context($courseid);
                require_capability('moodle/course:sectionvisibility', $context);
                $sectioninfo = get_fast_modinfo($course)->get_section_info_by_id($params['id'], MUST_EXIST);
                self::set_section_visible($course, $sectioninfo, $visible);
                $changed = 1;
                if ($params['includecontents']) {
                    $modinfo = get_fast_modinfo($course->id);
                    foreach ($modinfo->sections[$sectioninfo->section] ?? [] as $cmid) {
                        require_capability('moodle/course:activityvisibility', \context_module::instance($cmid));
                        if (self::set_cm_visible($course, $cmid, $visible)) {
                            $changed++;
                        }
                    }
                }
                break;

            case 'module':
                $cm = get_coursemodule_from_id('', $params['id'], 0, false, MUST_EXIST);
                [$course] = helper::course_context($cm->course);
                require_capability('moodle/course:activityvisibility', \context_module::instance($cm->id));
                self::set_cm_visible($course, $cm->id, $visible);
                $changed = 1;
                break;

            default:
                throw new \invalid_parameter_exception('type must be course, section or module.');
        }

        return ['type' => $params['type'], 'id' => $params['id'], 'visible' => $visible, 'changed' => $changed];
    }

    /**
     * Shows or hides a section, with the API of the running Moodle version.
     *
     * @param \stdClass $course
     * @param \section_info $sectioninfo
     * @param bool $visible
     */
    protected static function set_section_visible(\stdClass $course, \section_info $sectioninfo, bool $visible): void {
        $actions = formatactions::section($course);
        if (method_exists($actions, 'set_visibility')) {
            $actions->set_visibility($sectioninfo, $visible); // Moodle 5.1 and later.
        } else {
            set_section_visible($course->id, $sectioninfo->section, (int) $visible);
        }
    }

    /**
     * Shows or hides a course module, with the API of the running Moodle version.
     *
     * @param \stdClass $course
     * @param int $cmid
     * @param bool $visible
     * @return bool Whether it changed.
     */
    protected static function set_cm_visible(\stdClass $course, int $cmid, bool $visible): bool {
        $actions = formatactions::cm($course);
        if (method_exists($actions, 'set_visibility')) {
            return $actions->set_visibility($cmid, (int) $visible);
        }
        return set_coursemodule_visible($cmid, (int) $visible);
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'type' => new external_value(PARAM_ALPHA, 'course, section or module'),
            'id' => new external_value(PARAM_INT, 'The id that was changed'),
            'visible' => new external_value(PARAM_BOOL, 'New visibility'),
            'changed' => new external_value(PARAM_INT, 'Number of items changed (a section with its modules counts each)'),
        ]);
    }
}
