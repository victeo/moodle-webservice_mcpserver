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

namespace webservice_mcpserver\local;

use core_external\external_api;

/**
 * Shared logic for the plugin's external functions.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helper {
    /**
     * Loads a course, validates its context for the current user and returns both.
     *
     * @param int $courseid
     * @return array [stdClass $course, \context_course $context]
     */
    public static function course_context(int $courseid): array {
        global $DB;

        if ($courseid == SITEID) {
            throw new \invalid_parameter_exception('The site front page is not a course.');
        }
        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        $context = \context_course::instance($course->id);
        external_api::validate_context($context);
        return [$course, $context];
    }

    /**
     * Creates a course module, hidden from students, in an existing section.
     *
     * @param \stdClass $course
     * @param int $sectionnum Section number (0 is the general section at the top).
     * @param string $modname Module name, such as page or assign.
     * @param array $fields Module-specific fields.
     * @param string $intro Description shown with the module (HTML).
     * @param bool $completion Track completion automatically, when the course tracks completion.
     * @param array $completionfields Completion rule fields to use when $completion is on.
     * @return \stdClass The created module info, with coursemodule (cmid) and instance.
     */
    public static function create_hidden_module(
        \stdClass $course,
        int $sectionnum,
        string $modname,
        array $fields,
        string $intro = '',
        bool $completion = true,
        array $completionfields = ['completionview' => 1]
    ): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/completionlib.php');

        $modinfo = get_fast_modinfo($course);
        if (!$modinfo->get_section_info($sectionnum)) {
            throw new \invalid_parameter_exception("Section $sectionnum does not exist in this course. "
                . 'Use get_course_structure to see the sections, or create_section to add one.');
        }

        $moduleinfo = (object) array_merge([
            'modulename' => $modname,
            'course' => $course->id,
            'section' => $sectionnum,
            'visible' => 0,
            'visibleoncoursepage' => 1,
            'cmidnumber' => '',
            'groupmode' => 0,
            'groupingid' => 0,
            'availability' => null,
            'completion' => COMPLETION_TRACKING_NONE,
            'completionexpected' => 0,
            'introeditor' => [
                'text' => $intro,
                'format' => FORMAT_HTML,
                'itemid' => file_get_unused_draft_itemid(),
            ],
        ], $fields);

        $info = new \completion_info($course);
        if ($completion && $info->is_enabled()) {
            $moduleinfo->completion = COMPLETION_TRACKING_AUTOMATIC;
            foreach ($completionfields as $name => $value) {
                $moduleinfo->$name = $value;
            }
        }

        return create_module($moduleinfo);
    }

    /**
     * Description of a created module, as returned by the create_* functions.
     *
     * @param \stdClass $moduleinfo Result of create_module().
     * @return array
     */
    public static function module_result(\stdClass $moduleinfo): array {
        $url = new \moodle_url('/mod/' . $moduleinfo->modulename . '/view.php', ['id' => $moduleinfo->coursemodule]);
        return [
            'cmid' => (int) $moduleinfo->coursemodule,
            'instanceid' => (int) $moduleinfo->instance,
            'visible' => false,
            'url' => $url->out(false),
        ];
    }

    /**
     * Active students of a course: enrolled users who appear in completion reports.
     *
     * @param \context_course $context
     * @return \stdClass[] Users keyed by id, with name fields.
     */
    public static function get_students(\context_course $context): array {
        $fields = 'u.id, ' . implode(', ', array_map(fn($f) => 'u.' . $f, \core_user\fields::get_name_fields()));
        return get_enrolled_users(
            $context,
            'moodle/course:isincompletionreports',
            0,
            $fields,
            'u.lastname, u.firstname',
            0,
            0,
            true
        );
    }

    /**
     * Requires the capability to read this plugin's reports, and to see names when asked for them.
     *
     * @param \context_course $context
     * @param bool $includenames
     */
    public static function require_report_access(\context_course $context, bool $includenames): void {
        require_capability('webservice/mcpserver:viewreports', $context);
        if ($includenames) {
            require_capability('moodle/course:viewparticipants', $context);
        }
    }

    /**
     * Completion counts per activity and per student, for activities that track completion.
     *
     * @param \stdClass $course
     * @param array $studentids
     * @return array [array $cms (cm_info keyed by id), array $bycm (cmid => count), array $byuser (userid => count)]
     */
    public static function completion_counts(\stdClass $course, array $studentids): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $info = new \completion_info($course);
        $cms = [];
        foreach ($info->get_activities() as $cm) {
            if ($cm->deletioninprogress) {
                continue;
            }
            $cms[$cm->id] = $cm;
        }
        $bycm = array_fill_keys(array_keys($cms), 0);
        $byuser = array_fill_keys($studentids, 0);
        if (!$cms || !$studentids) {
            return [$cms, $bycm, $byuser];
        }

        [$cmsql, $cmparams] = $DB->get_in_or_equal(array_keys($cms), SQL_PARAMS_NAMED, 'cm');
        [$usql, $uparams] = $DB->get_in_or_equal($studentids, SQL_PARAMS_NAMED, 'u');
        $sql = "SELECT id, coursemoduleid, userid
                  FROM {course_modules_completion}
                 WHERE coursemoduleid $cmsql AND userid $usql AND completionstate IN (:complete, :pass)";
        $params = $cmparams + $uparams + ['complete' => COMPLETION_COMPLETE, 'pass' => COMPLETION_COMPLETE_PASS];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $row) {
            $bycm[$row->coursemoduleid]++;
            $byuser[$row->userid]++;
        }
        $rs->close();
        return [$cms, $bycm, $byuser];
    }

    /**
     * Percentage with one decimal place, 0 when the total is 0.
     *
     * @param int $part
     * @param int $total
     * @return float
     */
    public static function percent(int $part, int $total): float {
        return $total > 0 ? round(100 * $part / $total, 1) : 0.0;
    }
}
