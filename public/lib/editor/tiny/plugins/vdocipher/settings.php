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

/**
 * Settings.
 *
 * @package    tiny_vdocipher
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('editortiny', new admin_category('tiny_vdocipher', new lang_string('pluginname', 'tiny_vdocipher')));
$settings = new admin_settingpage('tiny_vdocipher_settings', new lang_string('pluginname', 'tiny_vdocipher'));

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading('tiny_vdocipher/intro', '',
        new lang_string('settings_intro', 'tiny_vdocipher')));
    $settings->add(new admin_setting_configtext('tiny_vdocipher/folderid',
        new lang_string('folderid', 'tiny_vdocipher'),
        new lang_string('folderid_desc', 'tiny_vdocipher'), '', PARAM_ALPHANUMEXT));
    $settings->add(new admin_setting_configtext('tiny_vdocipher/tag',
        new lang_string('tag', 'tiny_vdocipher'),
        new lang_string('tag_desc', 'tiny_vdocipher'), '', PARAM_TEXT));
    $settings->add(new admin_setting_configselect('tiny_vdocipher/searchscope',
        new lang_string('searchscope', 'tiny_vdocipher'),
        new lang_string('searchscope_desc', 'tiny_vdocipher'), 'site', [
            'site' => new lang_string('searchscope_site', 'tiny_vdocipher'),
            'all' => new lang_string('searchscope_all', 'tiny_vdocipher'),
        ]));
}
