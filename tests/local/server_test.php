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

/**
 * Tests for the MCP message handling.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(server::class)]
final class server_test extends \advanced_testcase {
    /**
     * Server bound to the plugin's predefined service, as the admin.
     *
     * @return server
     */
    protected function get_server(): server {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $serviceid = $DB->get_field('external_services', 'id', ['shortname' => 'webservice_mcpserver'], MUST_EXIST);
        $server = new server();
        $server->set_service((int) $serviceid);
        return $server;
    }

    /**
     * initialize negotiates the protocol version and announces tools.
     */
    public function test_initialize(): void {
        $server = $this->get_server();

        $response = $server->handle_message(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-03-26', 'capabilities' => new \stdClass()]]);
        $this->assertSame(1, $response['id']);
        $this->assertSame('2025-03-26', $response['result']['protocolVersion']);
        $this->assertArrayHasKey('tools', $response['result']['capabilities']);
        $this->assertNotEmpty($response['result']['instructions']);

        $response = $server->handle_message(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'initialize',
            'params' => ['protocolVersion' => '1999-01-01']]);
        $this->assertSame(server::PROTOCOL_VERSIONS[0], $response['result']['protocolVersion']);
    }

    /**
     * Notifications get no answer; malformed and unknown messages get JSON-RPC errors.
     */
    public function test_protocol_errors_and_notifications(): void {
        $server = $this->get_server();

        $this->assertNull($server->handle_message(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']));
        $this->assertNull($server->handle_message(['jsonrpc' => '2.0', 'id' => 5, 'result' => []]));
        $this->assertSame([], (array) $server->handle_message(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'ping'])['result']);

        $this->assertSame(
            server::INVALID_REQUEST,
            $server->handle_message([['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']])['error']['code']
        );
        $this->assertSame(
            server::INVALID_REQUEST,
            $server->handle_message(['jsonrpc' => '1.0', 'id' => 1, 'method' => 'ping'])['error']['code']
        );
        $this->assertSame(
            server::METHOD_NOT_FOUND,
            $server->handle_message(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'resources/list'])['error']['code']
        );
        $this->assertSame(server::INVALID_PARAMS, $server->handle_message(['jsonrpc' => '2.0', 'id' => 1,
            'method' => 'tools/call', 'params' => ['name' => 'no_such_tool']])['error']['code']);
    }

    /**
     * tools/list exposes every function of the service, own functions without their prefix.
     */
    public function test_tools_list(): void {
        $server = $this->get_server();

        $tools = $server->handle_message(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])['result']['tools'];
        $byname = array_column($tools, null, 'name');

        $this->assertArrayHasKey('create_page', $byname);
        $this->assertArrayHasKey('report_course_summary', $byname);
        $this->assertArrayHasKey('core_course_get_categories', $byname);
        $this->assertArrayNotHasKey('webservice_mcpserver_create_page', $byname);
        $this->assertTrue($byname['report_course_summary']['annotations']['readOnlyHint']);
        $this->assertFalse($byname['create_page']['annotations']['readOnlyHint']);
        $this->assertContains('courseid', $byname['create_page']['inputSchema']['required']);
    }

    /**
     * tools/call returns the function result, and reports failures as tool errors with the reason.
     */
    public function test_tools_call(): void {
        $server = $this->get_server();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);

        $response = $server->handle_message(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'get_course_structure', 'arguments' => ['courseid' => $course->id]]]);
        $result = $response['result'];
        $this->assertFalse($result['isError']);
        $this->assertEquals($course->id, $result['structuredContent']['course']['id']);
        $this->assertSame($result['structuredContent'], json_decode($result['content'][0]['text'], true));

        // Missing parameter: the model is told which one.
        $result = $server->handle_message(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
            'params' => ['name' => 'create_page', 'arguments' => ['courseid' => $course->id]]])['result'];
        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('section', $result['content'][0]['text']);

        // Exception inside the function: reported, without debug details.
        $result = $server->handle_message(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call',
            'params' => ['name' => 'get_course_structure', 'arguments' => ['courseid' => 999999]]])['result'];
        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('invalidrecord', $result['content'][0]['text']);
        $this->assertStringNotContainsString('SELECT', $result['content'][0]['text']);
    }

    /**
     * Only this site's origin and the configured ones are accepted; no Origin is fine.
     */
    public function test_origin_allowed(): void {
        global $CFG;
        $this->resetAfterTest();

        $this->assertTrue(server::origin_allowed(''));
        $this->assertTrue(server::origin_allowed(rtrim($CFG->wwwroot, '/')));
        $this->assertFalse(server::origin_allowed('https://evil.example'));

        set_config('allowedorigins', "https://inspector.example.org\nhttp://localhost:6274", 'webservice_mcpserver');
        $this->assertTrue(server::origin_allowed('https://inspector.example.org'));
        $this->assertTrue(server::origin_allowed('http://localhost:6274'));
        $this->assertFalse(server::origin_allowed('http://localhost:6275'));
    }
}
