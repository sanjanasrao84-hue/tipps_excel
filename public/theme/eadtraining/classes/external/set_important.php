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
namespace theme_eadtraining\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use theme_eadtraining\local\important;

/**
 * Marks an update on Home as important for the current user, or takes the mark away (local\important).
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_important extends external_api {

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'key' => new external_value(PARAM_ALPHANUMEXT, 'The update (data-key of its card)'),
            'important' => new external_value(PARAM_BOOL, 'Mark it, or take the mark away'),
        ]);
    }

    /**
     * Saves the mark.
     *
     * @param string $key
     * @param bool $important
     * @return array
     */
    public static function execute(string $key, bool $important): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('key', 'important'));
        self::validate_context(\context_system::instance());
        if (!important::available()) {
            throw new \moodle_exception('noguest');
        }
        important::set($params['key'], $params['important']);
        return ['important' => $params['important']];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['important' => new external_value(PARAM_BOOL, 'Whether it is marked now')]);
    }
}
