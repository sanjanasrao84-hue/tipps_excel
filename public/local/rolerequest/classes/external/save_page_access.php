<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_rolerequest\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_rolerequest\page_access;

/**
 * Web service: saves the pages a role sees, before or after joining a course.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_page_access extends external_api {

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'role' => new external_value(PARAM_ALPHANUMEXT, 'Role short name'),
            'state' => new external_value(PARAM_ALPHA, 'before or after joining a course'),
            'pages' => new external_multiple_structure(new external_value(PARAM_ALPHANUM, 'Page key'), 'The pages it sees'),
        ]);
    }

    /**
     * Saves.
     *
     * @param string $role
     * @param string $state
     * @param string[] $pages
     * @return array
     */
    public static function execute(string $role, string $state, array $pages): array {
        $params = self::validate_parameters(self::execute_parameters(), ['role' => $role, 'state' => $state, 'pages' => $pages]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability(page_access::CAPABILITY, $context);
        return ['saved' => page_access::save($params['role'], $params['state'], $params['pages'])];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'False when the role would have no page to land on'),
        ]);
    }
}
