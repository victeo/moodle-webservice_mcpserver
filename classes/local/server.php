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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/webservice/lib.php');

use core_external\external_api;
use core_external\external_settings;

/**
 * MCP server: answers JSON-RPC 2.0 messages over the MCP Streamable HTTP transport.
 *
 * Every function of the external service linked to the token becomes an MCP tool. Calls run as the
 * token owner, with all of Moodle's usual capability checks.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class server extends \webservice_server {
    /** MCP protocol revisions this server understands, newest first. */
    public const PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    /** Prefix of this plugin's own functions, left out of tool names. */
    public const OWN_PREFIX = 'webservice_mcpserver_';

    /** JSON-RPC error codes. */
    public const PARSE_ERROR = -32700;
    /** Invalid request. */
    public const INVALID_REQUEST = -32600;
    /** Unknown method. */
    public const METHOD_NOT_FOUND = -32601;
    /** Invalid parameters. */
    public const INVALID_PARAMS = -32602;
    /** Internal error. */
    public const INTERNAL_ERROR = -32603;
    /** Authentication or access error (server-defined range). */
    public const ACCESS_ERROR = -32001;

    /** @var string Protocol plugin name, used for the webservice/mcpserver:use capability. */
    protected $wsname = 'mcpserver';

    /** @var array|null Cache of tool name => function name for the current service. */
    protected ?array $toolmap = null;

    /**
     * Constructor.
     */
    public function __construct() {
        parent::__construct(WEBSERVICE_AUTHMETHOD_PERMANENT_TOKEN);
    }

    /**
     * Handles one HTTP request and ends the script.
     */
    public function run() {
        raise_memory_limit(MEMORY_EXTRA);
        external_api::set_timeout();
        set_exception_handler([$this, 'exception_handler']);

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($method !== 'POST') {
            // No server-to-client stream: GET and session DELETE are not offered.
            header('Allow: POST');
            $this->send_json(405, $this->error_response(null, self::INVALID_REQUEST, 'Only POST is supported.'));
        }

        if (!$this->origin_allowed($_SERVER['HTTP_ORIGIN'] ?? '')) {
            $this->send_json(403, $this->error_response(null, self::ACCESS_ERROR, 'Origin not allowed.'));
        }

        $this->token = $this->get_request_token();
        if ($this->token === '') {
            header('WWW-Authenticate: Bearer realm="moodle"');
            $this->send_json(401, $this->error_response(
                null,
                self::ACCESS_ERROR,
                'Missing token. Send "Authorization: Bearer <web service token>".'
            ));
        }

        try {
            $this->authenticate_user();
            $this->check_service_access();
        } catch (\Throwable $e) {
            header('WWW-Authenticate: Bearer realm="moodle", error="invalid_token"');
            $this->send_json(401, $this->error_response(null, self::ACCESS_ERROR, $e->getMessage()));
        }

        $this->set_web_service_call_settings();
        $this->setup_language();

        $message = json_decode(file_get_contents('php://input'), true);
        if (!is_array($message)) {
            $this->send_json(400, $this->error_response(null, self::PARSE_ERROR, 'Body is not valid JSON.'));
        }

        $response = $this->handle_message($message);
        if ($response === null) {
            // A notification or a response from the client: accepted, nothing to answer.
            http_response_code(202);
            die;
        }
        $this->send_json(200, $response);
    }

    /**
     * Answers one decoded JSON-RPC message. Public so it can be unit tested without HTTP.
     *
     * @param array $message Decoded JSON-RPC message.
     * @return array|null The response, or null when the message needs none.
     */
    public function handle_message(array $message): ?array {
        if (array_is_list($message)) {
            return $this->error_response(null, self::INVALID_REQUEST, 'Batch requests are not supported.');
        }
        $hasid = array_key_exists('id', $message);
        $id = $message['id'] ?? null;

        if (($message['jsonrpc'] ?? null) !== '2.0') {
            return $this->error_response($id, self::INVALID_REQUEST, 'jsonrpc must be "2.0".');
        }
        if (!isset($message['method'])) {
            // A response sent by the client (to a request this server never makes).
            return null;
        }
        if (!is_string($message['method'])) {
            return $this->error_response($id, self::INVALID_REQUEST, 'method must be a string.');
        }
        if (!$hasid) {
            // Notifications (notifications/initialized, notifications/cancelled...) need no answer.
            return null;
        }

        $params = $message['params'] ?? [];
        if (!is_array($params)) {
            return $this->error_response($id, self::INVALID_PARAMS, 'params must be an object.');
        }

        switch ($message['method']) {
            case 'initialize':
                return $this->result_response($id, $this->initialize($params));
            case 'ping':
                return $this->result_response($id, new \stdClass());
            case 'tools/list':
                return $this->result_response($id, ['tools' => $this->list_tools()]);
            case 'tools/call':
                if (!isset($params['name']) || !is_string($params['name'])) {
                    return $this->error_response($id, self::INVALID_PARAMS, 'Missing tool name.');
                }
                $arguments = $params['arguments'] ?? [];
                if (!is_array($arguments)) {
                    return $this->error_response($id, self::INVALID_PARAMS, 'arguments must be an object.');
                }
                $functionname = $this->get_tool_map()[$params['name']] ?? null;
                if ($functionname === null) {
                    return $this->error_response($id, self::INVALID_PARAMS, 'Unknown tool: ' . $params['name']);
                }
                return $this->result_response($id, $this->call_tool($functionname, $arguments));
            default:
                return $this->error_response($id, self::METHOD_NOT_FOUND, 'Method not found: ' . $message['method']);
        }
    }

    /**
     * Result of the initialize request.
     *
     * @param array $params
     * @return array
     */
    protected function initialize(array $params): array {
        global $SITE;

        $requested = $params['protocolVersion'] ?? '';
        $version = in_array($requested, self::PROTOCOL_VERSIONS, true) ? $requested : self::PROTOCOL_VERSIONS[0];

        $instructions = trim((string) get_config('webservice_mcpserver', 'instructions'));
        if ($instructions === '') {
            $instructions = get_string('defaultinstructions', 'webservice_mcpserver');
        }

        return [
            'protocolVersion' => $version,
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => [
                'name' => 'moodle-mcpserver',
                'title' => format_string($SITE->fullname),
                'version' => (string) (\core_plugin_manager::instance()->get_plugin_info('webservice_mcpserver')->release ?? ''),
            ],
            'instructions' => $instructions,
        ];
    }

    /**
     * The tools this token may use: every function in its external service.
     *
     * @return array
     */
    public function list_tools(): array {
        $tools = [];
        foreach ($this->get_tool_map() as $toolname => $functionname) {
            try {
                $info = external_api::external_function_info($functionname);
            } catch (\Throwable $e) {
                continue; // Function removed or broken: leave it out rather than fail the whole list.
            }
            $readonly = ($info->type ?? 'write') === 'read';
            $tools[] = [
                'name' => $toolname,
                'description' => $info->description ?? '',
                'inputSchema' => schema::from_parameters($info->parameters_desc),
                'annotations' => [
                    'readOnlyHint' => $readonly,
                    'destructiveHint' => !$readonly && preg_match('/(delete|remove|unenrol)/', $functionname) === 1,
                    'openWorldHint' => false,
                ],
            ];
        }
        return $tools;
    }

    /**
     * Runs an external function and wraps its outcome as an MCP tool result.
     *
     * @param string $functionname
     * @param array $arguments
     * @return array
     */
    protected function call_tool(string $functionname, array $arguments): array {
        $info = external_api::external_function_info($functionname);
        \core\event\webservice_function_called::create(['other' => ['function' => $functionname]])->trigger();

        // Same steps as webservice_base_server::execute(), but the model gets the precise reason when
        // parameters are wrong: call_external_function() would hide it outside developer debugging.
        try {
            $params = array_values(external_api::validate_parameters($info->parameters_desc, $arguments));
            $data = false;
            foreach (get_plugins_with_function('override_webservice_execution') as $plugins) {
                foreach ($plugins as $callback) {
                    $data = $callback($info, $params);
                    if ($data !== false) {
                        break 2;
                    }
                }
            }
            if ($data === false) {
                $data = call_user_func_array([$info->classname, $info->methodname], $params);
            }
            if ($info->returns_desc !== null) {
                $data = external_api::clean_returnvalue($info->returns_desc, $data);
            }
        } catch (\invalid_parameter_exception $e) {
            abort_all_db_transactions();
            return $this->tool_error(get_string('invalidparameters', 'webservice_mcpserver', $e->debuginfo));
        } catch (\Throwable $e) {
            abort_all_db_transactions();
            $text = $e->getMessage();
            if ($e instanceof \moodle_exception) {
                // Debug details (SQL, stack hints) are for developers, not for the model.
                if ($e->debuginfo !== null && $e->debuginfo !== '') {
                    $text = str_replace(' (' . $e->debuginfo . ')', '', $text);
                }
                $text .= ' (' . $e->errorcode . ')';
            }
            return $this->tool_error($text);
        }

        $result = [
            'content' => [[
                'type' => 'text',
                'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]],
            'isError' => false,
        ];
        if (is_array($data) && !empty($data) && !array_is_list($data)) {
            $result['structuredContent'] = $data;
        }
        return $result;
    }

    /**
     * Tool name => external function name, for the service of the current token.
     *
     * @return array
     */
    protected function get_tool_map(): array {
        if ($this->toolmap === null) {
            $this->toolmap = [];
            $functions = (new \webservice())->get_external_functions([$this->restricted_serviceid]);
            foreach ($functions as $function) {
                $this->toolmap[self::tool_name($function->name)] = $function->name;
            }
        }
        return $this->toolmap;
    }

    /**
     * Tool name for a function: this plugin's own functions lose their prefix.
     *
     * @param string $functionname
     * @return string
     */
    public static function tool_name(string $functionname): string {
        if (str_starts_with($functionname, self::OWN_PREFIX)) {
            return substr($functionname, strlen(self::OWN_PREFIX));
        }
        return $functionname;
    }

    /**
     * Restricts the server to one service. Used by unit tests, which skip HTTP authentication.
     *
     * @param int $serviceid
     */
    public function set_service(int $serviceid): void {
        $this->restricted_serviceid = $serviceid;
        $this->restricted_context = \context_system::instance();
        $this->toolmap = null;
    }

    /**
     * Checks the token's service: enabled, required capability, allowed users.
     *
     * @throws \webservice_access_exception
     */
    protected function check_service_access(): void {
        global $DB, $USER;

        $service = $DB->get_record('external_services', ['id' => $this->restricted_serviceid, 'enabled' => 1]);
        if (!$service) {
            throw new \webservice_access_exception('The web service of this token is not enabled.');
        }
        if ($service->requiredcapability && !has_capability($service->requiredcapability, $this->restricted_context)) {
            throw new \webservice_access_exception('The capability ' . $service->requiredcapability . ' is required.');
        }
        if ($service->restrictedusers) {
            $allowed = $DB->get_record(
                'external_services_users',
                ['externalserviceid' => $service->id, 'userid' => $USER->id]
            );
            if (!$allowed) {
                throw new \webservice_access_exception('This user is not allowed to use the service ' . $service->name . '.');
            }
            if (!empty($allowed->validuntil) && $allowed->validuntil < time()) {
                throw new \webservice_access_exception('Access to the service ' . $service->name . ' has expired.');
            }
            if (!empty($allowed->iprestriction) && !address_in_subnet(getremoteaddr(), $allowed->iprestriction)) {
                throw new \webservice_access_exception('IP ' . getremoteaddr() . ' is not allowed for this user.');
            }
        }
    }

    /**
     * Token from "Authorization: Bearer", or from the wstoken URL parameter when the admin allows it.
     *
     * @return string
     */
    protected function get_request_token(): string {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($header === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strtolower($name) === 'authorization') {
                    $header = $value;
                }
            }
        }
        if (preg_match('/^Bearer\s+(\S+)$/i', trim($header), $matches)) {
            return clean_param($matches[1], PARAM_ALPHANUM);
        }
        if (get_config('webservice_mcpserver', 'allowurltoken')) {
            return optional_param('wstoken', '', PARAM_ALPHANUM);
        }
        return '';
    }

    /**
     * Browsers send Origin; MCP requires checking it to block DNS rebinding. Server-side clients send none.
     *
     * @param string $origin
     * @return bool
     */
    public static function origin_allowed(string $origin): bool {
        global $CFG;

        if ($origin === '') {
            return true;
        }
        $allowed = [self::origin_of($CFG->wwwroot)];
        $extra = (string) get_config('webservice_mcpserver', 'allowedorigins');
        foreach (preg_split('/[\s,]+/', $extra, -1, PREG_SPLIT_NO_EMPTY) as $line) {
            $allowed[] = self::origin_of($line);
        }
        return in_array(self::origin_of($origin), $allowed, true);
    }

    /**
     * scheme://host[:port] of a URL, lower case.
     *
     * @param string $url
     * @return string
     */
    protected static function origin_of(string $url): string {
        $parts = parse_url(trim($url));
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }
        $origin = strtolower($parts['scheme'] . '://' . $parts['host']);
        if (!empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }
        return $origin;
    }

    /**
     * Language and time zone set the way the other protocols do.
     */
    protected function setup_language(): void {
        global $CFG, $SESSION, $USER;

        $settings = external_settings::get_instance();
        if ($settings->get_lang()) {
            $SESSION->lang = $settings->get_lang();
        }
        if (empty($CFG->lang)) {
            $CFG->lang = $SESSION->lang ?? 'en';
        }
        $timezone = $settings->get_timezone();
        if (!empty($timezone) && (!isset($CFG->forcetimezone) || $CFG->forcetimezone == 99)) {
            $USER->timezone = $timezone;
        }
    }

    /**
     * Last resort for uncaught exceptions: a JSON-RPC error instead of an HTML page.
     *
     * @param \Throwable $ex
     */
    public function exception_handler($ex) {
        abort_all_db_transactions();
        $this->send_json(500, $this->error_response(null, self::INTERNAL_ERROR, $ex->getMessage()));
    }

    /**
     * Tool result that reports a failure to the model (not a protocol error).
     *
     * @param string $text
     * @return array
     */
    protected function tool_error(string $text): array {
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => true];
    }

    /**
     * JSON-RPC success.
     *
     * @param mixed $id
     * @param mixed $result
     * @return array
     */
    protected function result_response($id, $result): array {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /**
     * JSON-RPC error.
     *
     * @param mixed $id
     * @param int $code
     * @param string $message
     * @return array
     */
    protected function error_response($id, int $code, string $message): array {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    /**
     * Sends a JSON body and ends the script.
     *
     * @param int $status HTTP status.
     * @param array $body
     */
    protected function send_json(int $status, array $body): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        die;
    }
}
