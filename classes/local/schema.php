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

use core_external\external_description;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Converts Moodle external function descriptions into JSON Schema, as MCP tools expect.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schema {
    /**
     * JSON Schema for the parameters of an external function (always an object).
     *
     * @param external_single_structure $parameters The function's parameters description.
     * @return array JSON Schema, ready for json_encode().
     */
    public static function from_parameters(external_single_structure $parameters): array {
        $schema = self::from_description($parameters);
        // An object with no properties must still encode as {} and not [].
        if (empty($schema['properties'])) {
            $schema['properties'] = new \stdClass();
        }
        return $schema;
    }

    /**
     * JSON Schema for any external description.
     *
     * @param external_description $description
     * @return array
     */
    public static function from_description(external_description $description): array {
        if ($description instanceof external_value) {
            $schema = ['type' => self::json_type($description->type)];
        } else if ($description instanceof external_single_structure) {
            $schema = ['type' => 'object', 'properties' => []];
            $required = [];
            foreach ($description->keys as $name => $child) {
                $schema['properties'][$name] = self::from_description($child);
                if ($child->required == VALUE_REQUIRED) {
                    $required[] = $name;
                }
            }
            if ($required) {
                $schema['required'] = $required;
            }
        } else if ($description instanceof external_multiple_structure) {
            $schema = ['type' => 'array', 'items' => self::from_description($description->content)];
        } else {
            $schema = [];
        }

        if (!empty($description->desc)) {
            $schema['description'] = $description->desc;
        }
        if ($description->required == VALUE_DEFAULT && $description->default !== null) {
            $schema['default'] = $description->default;
        }
        return $schema;
    }

    /**
     * JSON type for a PARAM_* type.
     *
     * @param string $paramtype
     * @return string
     */
    public static function json_type(string $paramtype): string {
        switch ($paramtype) {
            case PARAM_INT:
                return 'integer';
            case PARAM_FLOAT:
            case PARAM_LOCALISEDFLOAT:
                return 'number';
            case PARAM_BOOL:
                return 'boolean';
            default:
                return 'string';
        }
    }
}
