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

// An update opened from Home (local\home_feed adds hfread=1 to its link): the update's page on its own, without the
// course around it: no course index, blocks, course tabs, course header or Previous / Next (scss/moodle/_frontpage.scss),
// and "Back to Home" instead. Only this page: its links lead to the usual pages.
// Site articles (the site announcements) are pages of the site home, not of a course: they get it too.
$hfread = isloggedin() && !isguestuser() && optional_param('hfread', 0, PARAM_BOOL);
if ($hfread) {
    $extraclasses = array_values(array_diff($extraclasses, ['drawer-open-index']));
    $extraclasses[] = 'hf-read-page';
    $courseindex = '';
    $courseindexopen = false;
    $blockshtml = '';
    $hasblocks = false;
    $blockdraweropen = false;
}

$bodyattributes = $OUTPUT->body_attributes($extraclasses);
$forceblockdraweropen = $OUTPUT->firstview_fakeblocks();

// Site administration pages: core marks the group of the page (Accounts) as the current one while it finds the tab to
// highlight, in the same nodes the path is made from: the path ended there, without the page (Cohorts). Put back below.
$currentadminnode = $PAGE->context->contextlevel == CONTEXT_SYSTEM ? $PAGE->settingsnav->find_active_node() : false;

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
if ($currentadminnode) {
    while ($activenode = $PAGE->settingsnav->find_active_node()) {
        $activenode->make_inactive();
    }
    $currentadminnode->make_active();
}
if ($hfread) {
    $secondarynavigation = false;
    $overflow = '';
    // "Back to Home" at the right end of the title row in the content card (the page header is hidden:
    // scss/moodle/_frontpage.scss), or at the top right of the card when the page has no title there.
    $hfback = html_writer::link(
        new moodle_url('/', ['redirect' => 0]),
        html_writer::tag('i', '', ['class' => 'fa fa-arrow-left me-1', 'aria-hidden' => 'true']) .
            get_string('hf_backhome', 'theme_eadtraining'),
        ['class' => 'btn btn-outline-secondary rounded-pill hf-backhome d-print-none']
    );
    $PAGE->requires->js_amd_inline("
        const main = document.querySelector('#region-main');
        if (main && !main.querySelector('.hf-backhome')) {
            const bar = document.createElement('div');
            bar.className = 'hf-titlebar';
            const title = main.querySelector('h1, h2');
            if (title) {
                title.before(bar);
                bar.append(title);
            } else {
                main.prepend(bar);
            }
            bar.insertAdjacentHTML('beforeend', " . json_encode($hfback) . ");
        }
    ");
}

$primary = new primary($PAGE);
$renderer = $PAGE->get_renderer('core');
$primarymenu = $primary->export_for_template($renderer);
$primarymenu["user"]["profilepopup"] = (new \theme_eadtraining\output\user_profile_popup($primarymenu["user"]))
    ->export_for_template($renderer);
$buildregionmainsettings = !$PAGE->include_region_main_settings_in_header_actions() && !$PAGE->has_secondary_navigation();
// If the settings menu will be included in the header then don't add it here.
$regionmainsettingsmenu = $buildregionmainsettings ? $OUTPUT->region_main_settings_menu() : false;

// "Back" in the top bar, on every Site administration page: those under /admin/, the other
// site-level pages in the admin layout (Manage courses and categories, Add a new course, cohorts, badges...) and any
// page whose breadcrumb starts at Site administration (site reports...). It goes
// to the page one level up in the breadcrumb, or the Site administration home. From that home itself (admin/search.php
// with its tabs, admin/index.php with the notifications) it goes to the Dashboard; from search results, to the tabs.
// Other pages keep theme_eadtraining/back_link.
$backurl = null;
$adminpath = $PAGE->has_set_url() ? $PAGE->url->get_path() : '';
// Not a course's own page under /admin/ (Competencies: admin/tool/lp/coursecompetencies.php, the course Recycle bin):
// those get the course Back (theme_eadtraining/back_link), as Site administration would be "Access denied" to teachers.
$siteadminpage = (preg_match('~/admin/~', $adminpath) && $PAGE->course->id == SITEID)
    || ($PAGE->pagelayout === 'admin' && in_array($PAGE->context->contextlevel, [CONTEXT_SYSTEM, CONTEXT_COURSECAT]));
// Any other page whose breadcrumb starts at Site administration, whatever its layout (site reports, user lists...).
if (!$siteadminpage) {
    foreach ($PAGE->navbar->get_items() as $item) {
        if ($item->key === 'root' && $item->type == \core\navigation\navigation_node::TYPE_SITE_ADMIN) {
            $siteadminpage = true;
            break;
        }
    }
}
if ($siteadminpage && preg_match('~/admin/(search|index)\.php$~', $adminpath)) {
    $searched = trim((string) $PAGE->url->get_param('query')) !== '';
    $backurl = (new moodle_url($searched ? '/admin/search.php' : '/my/'))->out(false);
} else if ($siteadminpage) {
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
// Shown at the right end of the tabs bar (secondary navigation: General, Users, Courses...). Rendered in the page
// header's actions (core/full_header), then moved into the tabs bar once the page loads; on a page without that bar it
// stays in the header. On Add a new course, course_edit.js moves it, as it fills the bar with the form's section chips.
// Not on an existing course's settings form: Cancel is in its bar of buttons (theme_eadtraining/form_system).
if ($backurl && ($PAGE->pagetype !== 'course-edit' || $PAGE->course->id == SITEID)) {
    $PAGE->add_header_action(html_writer::link(
        $backurl,
        html_writer::tag('i', '', ['class' => 'fa fa-arrow-left me-1', 'aria-hidden' => 'true']) . get_string('back'),
        ['class' => 'btn btn-outline-secondary rounded-pill page-back-btn d-print-none', 'data-region' => 'page-back']
    ));
    $PAGE->requires->js_amd_inline("
        const back = document.querySelector('#page-header [data-region=\"page-back\"]');
        const bar = document.querySelector('#page .secondary-navigation');
        if (back && bar && document.body.id !== 'page-course-edit') {
            bar.classList.add('has-page-back');
            bar.append(back);
            window.dispatchEvent(new Event('resize'));
        }
    ");
    $backurl = null;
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

// Under an update opened from Home: courses to subscribe to, those related to it first (local\home_feed::related()).
$hfrelated = '';
if ($hfread && class_exists(\theme_eadtraining\local\home_feed::class)) {
    $hfrelated = \theme_eadtraining\local\home_feed::related($PAGE, $OUTPUT);
}
// My courses: courses for the user's role (their role's Course level, plans giving their role:
// local\home_feed::for_role()), below their courses.
if ($PAGE->pagelayout === 'mycourses' && isloggedin() && !isguestuser() && !$PAGE->user_is_editing()
        && class_exists(\theme_eadtraining\local\home_feed::class)) {
    $hfrelated = \theme_eadtraining\local\home_feed::for_role($OUTPUT);
}

$templatecontext = [
    "hfrelated" => $hfrelated,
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

        // The referral banner as the last section. The Dashboard must work without it.
        try {
            $refer = \theme_eadtraining\local\landing_refer::export();
            $templatecontext["dashboardrefer"] = $refer
                ? \theme_eadtraining\local\landing_texts::remove_hidden(
                    $OUTPUT->render_from_template("theme_eadtraining/dashboard_refer", $refer)) : "";
        } catch (\Throwable $e) {
            debugging("Dashboard referral banner: " . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    if (str_contains($_SERVER['REQUEST_URI'], 'mod/scorm/view.php')) {
        $templatecontext["mod_scorm_view"] = true;
    } else if (str_contains($_SERVER['REQUEST_URI'], 'mod/scorm/player.php')) {
        $templatecontext["mod_scorm_player"] = true;
    }

    echo $OUTPUT->render_from_template("theme_eadtraining/drawers", $templatecontext);
}
