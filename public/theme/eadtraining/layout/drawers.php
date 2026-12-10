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
 * A drawer based layout for the boost theme.
 *
 * @package   theme_eadtraining
 * @copyright 2025 Eduardo Kraus {@link https://eduardokraus.com}
 * @copyright based on work by 2021 Bas Brands
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\navigation\output\more_menu;
use core\navigation\output\primary;
use theme_eadtraining\output\footer_renderer;

defined('MOODLE_INTERNAL') || die;

require_once("{$CFG->libdir}/behat/lib.php");
require_once("{$CFG->dirroot}/course/lib.php");

// Add block button in editing mode.
$addblockbutton = $OUTPUT->addblockbutton();

if (isloggedin()) {
    $courseindexopen = (get_user_preferences('drawer-open-index', true) == true);
    $blockdraweropen = (get_user_preferences('drawer-open-block') == true);
} else {
    $courseindexopen = false;
    $blockdraweropen = false;
}

// Opening a course opens its course index; the user can still close it there (its close button) and on the
// course's other pages it stays as they left it.
if (\theme_eadtraining\local\course_page::is_course_view($PAGE)) {
    $courseindexopen = true;
}

if (defined('BEHAT_SITE_RUNNING') && get_user_preferences('behat_keep_drawer_closed') != 1) {
    $blockdraweropen = true;
}

$extraclasses = ['uses-drawers'];
if ($courseindexopen) {
    $extraclasses[] = 'drawer-open-index';
}

$blockshtml = $OUTPUT->blocks('side-pre');
$hasblocks = (strpos($blockshtml, 'data-block=') !== false || !empty($addblockbutton));
if (!$hasblocks) {
    $blockdraweropen = false;
}
$courseindex = core_course_drawer();
if (!$courseindex) {
    $courseindexopen = false;
}

// Adding an activity or editing its settings (course/modedit.php): one compact header card (form_header, below).
// class_exists(): until caches are purged, Moodle's list of classes does not know this one yet.
$formheader = class_exists(\theme_eadtraining\output\form_header::class)
    && \theme_eadtraining\output\form_header::applies($PAGE);
if ($formheader) {
    $extraclasses[] = \theme_eadtraining\output\form_header::BODYCLASS;
}

$bodyattributes = $OUTPUT->body_attributes($extraclasses);
$forceblockdraweropen = $OUTPUT->firstview_fakeblocks();

$secondarynavigation = false;
$overflow = "";
if ($PAGE->has_secondary_navigation()) {
    $tablistnav = $PAGE->has_tablist_secondary_navigation();
    $moremenu = new more_menu($PAGE->secondarynav, 'nav-tabs', true, $tablistnav);
    $secondarynavigation = $moremenu->export_for_template($OUTPUT);
    $overflowdata = $PAGE->secondarynav->get_overflow_menu_data();
    if (!is_null($overflowdata)) {
        $overflow = $overflowdata->export_for_template($OUTPUT);
    }
}

$primary = new primary($PAGE);
$renderer = $PAGE->get_renderer('core');
$primarymenu = $primary->export_for_template($renderer);
$primarymenu["user"]["profilepopup"] = (new \theme_eadtraining\output\user_profile_popup($primarymenu["user"]))
    ->export_for_template($renderer);
$buildregionmainsettings = !$PAGE->include_region_main_settings_in_header_actions() && !$PAGE->has_secondary_navigation();
// If the settings menu will be included in the header then don't add it here.
$regionmainsettingsmenu = $buildregionmainsettings ? $OUTPUT->region_main_settings_menu() : false;

// "Back" above the page title on Site administration pages (/admin/...): to the page one level up in the breadcrumb,
// or the Site administration home. Not on that home itself (admin/search.php, admin/index.php).
$backurl = null;
$adminpath = $PAGE->has_set_url() ? $PAGE->url->get_path() : '';
if (preg_match('~/admin/~', $adminpath) && !preg_match('~/admin/(search|index)\.php$~', $adminpath)) {
    $backurl = new moodle_url('/admin/search.php');
    foreach (array_reverse((new \theme_eadtraining\output\navbar($PAGE))->get_items()) as $item) {
        if ($item->action instanceof moodle_url
                && !($PAGE->has_set_url() && $item->action->compare($PAGE->url, URL_MATCH_BASE))) {
            $backurl = $item->action;
            break;
        }
    }
    $backurl = $backurl->out(false);
}

// A quiz's overview and Questions pages, for those who manage it: one compact header card with the title, status,
// Course index, Previous / Next, Preview quiz and the tabs (theme_eadtraining\output\quiz_header). It replaces the
// page header, the linear navigation and the separate tab bar, and the activity header shows no second title.
$quizheader = '';
// class_exists(): until caches are purged, Moodle's list of classes does not know this one yet.
if (class_exists(\theme_eadtraining\output\quiz_header::class) && \theme_eadtraining\output\quiz_header::applies($PAGE)) {
    $quizheader = \theme_eadtraining\output\quiz_header::render($PAGE, $OUTPUT, $secondarynavigation, (bool) $courseindex);
    $OUTPUT->set_own_activity_header();
    $PAGE->activityheader->set_title('');
} else if ($formheader) {
    // Same slot as the quiz header: it replaces the page header, the linear navigation and the tab bar.
    $quizheader = \theme_eadtraining\output\form_header::render($PAGE, $OUTPUT, $secondarynavigation, (bool) $courseindex);
}

$header = $PAGE->activityheader;
$headercontent = $header->export_for_template($renderer);

$templatecontext = [
    "sitename" => format_string($SITE->shortname, true, ["context" => context_course::instance(SITEID), "escape" => false]),
    "output" => $OUTPUT,
    "sidepreblocks" => $blockshtml,
    "hasblocks" => $hasblocks,
    "bodyattributes" => $bodyattributes,
    "courseindexopen" => $courseindexopen,
    "blockdraweropen" => $blockdraweropen,
    "courseindex" => $courseindex,
    "courseindexheading" => format_string($PAGE->course->fullname, true, ['context' => $PAGE->context]),
    "primarymoremenu" => $primarymenu["moremenu"],
    "secondarymoremenu" => $secondarynavigation ?: false,
    "mobileprimarynav" => $primarymenu["moremenu"]["nodearray"],
    "usermenu" => $primarymenu["user"],
    "langmenu" => $primarymenu["lang"],
    "forceblockdraweropen" => $forceblockdraweropen,
    "regionmainsettingsmenu" => $regionmainsettingsmenu,
    "hasregionmainsettingsmenu" => !empty($regionmainsettingsmenu),
    "overflow" => $overflow,
    "headercontent" => $headercontent,
    "quizheader" => $quizheader,
    "backurl" => $backurl,
    "addblockbutton" => $addblockbutton,
    "scorm_autoenter" => get_config("theme_eadtraining", "scorm_autoenter"),
];

if (optional_param("embed-frame-top", 0, PARAM_INT)) {
    echo $OUTPUT->render_from_template("theme_eadtraining/drawers_embed", $templatecontext);
} else {
    $requesturi = $_SERVER["REQUEST_URI"];
    if (strpos($requesturi, "course/view.php") !== false || strpos($requesturi, "course/section.php") !== false) {
        $templatecontext["hasnavbarcourse"] = true;

        if (strpos($requesturi, "course/view.php") !== false) {
            $templatecontext["course_summary"] = get_config("theme_eadtraining", "course_summary");
            $templatecontext["course_summary_banner"] = get_config("theme_eadtraining", "course_summary_banner");
            if ($templatecontext["course_summary_banner"]) {
                $options = ["context" => $PAGE->context];
                $summary = file_rewrite_pluginfile_urls(
                    $PAGE->course->summary, "pluginfile.php", $PAGE->context->id, "course", "summary", null
                );
                $summary = format_text($summary, $PAGE->course->summaryformat, $options);
                $templatecontext["course_summary_banner"] = $summary;
            }
        }
    }

    if ($courseindex || $hasblocks) {
        $templatecontext += theme_eadtraining_progress_content();
    }

    $templatecontext = array_merge($templatecontext, footer_renderer::mustache_data());

    $templatecontext["editing"] = $PAGE->user_is_editing();

    // Dashboard only: other pages use the mydashboard layout too (Messages, Private files...), and "My courses"
    // (my/courses.php, layout mycourses) has the Dashboard's page type, my-index.
    if ($PAGE->pagetype === "my-index" && $PAGE->pagelayout === "mydashboard" && isloggedin() && !isguestuser()) {
        $templatecontext["glassdashboard"] = (new \theme_eadtraining\output\glass_dashboard($USER))
            ->export_for_template($OUTPUT);
    }

    if (str_contains($_SERVER['REQUEST_URI'], 'mod/scorm/view.php')) {
        $templatecontext["mod_scorm_view"] = true;
    } else if (str_contains($_SERVER['REQUEST_URI'], 'mod/scorm/player.php')) {
        $templatecontext["mod_scorm_player"] = true;
    }

    echo $OUTPUT->render_from_template("theme_eadtraining/drawers", $templatecontext);
}
