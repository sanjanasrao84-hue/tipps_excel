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
 * Appearance settings: font, corners, shadows and dark mode (theme_eadtraining\local\appearance).
 *
 * Applied at run time, so none of them needs a theme cache purge.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

$c = "theme_eadtraining";
$page = new admin_settingpage("theme_eadtraining_appearance", get_string("appearancesettings", $c));

$page->add(new admin_setting_heading("{$c}/appearance_typography", get_string("appearance_typography", $c), ""));
$page->add(new admin_setting_configselect("{$c}/fontfamily",
    get_string("fontfamily", $c), get_string("fontfamily_desc", $c), "default", [
        "default" => get_string("fontfamily_default", $c),
        "roboto" => "Roboto",
        "poppins" => "Poppins",
        "system" => get_string("fontfamily_system", $c),
    ]));
$page->add(new admin_setting_configtext("{$c}/customfont",
    get_string("customfont", $c), get_string("customfont_desc", $c), "", PARAM_TEXT));

$page->add(new admin_setting_heading("{$c}/appearance_shape", get_string("appearance_shape", $c), ""));
$page->add(new admin_setting_configselect("{$c}/radius",
    get_string("radius", $c), get_string("radius_desc", $c), "default", [
        "default" => get_string("radius_default", $c),
        "sharp" => get_string("radius_sharp", $c),
        "medium" => get_string("radius_medium", $c),
        "rounded" => get_string("radius_rounded", $c),
    ]));
$page->add(new admin_setting_configselect("{$c}/shadow",
    get_string("shadow", $c), "", "default", [
        "default" => get_string("shadow_default", $c),
        "none" => get_string("shadow_none", $c),
        "strong" => get_string("shadow_strong", $c),
    ]));

$page->add(new admin_setting_heading("{$c}/appearance_dark", get_string("appearance_dark", $c), ""));
$page->add(new admin_setting_configcheckbox("{$c}/darkmodeenabled",
    get_string("darkmodeenabled", $c), get_string("darkmodeenabled_desc", $c), 1));
$page->add(new admin_setting_configselect("{$c}/defaultmode",
    get_string("defaultmode", $c), get_string("defaultmode_desc", $c), "light", [
        "light" => get_string("appearance_mode_light", $c),
        "dark" => get_string("appearance_mode_dark", $c),
        "auto" => get_string("appearance_mode_auto", $c),
    ]));

$settings->add($page);
