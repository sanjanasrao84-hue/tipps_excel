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
use core_external\external_single_structure;
use core_external\external_value;
use local_rolerequest\article_writers;
use local_rolerequest\page_access;

/**
 * Web service: lets a role write articles on Home, or not.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_article_writer extends external_api {

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'role' => new external_value(PARAM_ALPHANUMEXT, 'Role short name'),
            'allow' => new external_value(PARAM_BOOL, 'Whether it may write articles'),
        ]);
    }

    /**
     * Saves.
     *
     * @param string $role
     * @param bool $allow
     * @return array
     */
    public static function execute(string $role, bool $allow): array {
        $params = self::validate_parameters(self::execute_parameters(), ['role' => $role, 'allow' => $allow]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability(page_access::CAPABILITY, $context);
        article_writers::save($params['role'], $params['allow']);
        return ['saved' => true];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['saved' => new external_value(PARAM_BOOL, 'Saved')]);
    }
}
