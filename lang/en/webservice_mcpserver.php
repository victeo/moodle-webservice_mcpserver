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

/**
 * English strings.
 *
 * @package    webservice_mcpserver
 * @category   string
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowedorigins'] = 'Allowed origins';
$string['allowedorigins_desc'] = 'Browser-based MCP clients send an Origin header. Requests from origins other than this site are refused, to protect against DNS rebinding. List extra origins here, one per line (for example https://inspector.example.org). Server-side clients send no Origin and are not affected.';
$string['allowurltoken'] = 'Accept the token in the URL';
$string['allowurltoken_desc'] = 'Also accept the token as the wstoken parameter of the server URL, for MCP clients that cannot send an Authorization header. Tokens in URLs can end up in server logs and browser history: enable only if needed.';
$string['defaultinstructions'] = 'Moodle MCP server. Course content you create starts hidden from students: build it, then publish with set_visibility once a person has reviewed it. Call get_course_structure before adding content to learn the section numbers. Reports return counts; ask for names only when needed.';
$string['endpoint'] = 'Server URL';
$string['endpoint_desc'] = 'Point MCP clients at {$a} and send a web service token as "Authorization: Bearer <token>". Enable the "MCP server" service in Site administration > Server > Web services > External services, add the allowed users, and create a token for each of them.';
$string['instructions'] = 'Instructions for the AI';
$string['instructions_desc'] = 'Text sent to MCP clients when they connect, telling the model how to work with this site. Leave empty for the default.';
$string['invalidparameters'] = 'Invalid parameters: {$a}';
$string['mcpserver:use'] = 'Use the MCP server protocol';
$string['mcpserver:viewreports'] = 'View course reports through the MCP server';
$string['pluginname'] = 'MCP server';
$string['privacy:metadata'] = 'The MCP server plugin does not store any personal data. Its reports send course data to the MCP client of the user who asks for them.';
