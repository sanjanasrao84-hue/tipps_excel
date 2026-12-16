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
 * Settings file
 *
 * @package   theme_eadtraining
 * @copyright 2025 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

require_once("{$CFG->dirroot}/theme/eadtraining/lib.php");

if ($hassiteconfig) {
    $pluginname = get_string("pluginname", "theme_eadtraining");
    $title = "{$pluginname} - " . get_string("advancedsettings");
    $url = new moodle_url("/admin/settings.php?section=themesettingeadtraining");
    $ADMIN->add("themes", new admin_externalpage("theme_eadtraining_link1", $title, $url));

    $title = "{$pluginname} - " . get_string("colortheme", "theme_eadtraining");
    $url = new moodle_url("/theme/eadtraining/colortheme.php");
    $ADMIN->add("themes", new admin_externalpage("theme_eadtraining_colortheme", $title, $url));

    // The landing page: its texts, sections, people and course levels (layout/login.php).
    $title = "{$pluginname} - " . get_string("landingfaculty", "theme_eadtraining");
    $url = new moodle_url("/theme/eadtraining/landingfaculty.php");
    $ADMIN->add("themes", new admin_externalpage("theme_eadtraining_landingfaculty", $title, $url));

    $title = "{$pluginname} - " . get_string("landingstudents", "theme_eadtraining");
    $url = new moodle_url("/theme/eadtraining/landingstudents.php");
    $ADMIN->add("themes", new admin_externalpage("theme_eadtraining_landingstudents", $title, $url));

    $title = "{$pluginname} - " . get_string("courselevels", "theme_eadtraining");
    $url = new moodle_url("/theme/eadtraining/courselevels.php");
    $ADMIN->add("themes", new admin_externalpage("theme_eadtraining_courselevels", $title, $url));

    $title = "{$pluginname} - " . get_string("quickstart_title", "theme_eadtraining");
    $url = new moodle_url("/theme/eadtraining/quickstart/");
    $ADMIN->add("themes", new admin_externalpage("theme_eadtraining_link2", $title, $url));

    $title = "{$pluginname} - " . get_string("banners_title_page", "theme_eadtraining");
    $url = new moodle_url("/theme/eadtraining/banners/index.php");
    $ADMIN->add("themes", new admin_externalpage("theme_eadtraining_banners", $title, $url));

    $title = "{$pluginname} - " . get_string("report_accessibility_title", "theme_eadtraining");
    $url = new moodle_url("/theme/eadtraining/report.php");
    $ADMIN->add("themes", new admin_externalpage("theme_eadtraining_report", $title, $url));

    // Remove the "AI" category from Site administration > General; this project doesn't use it.
    $ADMIN->prune("ai");
}

// Likewise "AI reports" under Reports. Outside the check above: Managers can see that one without site:config.
$ADMIN->prune("aireports");

if ($ADMIN->fulltree) {
    $settings = new theme_boost_admin_settingspage_tabs(
        "themesettingeadtraining",
        get_string("configtitle", "theme_eadtraining")
    );

    require_once("settings/general.php");
    require_once("settings/appearance.php");
    require_once("settings/advanced.php");
    require_once("settings/userprofile.php");
    require_once("settings/accessibility.php");
    require_once("settings/course.php");
    require_once("settings/breadcrumb.php");
    require_once("settings/footer.php");
    require_once("settings/login_config.php");

    if (isset($PAGE)) {
        $PAGE->requires->js_call_amd("theme_eadtraining/settings", "form_hide");
    }
}
