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
 * MCP (Model Context Protocol) endpoint. Streamable HTTP transport, JSON responses, token authentication.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_DEBUG_DISPLAY', true);
define('WS_SERVER', true);

require('../../config.php'); // phpcs:ignore moodle.Files.RequireLogin.Missing -- Token authentication is done by the server.
require_once($CFG->dirroot . '/webservice/lib.php');

if (!webservice_protocol_is_enabled('mcpserver')) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => null,
        'error' => ['code' => -32000, 'message' => 'Web services or the MCP server protocol are not enabled.'],
    ]);
    die;
}

$server = new \webservice_mcpserver\local\server();
$server->run();
die;
