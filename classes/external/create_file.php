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
 * Creates a File resource (mod_resource) from base64 content, hidden from students.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_file extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'section' => new external_value(PARAM_INT, 'Section number (see get_course_structure)'),
            'name' => new external_value(PARAM_TEXT, 'Resource title shown on the course page'),
            'filename' => new external_value(PARAM_FILE, 'File name with extension, such as handout.pdf'),
            'filecontent' => new external_value(PARAM_RAW, 'File content encoded in base64'),
            'intro' => new external_value(PARAM_RAW, 'Short description (HTML)', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Creates the file resource.
     *
     * @param int $courseid
     * @param int $section
     * @param string $name
     * @param string $filename
     * @param string $filecontent
     * @param string $intro
     * @return array
     */
    public static function execute(
        int $courseid,
        int $section,
        string $name,
        string $filename,
        string $filecontent,
        string $intro = ''
    ): array {
        global $CFG, $USER;
        require_once($CFG->libdir . '/resourcelib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'section' => $section, 'name' => $name, 'filename' => $filename,
            'filecontent' => $filecontent, 'intro' => $intro,
        ]);
        [$course, $context] = helper::course_context($params['courseid']);

        if ($params['filename'] === '') {
            throw new \invalid_parameter_exception('filename is empty or has invalid characters.');
        }
        $bytes = base64_decode($params['filecontent'], true);
        if ($bytes === false || $bytes === '') {
            throw new \invalid_parameter_exception('filecontent is not valid base64.');
        }
        $maxbytes = get_user_max_upload_file_size($context, $CFG->maxbytes, $course->maxbytes);
        if ($maxbytes > 0 && strlen($bytes) > $maxbytes) {
            throw new \invalid_parameter_exception('File is larger than the course limit of ' . display_size($maxbytes) . '.');
        }

        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => $params['filename'],
        ], $bytes);

        $moduleinfo = helper::create_hidden_module($course, $params['section'], 'resource', [
            'name' => $params['name'],
            'files' => $draftitemid,
            'display' => RESOURCELIB_DISPLAY_AUTO,
            'printintro' => 1,
            'showsize' => 1,
            'showtype' => 1,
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
