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

namespace tiny_gumlet;

use context;
use editor_tiny\editor;
use editor_tiny\plugin;
use editor_tiny\plugin_with_buttons;
use editor_tiny\plugin_with_menuitems;
use filter_gumlet\api;

/**
 * Tiny Gumlet plugin: upload a video to Gumlet from the editor and insert its [gumlet] shortcode.
 *
 * @package    tiny_gumlet
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugininfo extends plugin implements plugin_with_buttons, plugin_with_menuitems {

    #[\Override]
    public static function is_enabled(context $context, array $options, array $fpoptions, ?editor $editor = null): bool {
        // Videos only play in courses (filter_gumlet), so not for profiles, messages, categories or the front page.
        $coursecontext = $context->get_course_context(false);
        if (!$coursecontext || $coursecontext->instanceid == SITEID) {
            return false;
        }
        return isloggedin() && !isguestuser() && api::is_selected() && api::is_configured()
            && has_capability('tiny/gumlet:upload', $context);
    }

    #[\Override]
    public static function get_available_buttons(): array {
        return ['tiny_gumlet/gumlet'];
    }

    #[\Override]
    public static function get_available_menuitems(): array {
        return ['tiny_gumlet/gumlet'];
    }
}
