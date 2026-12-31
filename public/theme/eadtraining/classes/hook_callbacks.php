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
 * Class core_hook_output
 *
 * @package   theme_eadtraining
 * @copyright 2025 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace theme_eadtraining;

use cache;
use core\hook\output\before_footer_html_generation;
use core\hook\output\before_html_attributes;
use core\hook\output\before_http_headers;
use core\hook\output\before_import_map_config;
use core\hook\output\before_standard_head_html_generation;
use core\hook\output\before_standard_top_of_body_html_generation;
use core\hook\navigation\primary_extend;
use Exception;
use moodle_url;

// Loaded here: until caches are purged, Moodle's list of classes does not know this one yet.
require_once(__DIR__ . '/local/update_cover.php');

/**
 * Class core_hook_output
 *
 * @package theme_eadtraining
 */
class hook_callbacks {

    /** @var string[] Strings of the quiz's Grade and Layout sections (theme_eadtraining/quiz_settings), quizgl_<key>. */
    private const QUIZ_GL = ['more', 'other', 'pages0', 'pages1', 'pagesn', 'outof', 'overmax', 'passat', 'nopass',
        'unlimited', 'one', 'n', 'navigation'];

    /** @var int */
    private static $hasicons;

    /**
     * The site's font, corners and shadows, and the user's Appearance choices on <html> (local\appearance).
     *
     * @param before_standard_head_html_generation $hook
     */
    public static function before_standard_head_html_generation(before_standard_head_html_generation $hook): void {
        global $PAGE;
        if (!local\appearance::applies($PAGE) || during_initial_install()) {
            return;
        }
        $hook->add_html(local\appearance::head_html());
        $hook->add_html(self::pwa_head());
        $hook->add_html(local\update_cover::discussion_style($PAGE));
    }

    /**
     * Progressive web app tags: the manifest (manifest.php), theme colour and home screen icon.
     *
     * @return string
     */
    private static function pwa_head(): string {
        global $CFG, $SITE;
        $theme = $CFG->wwwroot . '/theme/eadtraining/';
        $html = '<meta name="theme-color" content="' . s(local\palettes::active()['primary']) . '">'
            . '<meta name="mobile-web-app-capable" content="yes">'
            . '<meta name="apple-mobile-web-app-title" content="' . s(format_string($SITE->shortname, true, ['escape' => false])) . '">'
            . '<link rel="apple-touch-icon" href="' . $theme . 'pwaicon.php?rev=' . theme_get_revision() . '&amp;size=180">';
        // With smart app banners on, tool_mobile links its own manifest ("use the Moodle app"): a page has only one.
        $appbanner = !empty($CFG->enablemobilewebservice) && get_config('tool_mobile', 'enablesmartappbanners')
            && get_config('tool_mobile', 'androidappid');
        if (!$appbanner) {
            $html .= '<link rel="manifest" href="' . $theme . 'manifest.php">';
        }
        return $html;
    }

    /**
     * The Appearance panel for logged-in users (opened from the palette button in the navbar).
     *
     * @param before_standard_top_of_body_html_generation $hook
     */
    public static function before_standard_top_of_body_html_generation(before_standard_top_of_body_html_generation $hook): void {
        global $PAGE;
        if (!local\appearance::applies($PAGE) || !isloggedin() || isguestuser() || during_initial_install()) {
            return;
        }
        $hook->add_html($PAGE->get_renderer('core')->render_from_template('theme_eadtraining/appearance',
            local\appearance::panel_context()));
        $PAGE->requires->js_call_amd('theme_eadtraining/appearance', 'init', [local\appearance::js_config()]);
    }

    /**
     * Function before_html_attributes
     *
     * @throws Exception
     */
    public static function before_html_attributes(before_html_attributes $hook): void {
        global $CFG, $COURSE, $PAGE;

        if ($COURSE->id) {
            self::$hasicons = (int) get_config("theme_eadtraining", "course_sections_icons_{$COURSE->id}");
            if (self::$hasicons && !$PAGE->user_is_editing()) {
                $hook->add_attribute("data-hasicons", "yes");
            }
        }

        $theme = $CFG->theme;
        if (isset($_SESSION["SESSION"]->theme)) {
            $theme = $_SESSION["SESSION"]->theme;
        }
        if ($theme != "eadtraining") {
            return;
        }

        $hook->add_attribute("data-themename", "eadtraining");
        $hook->add_attribute("data-background-color", get_config("theme_boost", "brandcolor"));
        // The colour theme the user picked for themselves (scss/moodle/_glass.scss, html[data-colortheme]).
        if ($colortheme = local\palettes::user_key()) {
            $hook->add_attribute("data-colortheme", $colortheme);
        }
        // The side bar is closed (templates/navbar.mustache). Set here, before the page is drawn,
        // so the page does not jump when it loads. On every page of a course (course page, activities, participants,
        // grades, settings...) it starts collapsed to an icon rail ("mini", scss/moodle/_navbarux.scss); its button
        // opens it in full and collapses it again, and that is not saved (data-sidebar-auto, scss/moodle/_glass.scss).
        if (!empty($PAGE->course->id) && $PAGE->course->id != SITEID) {
            $hook->add_attribute("data-sidebar", "mini");
            $hook->add_attribute("data-sidebar-auto", "course");
        } else if (get_user_preferences("theme_eadtraining_sidebarclosed", false)) {
            $hook->add_attribute("data-sidebar", "closed");
        }
    }


    /**
     * Function before_footer_html_generation
     *
     * @throws Exception
     */
    public static function before_footer_html_generation(before_footer_html_generation $hook) {
        global $CFG, $COURSE, $SITE;

        static $processed = false;
        if ($processed) {
            return;
        }
        $processed = true;

        $theme = $CFG->theme;
        if (isset($_SESSION["SESSION"]->theme)) {
            $theme = $_SESSION["SESSION"]->theme;
        }
        if ($theme != "eadtraining" && $theme != "eadflix") {
            return;
        }

        self::background_profile_image($hook);
        self::acctoolbar();
        self::dropdown_boundary();
        self::vlibras($hook);
        self::mod_page_editor_integration($hook);
        self::contentbank_unlisted();
        self::participants_filter_change($hook);
        self::back_link();
        self::settings_forms();
        self::activity_chooser();

        if ($COURSE->id == $SITE->id) {
            return;
        }

        self::course_personalization();
    }

    /**
     * Background profile image
     *
     * @return void
     * @throws Exception
     */
    private static function background_profile_image(before_footer_html_generation $hook) {
        $cache = cache::make("theme_eadtraining", "css_cache");
        $cachekey = "background_profile_image";
        if ($cache->has($cachekey)) {
            $css = $cache->get($cachekey);
            $hook->add_html("<style>{$css}</style>");
        } else {
            $backgroundprofileurl = theme_eadtraining_setting_file_url("background_profile_image");
            if ($backgroundprofileurl) {
                $profileimagecss = ":root { --background_profile: url({$backgroundprofileurl}); }";

                $cache->set($cachekey, $profileimagecss);
                $css = $profileimagecss;
                $hook->add_html("<style>{$css}</style>");
            }
        }
    }

    /**
     * ACCtoolbar
     *
     * @return void
     * @throws Exception
     */
    private static function acctoolbar() {
        if (get_config("theme_eadtraining", "enable_accessibility")) {
            global $PAGE;
            $PAGE->requires->strings_for_js(["acctoolbar_image_without_alt"], "theme_eadtraining");
            $PAGE->requires->js_call_amd("theme_eadtraining/acctoolbar", "init");
        }
    }

    /**
     * Makes every Bootstrap dropdown (action menus included) flip against the real browser viewport instead
     * of the document, so a menu near the bottom of a short page doesn't render off-screen.
     */
    private static function dropdown_boundary() {
        global $PAGE, $SITE;
        $PAGE->requires->js_call_amd('theme_eadtraining/dropdown_boundary', 'init');
        // Every form's date fields as one calendar picker (theme_eadtraining/date_picker).
        $PAGE->requires->js_call_amd('theme_eadtraining/date_picker', 'init');
        // Text editors: a short grey hint while empty (theme_eadtraining/editor_placeholder). By the text area's name,
        // first match wins; the last one is for any other editor.
        $hints = [];
        foreach ([
            'questiontext' => '^questiontext\[', 'generalfeedback' => '^generalfeedback\[', 'answer' => '^answer\[',
            'feedback' => '^feedback\[', 'correctfeedback' => '^correctfeedback\[',
            'partiallycorrectfeedback' => '^partiallycorrectfeedback\[', 'incorrectfeedback' => '^incorrectfeedback\[',
            'hint' => '^hint\[', 'intro' => '^introeditor\[', 'any' => '',
        ] as $key => $pattern) {
            $hints[] = [$pattern, get_string('editorhint_' . $key, 'theme_eadtraining')];
        }
        $PAGE->requires->js_call_amd('theme_eadtraining/editor_placeholder', 'init', [$hints]);
        // Progressive web app: service worker and "Install app" (theme_eadtraining/pwa).
        // A floating "Install <site>" button for everyone (logged-out visitors have no menu), until it is installed.
        $PAGE->requires->strings_for_js(['pwa_install', 'pwa_installbar', 'pwa_ready', 'pwa_ios'], 'theme_eadtraining');
        $PAGE->requires->strings_for_js(['closebuttontitle'], 'moodle');
        $PAGE->requires->js_call_amd('theme_eadtraining/pwa', 'init', [format_string($SITE->shortname, true,
            ['context' => \context_course::instance(SITEID), 'escape' => false])]);
    }

    /**
     * VLibras only Brasiliam
     *
     * @return void
     * @throws Exception
     */
    private static function vlibras(before_footer_html_generation $hook) {
        global $CFG, $OUTPUT, $PAGE;

        $vlibras = get_config("theme_eadtraining", "enable_vlibras") && $CFG->lang == "pt_br";
        if ($vlibras) {
            $PAGE->requires->js_call_amd("theme_eadtraining/acctoolbar", "track_vlibras");
            $htmlvliras = $OUTPUT->render_from_template("theme_eadtraining/settings/vlibras", [
                "position" => get_config("theme_eadtraining", "vlibras_position") ?: "R",
                "avatar" => get_config("theme_eadtraining", "vlibras_avatar") ?: "icaro",
            ]);
            $hook->add_html($htmlvliras);
        }
    }

    /**
     * Content bank: "Display unlisted content" refreshes the file list in place instead of reloading the page.
     *
     * @return void
     */
    private static function contentbank_unlisted(): void {
        global $PAGE;

        if ($PAGE->pagetype === 'contentbank') { // contentbank/index.php sets this page type.
            $PAGE->requires->js_call_amd('theme_eadtraining/contentbank_unlisted', 'init');
        }
    }

    /**
     * "Back" at the right end at the top of every page (theme_eadtraining/back_link), except the home, Dashboard, My courses and
     * login pages, the layouts without the site's navigation (popups, secure exams, SCORM player...), the course page and
     * activity pages (they have the breadcrumb and Previous / Next).
     *
     * @return void
     */
    private static function back_link(): void {
        global $PAGE;

        $layouts = ['base', 'standard', 'course', 'coursecategory', 'incourse', 'admin', 'mypublic', 'report'];
        if (!in_array($PAGE->pagelayout, $layouts)) {
            return;
        }
        // An update opened from Home has "Back to Home" instead (layout/drawers.php, hfread).
        if (isloggedin() && !isguestuser() && optional_param('hfread', 0, PARAM_BOOL)) {
            return;
        }
        // The course page and activity pages have the breadcrumb and Previous / Next: no Back there. The course settings
        // form has Cancel in its bar of buttons (theme_eadtraining/form_system).
        if (str_starts_with($PAGE->pagetype, 'course-view') || str_starts_with($PAGE->pagetype, 'mod-')
                || $PAGE->pagetype === 'course-edit') {
            return;
        }
        // Adding / editing an activity: its header card has its own "Back to course" (output\form_header).
        if (class_exists(\theme_eadtraining\output\form_header::class) && \theme_eadtraining\output\form_header::applies($PAGE)) {
            return;
        }
        // One level up, for when there is no previous page: the activity, its course, else the Dashboard.
        $parents = [];
        if ($PAGE->cm && $PAGE->cm->url) {
            $parents[] = $PAGE->cm->url;
        }
        if ($PAGE->course->id != SITEID) {
            $parents[] = new \moodle_url('/course/view.php', ['id' => $PAGE->course->id]);
        }
        $parents[] = new \moodle_url(isloggedin() && !isguestuser() ? '/my/' : '/');
        foreach ($parents as $parent) {
            if (!$PAGE->has_set_url() || !$parent->compare($PAGE->url, URL_MATCH_PARAMS)) {
                break;
            }
        }
        $PAGE->requires->js_call_amd(
            'theme_eadtraining/back_link',
            'init',
            [get_string('back'), $parent->out(false)]
        );
    }

    /**
     * Every form: the shared form system (theme_eadtraining/forms, styles in scss/moodle/_formsystem.scss). The course
     * settings form (course/edit.php) gets theme_eadtraining/course_edit, which does the same plus its own extras.
     *
     * @return void
     */
    private static function settings_forms(): void {
        global $PAGE;

        // Grader report: a message when there is no one to grade.
        if ($PAGE->pagetype === 'grade-report-grader-index') {
            $PAGE->requires->js_call_amd('theme_eadtraining/grader_report', 'init', [[
                'title' => get_string('graderempty', 'theme_eadtraining'),
                'hint' => get_string('graderempty_hint', 'theme_eadtraining'),
                'link' => get_string('participants'),
                'url' => (new \moodle_url('/user/index.php', ['id' => $PAGE->course->id]))->out(false),
            ]]);
        }
        // Question editor (every question type): laid out like the question the student sees, settings in a side panel.
        if (str_starts_with($PAGE->pagetype, 'question-type-')) {
            $PAGE->requires->js_call_amd('theme_eadtraining/question_edit', 'init', [[
                'correct' => get_string('qgrade_correct', 'theme_eadtraining'),
                'wrong' => get_string('qgrade_wrong', 'theme_eadtraining'),
                'other' => get_string('qgrade_other', 'theme_eadtraining'),
                'addfeedback' => get_string('qaddfeedback', 'theme_eadtraining'),
                'addgeneralfeedback' => get_string('qaddgeneralfeedback', 'theme_eadtraining'),
                'markcorrect' => get_string('qmarkcorrect', 'theme_eadtraining'),
                'settings' => get_string('qsettings', 'theme_eadtraining'),
            ]]);
        }
        // Activity settings (every activity): short dropdowns as buttons, described choices as cards; the quiz's review
        // options as one table.
        if (preg_match('/^mod-[a-z0-9_]+-mod$/', $PAGE->pagetype)) {
            $describe = fn(array $values) => array_combine($values,
                array_map(fn($v) => get_string('quizchoice_' . $v, 'theme_eadtraining'), $values));
            $PAGE->requires->js_call_amd('theme_eadtraining/quiz_settings', 'init', [[
                'preferredbehaviour' => $describe(['deferredfeedback', 'interactive', 'immediatefeedback', 'adaptive',
                    'adaptivenopenalty', 'deferredcbm', 'immediatecbm']),
                'overduehandling' => $describe(['autosubmit', 'graceperiod', 'autoabandon']),
            ] + ($PAGE->pagetype === 'mod-quiz-mod' ? [
                // The quiz's grading method (QUIZ_GRADEHIGHEST...) and navigation as cards. Quiz only: SCORM's
                // grademethod has other values.
                'grademethod' => array_combine(['1', '2', '3', '4'], array_map(fn($v) => get_string('quizchoice_' . $v,
                    'theme_eadtraining'), ['gradehighest', 'gradeaverage', 'attemptfirst', 'attemptlast'])),
                'navmethod' => $describe(['free', 'sequential']),
            ] : []), get_string('selectall'), get_string('activitysidepanel', 'theme_eadtraining'),
                array_combine(self::QUIZ_GL, array_map(fn($k) => get_string('quizgl_' . $k, 'theme_eadtraining'),
                self::QUIZ_GL))]);
        }
        // Last: works on what the scripts above made of the form.
        if ($PAGE->pagetype === 'course-edit') {
            $PAGE->requires->js_call_amd('theme_eadtraining/course_edit', 'init');
        }
        $PAGE->requires->js_call_amd('theme_eadtraining/forms', 'init');
    }

    /**
     * Activity chooser ("Add an activity or resource", only while editing): one click on an activity adds it
     * (theme_eadtraining/chooser_oneclick). It opens on the "All" tab through the template override
     * templates/core_courseformat/local/activitychooser/modchoosercontainer.mustache.
     *
     * @return void
     */
    private static function activity_chooser(): void {
        global $PAGE;

        if ($PAGE->user_is_editing()) {
            $PAGE->requires->js_call_amd('theme_eadtraining/chooser_oneclick', 'init');
        }

        // Course page while editing, and a section's own page: course builder (empty sections, Quick add panel).
        if (str_starts_with($PAGE->pagetype, 'course-view-')
                && ($PAGE->user_is_editing() || str_starts_with($PAGE->pagetype, 'course-view-section-'))) {
            $names = get_module_types_names();
            $types = [];
            foreach (['page', 'quiz', 'assign', 'resource', 'forum', 'url'] as $mod) {
                if (isset($names[$mod])) {
                    $types[] = ['mod' => $mod, 'name' => (string) $names[$mod]];
                }
            }
            $strings = [];
            foreach (['emptytitle', 'emptyhint', 'more', 'quickadd', 'to', 'all', 'tip'] as $key) {
                $strings[$key] = get_string('cb_' . $key, 'theme_eadtraining');
            }
            // Add announcement / Add update, for those who may post them (block_courseupdates/add.php).
            $posts = [];
            $poster = '\block_courseupdates\local\poster';
            if ($PAGE->user_is_editing() && class_exists($poster)) {
                $strings['post'] = get_string('cb_post', 'theme_eadtraining');
                foreach ([$poster::ANNOUNCEMENT, $poster::UPDATE] as $type) {
                    if ($poster::can_add($type, \context_course::instance($PAGE->course->id))) {
                        $posts[] = [
                            'type' => $type,
                            'name' => get_string('cb_post_' . $type, 'theme_eadtraining'),
                            'hint' => get_string('cb_post_' . $type . '_hint', 'theme_eadtraining'),
                        ];
                    }
                }
            }
            $PAGE->requires->js_call_amd('theme_eadtraining/course_builder', 'init',
                [['courseid' => (int) $PAGE->course->id, 'types' => $types, 'posts' => $posts, 'strings' => $strings]]);
        }
    }

    /**
     * Participants filter: core (lib/amd/src/datafilter.js addFilter) disables a condition's type select once a type is
     * chosen, so the only way to change it is the row's X button. Clicking the disabled select now does that: it clicks
     * the row's X and, when the row was removed (not just reset), "Add condition". The select is never re-enabled.
     * Does nothing when the expected elements are missing. Only on /user/index.php.
     *
     * @param before_footer_html_generation $hook
     * @return void
     */
    private static function participants_filter_change(before_footer_html_generation $hook): void {
        global $SCRIPT;

        if (str_replace('\\', '/', (string) $SCRIPT) !== '/user/index.php') {
            return;
        }

        $hook->add_html(
            <<<HTML
<style>
.filter-group[data-table-region] [data-filterregion="filter"] select[data-filterfield="type"]:disabled {
    pointer-events: none;
}
</style>
<script>
document.addEventListener('click', function(e) {
    var group = e.target.closest && e.target.closest('.filter-group[data-table-region]');
    if (!group) {
        return;
    }
    // Disabled selects take no clicks (pointer-events: none above), so find the one under the pointer.
    var select = null;
    group.querySelectorAll('[data-filterregion="filter"] select[data-filterfield="type"]:disabled').forEach(function(s) {
        var r = s.getBoundingClientRect();
        if (s.value && e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom) {
            select = s;
        }
    });
    if (!select) {
        return;
    }
    var row = select.closest('[data-filterregion="filter"]');
    var remove = row && row.querySelector('[data-filteraction="remove"]');
    var add = group.querySelector('[data-filteraction="add"]');
    if (!remove || !add) {
        return;
    }
    var rows = group.querySelectorAll('[data-filterregion="filter"]').length;
    e.preventDefault();
    remove.click();
    // With several rows the row is removed at once; a single row is only reset in place, so nothing to add.
    if (rows > 1 && !row.isConnected && !add.disabled) {
        add.click();
    }
});
</script>
HTML
        );
    }

    /**
     * Function course_personalization
     *
     * @return void
     * @throws Exception
     */
    private static function course_personalization() {
        global $COURSE, $DB, $OUTPUT, $PAGE;

        $images = ["blocks" => [], "icons" => [], "colors" => []];

        $cache = cache::make("theme_eadtraining", "css_cache");
        $cachekey = "theme_eadtraining_customimages_{$COURSE->id}";
        if ($cache->has($cachekey)) {
            $images = json_decode($cache->get($cachekey), true);
        } else {
            // Backgrounds images modules.
            $sql = "
                SELECT itemid, contextid, filename
                  FROM {files}
                 WHERE component LIKE 'theme_eadtraining'
                   AND filearea  LIKE 'theme_eadtraining_customimage'
                   AND filename  LIKE '__%'";
            $customimages = $DB->get_records_sql($sql);
            foreach ($customimages as $customimage) {
                $imageurl = moodle_url::make_pluginfile_url(
                    $customimage->contextid,
                    "theme_eadtraining",
                    "theme_eadtraining_customimage",
                    $customimage->itemid,
                    "/",
                    $customimage->filename
                );
                $images["blocks"][] = ["cmid" => $customimage->itemid, "thumb" => $imageurl->out()];
            }

            // Icons modules.
            $sql = "
                SELECT itemid, contextid, filename
                  FROM {files}
                 WHERE component LIKE 'theme_eadtraining'
                   AND filearea  LIKE 'theme_eadtraining_customicon'
                   AND filename  LIKE '__%'";
            $customicons = $DB->get_records_sql($sql);
            foreach ($customicons as $customicon) {
                $imageurl = moodle_url::make_pluginfile_url(
                    $customicon->contextid,
                    "theme_eadtraining",
                    "theme_eadtraining_customicon",
                    $customicon->itemid,
                    "/",
                    $customicon->filename
                );

                $images["icons"][] = ["cmid" => $customicon->itemid, "thumb" => $imageurl->out()];
            }

            // Icons Color.
            $sql = "
                SELECT *
                  FROM {config_plugins}
                 WHERE plugin  = 'theme_eadtraining'
                   AND name LIKE 'theme_eadtraining_customcolor_%'";
            $customcolors = $DB->get_records_sql($sql);
            foreach ($customcolors as $customcolor) {
                $moduleid = str_replace("theme_eadtraining_customcolor_", "", $customcolor->name);

                $images["colors"][] = ["cmid" => $moduleid, "color" => $customcolor->value];
            }

            $cache->set($cachekey, json_encode($images));
        }

        if ($COURSE->format == "topics" || $COURSE->format == "weeks") {
            if (self::$hasicons === null) {
                self::$hasicons = get_config("theme_eadtraining", "course_sections_icons_{$COURSE->id}");
            }
            if (self::$hasicons) {
                foreach ($images["blocks"] as $block) {
                    $cmid = $block["cmid"];
                    $thumb = $block["thumb"];
                    $PAGE->requires->js_call_amd("theme_eadtraining/blocks", "create", [$cmid, $thumb]);
                }
                $PAGE->requires->js_call_amd("theme_eadtraining/blocks", "create_not_themeblock");
            }
        }
        foreach ($images["icons"] as $icons) {
            $cmid = $icons["cmid"];
            $thumb = $icons["thumb"];
            $PAGE->requires->js_call_amd("theme_eadtraining/blocks", "icons", [$cmid, $thumb]);
        }
        foreach ($images["colors"] as $color) {
            $cmid = $color["cmid"];
            $color = $color["color"];
            $PAGE->requires->js_call_amd("theme_eadtraining/blocks", "color", [$cmid, $color]);
        }

        $requesturi = $_SERVER["REQUEST_URI"];
        $hasuri = strpos($requesturi, "course/view.php") || strpos($requesturi, "course/section.php");
        if ($hasuri) {
            $header = (object) [];
            $header->headeractions_edit = false;
            $header->hasnavbarcourse = false;
            $header->hasbannercourse = false;
            $header->hasnavbar = empty($PAGE->layout_options["nonavbar"]);
            $header->navbar = $OUTPUT->navbar();
            $header->headeractions = $PAGE->get_header_actions();

            $showcoursesummary = get_config("theme_eadtraining", "course_summary_banner");
            $showcoursesummarycourse = get_config("theme_eadtraining", "course_summary_banner_{$COURSE->id}");
            if ($showcoursesummarycourse !== false) {
                $showcoursesummary = $showcoursesummarycourse;
            }

            if ($showcoursesummary) {
                if ($showcoursesummary == 1) {
                    $header->hasnavbarcourse = true;
                    $categoryname = $DB->get_field("course_categories", "name", ["id" => $PAGE->course->category]);
                    $header->categoryname = format_string($categoryname);
                    $header->overviewfiles = $OUTPUT->get_course_image();

                    if (has_capability("moodle/category:manage", $PAGE->context)) {
                        $cache = cache::make("theme_eadtraining", "course_cache");
                        $cachekey = "header_details_{$PAGE->course->id}";
                        if ($cache->has($cachekey)) {
                            $header->details = json_decode($cache->get($cachekey));
                        } else {
                            $header->details = $OUTPUT->get_details();
                            $cache->set($cachekey, json_encode($header->details));
                        }
                    }
                }
                if ($showcoursesummary == 2) {
                    $bannerfileurl = $OUTPUT->get_course_image();
                    if ($bannerfileurl) {
                        $categoryname = $DB->get_field("course_categories", "name", ["id" => $PAGE->course->category]);
                        $header->categoryname = format_string($categoryname);
                        $header->hasbannercourse = true;
                        $header->banner_course_file_url = $bannerfileurl;
                    }
                }
            }

            $header->hasnosumary = !$header->hasbannercourse && !$header->hasnavbarcourse;

            if ($PAGE->user_is_editing() && has_capability("moodle/site:config", $PAGE->context)) {
                $url = new moodle_url("/theme/eadtraining/quickstart/course-banner.php", ["courseid" => $COURSE->id]);
                $header->headeractions_edit = true;
                $header->headeractions_edit_href = $url;
                $header->headeractions_banner_courseid = $COURSE->id;
            }

            if ($header->hasnavbarcourse || $header->hasbannercourse || $header->headeractions_edit) {
                $header->contextheader = $OUTPUT->context_header();
                echo $OUTPUT->render_from_template("theme_eadtraining/core/course_full_header", $header);
            }
        }
    }

    /**
     * Adds the visual-editor suggestion to the Moodle page activity form.
     *
     * @param \core\hook\output\before_footer_html_generation $hook
     * @return void
     * @throws \coding_exception
     * @throws \core\exception\moodle_exception
     * @throws \dml_exception
     */
    private static function mod_page_editor_integration(before_footer_html_generation $hook): void {
        global $PAGE;

        $config = page_editor_manager::get_current_modedit_data();
        if ($config) {
            $PAGE->requires->strings_for_js([
                'pageeditor_title',
                'pageeditor_suggestion',
                'pageeditor_use',
                'pageeditor_selected',
                'pageeditor_linked',
                'pageeditor_open',
                'pageeditor_save_to_open',
            ], 'theme_eadtraining');
            $PAGE->requires->js_call_amd('theme_eadtraining/pageeditor', 'init', [$config]);
        }

        $viewconfig = page_editor_manager::get_current_view_data();
        if (!$viewconfig) {
            return;
        }

        $jseditorurl = json_encode($viewconfig['editorurl']);
        $label = get_string('pageeditor_open_floating', 'theme_eadtraining');
        $jslabel = json_encode(get_string('pageeditor_open_floating', 'theme_eadtraining'));
        $title = get_string('pageeditor_title', 'theme_eadtraining');

        $hook->add_html(
            <<<HTML
<style>
.theme-eadtraining-pageeditor-floating {
    position: fixed;
    right: 1.25rem;
    bottom: 1.25rem;
    z-index: 1040;
    box-shadow: 0 0.75rem 2rem rgba(0, 0, 0, 0.22);
}
.theme-eadtraining-pageeditor-inline {
    margin-bottom: 1rem;
}
</style>
<script>
document.addEventListener('DOMContentLoaded', function() {
    let href = {$jseditorurl};
    let label = {$jslabel};
    let button = document.createElement('a');
    button.className = 'btn btn-primary theme-eadtraining-pageeditor-inline';
    button.href = href;
    button.textContent = label;
    let target = document.querySelector('.activity-header') ||
        document.querySelector('#page-header .header-actions') ||
        document.querySelector('#region-main .box.generalbox') ||
        document.querySelector('#region-main');
    if (target) {
        target.insertAdjacentElement(target.matches('#page-header .header-actions') ? 'afterbegin' : 'beforebegin', button);
    }
});
</script>
<a class="btn btn-primary theme-eadtraining-pageeditor-floating"
   href="{$viewconfig['editorurl']}" aria-label="{$title}">{$label}</a>
HTML
        );
    }

    /**
     * Function after_http_headers
     *
     * @param \core\hook\output\before_http_headers $hooks
     * @return void
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     * @throws \core\exception\moodle_exception
     */
    public static function before_http_headers(before_http_headers $hooks) {
        global $PAGE, $SESSION, $USER;

        if (!empty($USER->theme_eadtraining_redirect_to_editor)) {
            $redirecturl = $USER->theme_eadtraining_redirect_to_editor;
            unset($USER->theme_eadtraining_redirect_to_editor);
            if (is_numeric($redirecturl)) {
                redirect(new moodle_url("/theme/eadtraining/_editor/editor.php", ["dataid" => $redirecturl]));
            }
            redirect(new moodle_url($redirecturl));
        }

        // TIPPS signs people up with the "Start Free Trial" dialog of the landing page only (local\trial_signup):
        // the standard signup page goes there. Only where that dialog exists (this theme, teal-glass login skin).
        if ($PAGE->pagetype === "login-signup" && !isloggedin() && $PAGE->theme->name === "eadtraining"
                && get_config("theme_eadtraining", "logintheme") === "teal-glass" && local\trial_signup::enabled()) {
            redirect(new moodle_url("/login/index.php", ["tlopen" => "signup"]));
        }

        // The site's address shows visitors the landing page (login/index.php with the teal-glass skin), not the site home.
        if ($PAGE->pagetype === "site-index" && (!isloggedin() || isguestuser()) && $PAGE->theme->name === "eadtraining"
                && get_config("theme_eadtraining", "logintheme") === "teal-glass") {
            // Logging in from here leads Home, not to a page (or a plan's checkout) wanted before.
            unset($SESSION->wantsurl);
            // Without this the browser names the page before this one, and the login page
            // sends people back to it: after an administrator logs out on an administration page, the next person to log in
            // in that browser would get it, with "Access denied".
            header("Referrer-Policy: no-referrer");
            redirect(new moodle_url("/login/index.php"));
        }

        local\primary_tab::use_site_course_context($PAGE);
        self::site_admin_path();
        self::own_page_path();

        $navbarlayout = get_config("theme_eadtraining", "navbarlayout");
        $PAGE->add_body_class("theme_eadtraining-layout-{$navbarlayout}");
    }

    /**
     * Pages listed in Site administration that do not set themselves up as its pages (admin_externalpage_setup()): script
     * => their name in the admin tree.
     */
    private const ADMIN_PAGES = [
        '/notes/index.php' => 'manageusersnotes',
        '/admin/tool/lpmigrate/frameworks.php' => 'toollpmigrateframeworks',
        '/payment/gateway/razorpay/upi_payments.php' => 'paygw_razorpay_upipayments',
        '/report/orgreports/index.php' => 'report_orgreports',
        '/report/orgreports/payments.php' => 'report_orgreports_payments',
        '/theme/eadtraining/quickstart/index.php' => 'theme_eadtraining_link2',
        '/theme/eadtraining/report.php' => 'theme_eadtraining_report',
    ];

    /**
     * The path of every Site administration page: Site administration > tab > page (output\navbar), with the tabs and "Back"
     * (layout/drawers.php). Core makes it from the page marked as the current one in the admin tree; this marks it where
     * core does not, and unmarks the same page in the site's navigation (Notes, Badges, Courses...): with both, core joins
     * the two paths and leaves out "Site administration".
     *
     * @return void
     */
    private static function site_admin_path(): void {
        global $CFG, $OUTPUT, $PAGE, $SCRIPT, $SITE;

        if (during_initial_install() || !isloggedin() || isguestuser() || !$PAGE->has_set_url()
                || $PAGE->course->id != SITEID) {
            return;
        }
        $name = self::ADMIN_PAGES[$SCRIPT] ?? null;
        $isnotes = $name === 'manageusersnotes';
        if ($name) {
            // One person's notes, or the reports of one organisation (its category), are not the Site administration page.
            if ($isnotes ? $PAGE->url->get_param('user') : $PAGE->context->contextlevel != CONTEXT_SYSTEM) {
                return;
            }
            require_once($CFG->libdir . '/adminlib.php');
            $section = admin_get_root(false, false)->locate($name);
            if (!$section instanceof \admin_externalpage || !$section->check_access()) {
                return;
            }
            $PAGE->set_context(\context_system::instance());
            $PAGE->set_primary_active_tab(local\primary_tab::ADMIN);
            \navigation_node::require_admin_tree();
        } else if ($PAGE->context->contextlevel != CONTEXT_SYSTEM || !in_array($PAGE->pagelayout, ['admin', 'report'])) {
            return;
        }
        if ($isnotes) {
            // It is made as a page of the site home, with the user's name as its heading.
            $PAGE->set_pagelayout('admin');
            $PAGE->set_title($section->visiblename);
            $PAGE->set_heading($SITE->fullname);
            if (has_capability('moodle/site:config', \context_system::instance())) {
                $PAGE->add_header_action($OUTPUT->render_from_template('core_admin/header_search_input', [
                    'action' => new moodle_url('/admin/search.php'),
                    'query' => '',
                ]));
            }
        }

        $root = $PAGE->settingsnav->find('root', \navigation_node::TYPE_SITE_ADMIN);
        if (!$root) {
            return;
        }
        $node = $name ? $root->find($name, \navigation_node::TYPE_SETTING) : $root->find_active_node();
        $node = $node ?: self::admin_node_of_page($root);
        if (!$node) {
            return;
        }
        $PAGE->navigation->initialise();
        foreach ([$PAGE->navigation, $PAGE->settingsnav] as $tree) {
            while ($active = $tree->find_active_node()) {
                $active->make_inactive();
            }
        }
        $node->make_active();
    }

    /**
     * The page of the admin tree with this page's script: the one whose parameters it has too, or the only one there is.
     *
     * @param \navigation_node $root
     * @return \navigation_node|null
     */
    private static function admin_node_of_page(\navigation_node $root): ?\navigation_node {
        global $PAGE;

        $found = [];
        $nodes = iterator_to_array($root->children, false);
        while ($node = array_shift($nodes)) {
            array_push($nodes, ...iterator_to_array($node->children, false));
            if (!$node->action instanceof moodle_url || !$node->action->compare($PAGE->url, URL_MATCH_BASE)) {
                continue;
            }
            if ($node->action->compare($PAGE->url, URL_MATCH_PARAMS)) {
                return $node;
            }
            $found[] = $node;
        }
        return count($found) === 1 ? $found[0] : null;
    }

    /**
     * The path of this site's own pages that have none: Home > the page they are reached from, if any > the page.
     *
     * @return void
     */
    private static function own_page_path(): void {
        global $PAGE, $SCRIPT;

        $pages = [
            '/local/gcal/index.php' => [['myhome', 'core', '/my/']],
            '/local/lmssub/index.php' => [],
            '/local/lmssub/my.php' => [['subscriptionplans', 'local_lmssub', '/local/lmssub/index.php']],
            '/payment/gateway/razorpay/renew.php' => [['mysubscriptions', 'local_lmssub', '/local/lmssub/my.php']],
            '/theme/eadtraining/courseinfo.php' => [],
            '/theme/eadtraining/help.php' => [],
            '/theme/eadtraining/starred.php' => [],
        ];
        if (!isset($pages[$SCRIPT]) || !$PAGE->has_set_url()) {
            return;
        }
        $PAGE->navbar->ignore_active();
        foreach ($pages[$SCRIPT] as [$string, $component, $address]) {
            $PAGE->navbar->add(get_string($string, $component), new moodle_url($address));
        }
        $PAGE->navbar->add($PAGE->heading);
    }

    /**
     * Replaces core/fetch with js/esm/fetch_fallback.js on every page, whatever the current theme: user preferences
     * (Dashboard course overview filters, drawers...) are saved through the AJAX web services, so they do not depend on
     * the REST router of the web server (see that module).
     *
     * @param before_import_map_config $hook
     * @return void
     */
    public static function before_import_map_config(before_import_map_config $hook): void {
        $hook->add_import(
            '@moodle/lms/core/fetch',
            path: 'public/theme/eadtraining/js/esm/fetch_fallback',
            themable: false,
        );
    }

    /**
     * Highlights the right primary navigation tab on the custom pages of the site (see local\primary_tab).
     *
     * @param primary_extend $hook
     * @return void
     */
    public static function primary_extend(primary_extend $hook): void {
        global $PAGE;
        if (during_initial_install()) {
            return;
        }
        local\primary_tab::apply($PAGE, $hook->get_primaryview());
    }
}
