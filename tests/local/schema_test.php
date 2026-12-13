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

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Tests for the external description to JSON Schema conversion.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(schema::class)]
final class schema_test extends \basic_testcase {
    /**
     * Types, required keys, defaults, nesting and descriptions.
     */
    public function test_from_parameters(): void {
        $params = new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'ratio' => new external_value(PARAM_FLOAT, 'Ratio', VALUE_DEFAULT, 0.5),
            'flag' => new external_value(PARAM_BOOL, 'Flag', VALUE_DEFAULT, true),
            'options' => new external_single_structure([
                'name' => new external_value(PARAM_TEXT, 'Name', VALUE_OPTIONAL),
            ], 'Options', VALUE_DEFAULT, []),
            'items' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Item id'),
            ]), 'Items', VALUE_DEFAULT, []),
        ]);

        $schema = schema::from_parameters($params);

        $this->assertSame('object', $schema['type']);
        $this->assertSame(['courseid'], $schema['required']);
        $this->assertSame(['type' => 'integer', 'description' => 'Course id'], $schema['properties']['courseid']);
        $this->assertSame('number', $schema['properties']['ratio']['type']);
        $this->assertSame(0.5, $schema['properties']['ratio']['default']);
        $this->assertSame('boolean', $schema['properties']['flag']['type']);
        $this->assertTrue($schema['properties']['flag']['default']);
        $name = $schema['properties']['options']['properties']['name'];
        $this->assertSame('string', $name['type']);
        $this->assertArrayNotHasKey('default', $name);
        $this->assertArrayNotHasKey('required', $schema['properties']['options']);
        $this->assertSame('array', $schema['properties']['items']['type']);
        $this->assertSame('integer', $schema['properties']['items']['items']['properties']['id']['type']);
        $this->assertSame(['id'], $schema['properties']['items']['items']['required']);
    }

    /**
     * A function without parameters still produces an object schema that encodes as {}.
     */
    public function test_empty_parameters_encode_as_object(): void {
        $schema = schema::from_parameters(new external_function_parameters([]));
        $this->assertSame('{"type":"object","properties":{}}', json_encode($schema));
    }
}
