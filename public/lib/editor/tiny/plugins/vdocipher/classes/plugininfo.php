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

namespace tiny_vdocipher;

use context;
use editor_tiny\editor;
use editor_tiny\plugin;
use editor_tiny\plugin_with_buttons;
use editor_tiny\plugin_with_menuitems;

/**
 * Tiny VdoCipher plugin: upload a video to VdoCipher from the editor and insert its [vdo] shortcode.
 *
 * @package    tiny_vdocipher
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugininfo extends plugin implements plugin_with_buttons, plugin_with_menuitems {

    #[\Override]
    public static function is_enabled(context $context, array $options, array $fpoptions, ?editor $editor = null): bool {
        // New videos of this site are added with Gumlet: filter_gumlet's provider setting.
        if (get_config('filter_gumlet', 'provider') === 'gumlet') {
            return false;
        }
        return isloggedin() && !isguestuser() && api::is_configured()
            && has_capability('tiny/vdocipher:upload', $context);
    }

    #[\Override]
    public static function get_available_buttons(): array {
        return ['tiny_vdocipher/vdocipher'];
    }

    #[\Override]
    public static function get_available_menuitems(): array {
        return ['tiny_vdocipher/vdocipher'];
    }
}
