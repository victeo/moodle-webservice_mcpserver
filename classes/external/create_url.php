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
 * Creates a URL resource (mod_url), hidden from students.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_url extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'section' => new external_value(PARAM_INT, 'Section number (see get_course_structure)'),
            'name' => new external_value(PARAM_TEXT, 'Link title'),
            'url' => new external_value(PARAM_URL, 'External address, starting with http:// or https://'),
            'intro' => new external_value(PARAM_RAW, 'Short description (HTML)', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Creates the link.
     *
     * @param int $courseid
     * @param int $section
     * @param string $name
     * @param string $url
     * @param string $intro
     * @return array
     */
    public static function execute(int $courseid, int $section, string $name, string $url, string $intro = ''): array {
        global $CFG;
        require_once($CFG->libdir . '/resourcelib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'section' => $section, 'name' => $name, 'url' => $url, 'intro' => $intro,
        ]);
        if (!preg_match('#^https?://#i', $params['url'])) {
            throw new \invalid_parameter_exception('url must start with http:// or https://.');
        }
        [$course] = helper::course_context($params['courseid']);

        $moduleinfo = helper::create_hidden_module($course, $params['section'], 'url', [
            'name' => $params['name'],
            'externalurl' => $params['url'],
            'display' => RESOURCELIB_DISPLAY_AUTO,
            'printintro' => 1,
        ], $params['intro']);

        return helper::module_result($moduleinfo);
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::module_returns();
    }

    /**
     * Return description shared by every create_* function that makes a course module.
     *
     * @return external_single_structure
     */
    public static function module_returns(): external_single_structure {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'instanceid' => new external_value(PARAM_INT, 'Instance id in the module table'),
            'visible' => new external_value(PARAM_BOOL, 'Always false: publish it with set_visibility'),
            'url' => new external_value(PARAM_URL, 'Module URL'),
        ]);
    }
}
