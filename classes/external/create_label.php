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
 * Creates a Text and media area (mod_label) on the course page, hidden from students.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_label extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'section' => new external_value(PARAM_INT, 'Section number (see get_course_structure)'),
            'text' => new external_value(PARAM_RAW, 'Text shown directly on the course page (HTML)'),
        ]);
    }

    /**
     * Creates the text and media area.
     *
     * @param int $courseid
     * @param int $section
     * @param string $text
     * @return array
     */
    public static function execute(int $courseid, int $section, string $text): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'section' => $section, 'text' => $text]
        );
        [$course] = helper::course_context($params['courseid']);

        // A label's text is its intro. It has no view page, so no completion on view.
        $moduleinfo = helper::create_hidden_module($course, $params['section'], 'label', [], $params['text'], false);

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
