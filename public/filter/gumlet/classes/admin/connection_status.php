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

namespace filter_gumlet\admin;

use filter_gumlet\api;

/**
 * Shows the provider in use and, for Gumlet, whether the connection works. Gumlet is only asked when the page is shown.
 *
 * @package    filter_gumlet
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection_status extends \core_admin\setting {

    /**
     * Constructor.
     */
    public function __construct() {
        $this->nosave = true;
        parent::__construct('filter_gumlet/status', get_string('status', 'filter_gumlet'), '', '');
    }

    #[\Override]
    public function get_setting() {
        return true;
    }

    #[\Override]
    public function get_defaultsetting() {
        return true;
    }

    #[\Override]
    public function write_setting($data) {
        return '';
    }

    #[\Override]
    public function output_html($data, $query = '') {
        global $OUTPUT;
        [$message, $type] = $this->status();
        return $OUTPUT->notification($message, $type, false);
    }

    /**
     * Find out the status.
     *
     * @return array [message, notification type]
     */
    private function status(): array {
        if (!api::is_selected()) {
            return [get_string('status_vdocipher', 'filter_gumlet'), 'info'];
        }
        $missing = api::missing_credentials();
        if ($missing) {
            $names = array_map(fn($name) => get_string($name, 'filter_gumlet'), $missing);
            return [get_string('status_missing', 'filter_gumlet', implode(', ', $names)), 'warning'];
        }
        try {
            $workspace = api::get_workspace();
        } catch (\moodle_exception $e) {
            return [get_string('status_error', 'filter_gumlet',
                $e->getMessage() . ($e->debuginfo ? ' (' . s($e->debuginfo) . ')' : '')), 'error'];
        }
        if (!$workspace) {
            return [get_string('status_noworkspace', 'filter_gumlet'), 'error'];
        }
        if (!$workspace['signedurl']) {
            return [get_string('status_unsigned', 'filter_gumlet', s($workspace['name'])), 'warning'];
        }
        return [get_string('status_ok', 'filter_gumlet', s($workspace['name'])), 'success'];
    }
}
