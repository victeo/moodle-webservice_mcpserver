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
 * Creates a Page resource (mod_page), hidden from students.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_page extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'section' => new external_value(PARAM_INT, 'Section number (see get_course_structure)'),
            'name' => new external_value(PARAM_TEXT, 'Page title'),
            'content' => new external_value(PARAM_RAW, 'Page content (HTML). Images and videos by external URL.'),
            'intro' => new external_value(PARAM_RAW, 'Short description (HTML)', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Creates the page.
     *
     * @param int $courseid
     * @param int $section
     * @param string $name
     * @param string $content
     * @param string $intro
     * @return array
     */
    public static function execute(int $courseid, int $section, string $name, string $content, string $intro = ''): array {
        global $CFG;
        require_once($CFG->libdir . '/resourcelib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'section' => $section, 'name' => $name, 'content' => $content, 'intro' => $intro,
        ]);
        [$course] = helper::course_context($params['courseid']);

        $moduleinfo = helper::create_hidden_module($course, $params['section'], 'page', [
            'name' => $params['name'],
            'content' => $params['content'],
            'contentformat' => FORMAT_HTML,
            'display' => RESOURCELIB_DISPLAY_OPEN,
            'printintro' => 0,
            'printlastmodified' => 1,
        ], $params['intro']);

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
