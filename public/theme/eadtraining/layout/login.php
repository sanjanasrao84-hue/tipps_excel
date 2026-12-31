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
 * A login page layout for the boost theme.
 *
 * @package   theme_eadtraining
 * @copyright 2025 Eduardo Kraus {@link https://eduardokraus.com}
 * @copyright based on work by 2016 Damyon Wiese
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\language_menu;

defined('MOODLE_INTERNAL') || die;

$bodyattributes = $OUTPUT->body_attributes();

$loginthemename = theme_eadtraining_default("logintheme", "dark-elegante", '/^[A-Za-z0-9-]+$/');
$loginbackgroundimageurl = theme_eadtraining_setting_file_url("loginbackgroundimage");
if (!$loginbackgroundimageurl) {
    $loginbackgroundimageurl = $OUTPUT->image_url("login/{$loginthemename}", "theme_eadtraining")->out(false);
}

$templatecontext = [
    "sitename" => format_string($SITE->shortname, true, ["context" => context_course::instance(SITEID), "escape" => false]),
    "output" => $OUTPUT,
    "bodyattributes" => $bodyattributes,
    "login_theme" => $loginthemename,
    "footer_show_copywriter" => get_config("theme_eadtraining", "footer_show_copywriter"),
    "footer_copywriter_text" => \theme_eadtraining\output\footer_renderer::get_copywriter_text(),
    "languagemenu" => (new language_menu($PAGE))->export_for_action_menu($OUTPUT),
    "loginbackgroundimageurl" => $loginbackgroundimageurl,
];

// The "teal-glass" skin is a full landing-page layout with its own template.
if ($loginthemename === "teal-glass") {
    require_once("{$CFG->libdir}/authlib.php");
    $authplugin = signup_is_enabled();
    $templatecontext["cansignup"] = $authplugin !== false;
    $templatecontext["loginurl"] = (new moodle_url("/login/index.php", ["tlopen" => "login"]))->out(false);
    $templatecontext["signupurl"] = (new moodle_url("/login/signup.php"))->out(false);

    // The login page and the signup page are landing pages: their form opens in a dialog
    // from the "Log in" / "Create account" buttons. Other pages that use this layout
    // (forgot password, confirm, change password...) show their content in the hero card.
    $pagetype = $PAGE->pagetype;
    $templatecontext["islanding"] = in_array($pagetype, ["login-index", "login-signup"]);
    $templatecontext["haslogindialog"] = $pagetype === "login-index";
    $templatecontext["signupdialogismain"] = $pagetype === "login-signup";
    $templatecontext["signupformhtml"] = "";

    // Landing pages list the site's courses (a tenant's database holds only its own) as cards under the hero.
    $templatecontext["tlcourses"] = [];
    if ($templatecontext["islanding"]) {
        require_once("{$CFG->dirroot}/course/lib.php");
        $courses = core_course_category::top()->get_courses([
            "recursive" => true,
            "summary" => true,
            "sort" => ["id" => 1],
        ]);
        foreach ($courses as $course) {
            // The same page for everyone, so without the hidden courses an admin would also get.
            if (!$course->visible) {
                continue;
            }
            $templatecontext["tlcourses"][] = \theme_eadtraining\output\course_card::export($course);
        }
    }
    $templatecontext["hastlcourses"] = !empty($templatecontext["tlcourses"]);
    // One group without a heading, until they are put by level (below).
    $templatecontext["tlgroups"] = [["level" => null, "tlcourses" => $templatecontext["tlcourses"]]];

    // The colour theme the admin picked, in its dark shades and with a page background of the same colour (only here:
    // the pages after login have its light ones), as CSS variables.
    $palettevars = [];
    foreach (\theme_eadtraining\local\palettes::landing() as $name => $value) {
        if (is_string($value) && preg_match('/^#[A-Fa-f0-9]{3,8}$/', $value)) {
            $palettevars[] = "--tl-p-{$name}: {$value}";
        }
    }
    $templatecontext["palettestyle"] = implode("; ", $palettevars);

    // On the login page, put the real signup form in the "Create account" dialog. It posts to
    // signup.php, which validates and creates the account. Only when signup.php would show the
    // form straight away: if it first asks for age/location or policy consent, the button goes
    // to signup.php instead (where the dialog opens on its own).
    // TIPPS: the "Start Free Trial" form instead (full name, email, profession; trial.php), whatever would gate
    // the standard form. signup.php itself sends tipps here (hook_callbacks::before_http_headers).
    $templatecontext["trialform"] = false;
    // On the way to the payment of a plan: "Create account" names the plan and its role instead of the free trial.
    $templatecontext["wantedplan"] = $pagetype === "login-index" && !isloggedin()
        ? \theme_eadtraining\local\trial_signup::plan_wanted() ?? false : false;
    if ($pagetype === "login-index" && $authplugin && !isloggedin() && \theme_eadtraining\local\trial_signup::enabled()) {
        $templatecontext["trialform"] = [
            "actionurl" => (new moodle_url("/theme/eadtraining/trial.php"))->out(false),
            "sesskey" => sesskey(),
            "professions" => array_map(
                fn($p, $i) => ["value" => $p, "selected" => $i === 0],
                $templatecontext["wantedplan"]["professions"] ?? \theme_eadtraining\local\trial_signup::PROFESSIONS,
                array_keys($templatecontext["wantedplan"]["professions"] ?? \theme_eadtraining\local\trial_signup::PROFESSIONS)
            ),
        ];
    } else if ($pagetype === "login-index" && $authplugin && !isloggedin()) {
        // An auth plugin with its own signup form keeps it on signup.php.
        $ownform = (new ReflectionMethod($authplugin, "signup_form"))->getDeclaringClass()->getName() !== "auth_plugin_base";
        $gated = $ownform || \core_auth\digital_consent::is_age_digital_consent_verification_enabled();
        foreach (get_plugins_with_function("pre_signup_requests") as $type => $plugins) {
            foreach (array_keys($plugins) as $name) {
                if ("{$type}_{$name}" !== "tool_policy") {
                    $gated = true;
                } else if (($CFG->sitepolicyhandler ?? "") === "tool_policy") {
                    $gated = true;
                }
            }
        }
        if (!$gated) {
            require_once("{$CFG->dirroot}/login/signup_form.php");
            $signupform = new login_signup_form(
                new moodle_url("/login/signup.php"), null, "post", "", ["autocomplete" => "on"]
            );
            $templatecontext["signupformhtml"] = $signupform->render();
        }
    }

    // The TIPPS Excel header and hero (section model "tipps-hero") and the sections under
    // it ("tipps-stage", "tipps-pillars", the plans) replace the navbar and the hero of the landing page; the faculty,
    // students and FAQ ("tipps-faculty", "tipps-students", "tipps-faq") come near its end. Every site has this
    // page with its own courses, plans, people and texts; the admin manages it in landingfaculty.php and the pages next to it.
    // The other pages of this layout (forgot password...) get its header and footer, with their content in between.
    $templatecontext["tippshero"] = $templatecontext["tippsend"] = $templatecontext["tippsverify"] = $templatecontext["tippsfooter"] = "";
    if ($pagetype === "login-forgot_password") {
        $templatecontext["contenttitle"] = get_string("passwordforgotten");
    }
    // Someone who is logged in (an admin checking the page) sees it as visitors do: its styles go by this class.
    if (isloggedin()) {
        $templatecontext["bodyattributes"] = str_replace('class="', 'class="notloggedin ', $templatecontext["bodyattributes"]);
    }
    // The courses by the level the admin gave them (courselevels.php).
    try {
        $templatecontext["tlgroups"] = \theme_eadtraining\local\course_levels::group($templatecontext["tlcourses"]);
        // Without the courses the admin took off the page, for the updates too.
        $templatecontext["tlcourses"] = array_merge(...array_column($templatecontext["tlgroups"], "tlcourses"));
        $templatecontext["hastlcourses"] = !empty($templatecontext["tlcourses"]);
    } catch (\Throwable $e) {
        debugging("Landing page course levels: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    $modeldir = "{$CFG->dirroot}/theme/eadtraining/_editor/model";
    $stringlang = [];
    require("{$modeldir}/_assets/lang/en.php");
    // The headings and texts the admin changed (landingfaculty.php).
    try {
        $landingtexts = \theme_eadtraining\local\landing_texts::for_page();
        $stringlang = array_merge(\theme_eadtraining\local\landing_texts::model_texts(), $landingtexts);
        $templatecontext["tltexts"] = $landingtexts;
    } catch (\Throwable $e) {
        debugging("Landing page texts: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    // The sections the admin hid, and the ones the admin added, by the section they follow (landingfaculty.php).
    $hidden = $added = [];
    try {
        // First, so that nothing below can bring a hidden section back.
        $hidden = \theme_eadtraining\local\landing_sections::hidden();
        foreach (\theme_eadtraining\local\landing_sections::export() as $key => $items) {
            $added[$key] = "";
            foreach ($items as $item) {
                $added[$key] .= $OUTPUT->render_from_template("theme_eadtraining/landing_section", $item);
            }
        }
    } catch (\Throwable $e) {
        debugging("Landing page sections: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    // Video academy, clinical guidelines, psychotherapy hub and exam manuals: cards the admin manages (landingfaculty.php). Each is a part
    // of the landing page or a page of its own: this page with ?tlpage=guides, which has the header, that section and the
    // footer only. So are the updates, with more of them than in their tab (?tlpage=updates).
    $landingurl = "{$CFG->wwwroot}/login/index.php";
    $tlpage = "";
    $cards = $cardurls = [];
    $hasupdates = false;
    try {
        $hasupdates = \theme_eadtraining\local\landing_tabs::is_shown("updates", $hidden);
        $asked = $templatecontext["islanding"] ? optional_param("tlpage", "", PARAM_ALPHA) : "";
        foreach (array_keys(\theme_eadtraining\local\landing_cards::SECTIONS) as $key) {
            $context = isset($hidden[$key]) ? null : \theme_eadtraining\local\landing_cards::export($key, $stringlang);
            $separate = \theme_eadtraining\local\landing_cards::is_separate($key);
            if ($key === "guides" && !$context) {
                // None yet, or hidden: a page that says they are coming soon, instead of a search without results.
                $context = \theme_eadtraining\local\landing_cards::coming_soon($key, $stringlang);
                $separate = true;
            }
            // No part of the landing page without videos, or with only courses to show when its course list is hidden.
            if (!$context || (!$context["hascards"] && !$separate && ($key === "videos" || isset($hidden["courses"])))) {
                continue;
            }
            if (!$separate) {
                $cards[$key] = $context;
                $cardurls[$key] = "#tipps-{$key}";
                continue;
            }
            $cardurls[$key] = \theme_eadtraining\local\landing_cards::page_url($key);
            if ($asked === $key) {
                $tlpage = $key;
                $pagecontext = $context;
            }
        }
        if ($asked === "updates" && $hasupdates) {
            $tlpage = $asked;
        }
        if ($tlpage !== "") {
            $cards = $tlpage === "updates" ? [] : [$tlpage => $pagecontext];
            $cardurls = array_map(fn($url) => $url[0] === "#" ? $landingurl . $url : $url, $cardurls);
            $hidden = array_fill_keys(array_diff(\theme_eadtraining\local\landing_sections::SECTIONS, [$tlpage]), true)
                + $hidden;
            $added = [];
            $PAGE->set_title($tlpage === "updates" ? $stringlang["tipps_pillars_updates_tab"]
                : \theme_eadtraining\local\landing_sections::name($tlpage));
        }
    } catch (\Throwable $e) {
        debugging("Landing page cards: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    if (!$templatecontext["islanding"]) {
        // Only the header and the footer, as on the separate pages.
        $tlpage = "content";
        $cards = $added = [];
        $cardurls = array_map(fn($url) => $url[0] === "#" ? $landingurl . $url : $url, $cardurls);
        $hidden = array_fill_keys(\theme_eadtraining\local\landing_sections::SECTIONS, true);
    }
    // For the sections that are in the template itself.
    $templatecontext["tlhidden"] = $hidden;
    $templatecontext["tladded"] = $added;

    // TIPPS: View Subscription Plans in the top banner goes to the plans on this page (below, once they are read). While there
    // are none to sell it says that they are coming soon, in a dialog (#tl-dialog-plans).
    $templatecontext["planssoon"] = $templatecontext["islanding"] && \theme_eadtraining\local\landing_texts::is_tipps();

    $sections = ["tippshero" => "", "tippsend" => ""];
    $templatecontext["tippscss"] = [];
    if ($added) {
        $templatecontext["tippscss"][] = "{$CFG->wwwroot}/theme/eadtraining/_editor/model/tipps-custom/style.css?v=" .
            filemtime("{$modeldir}/tipps-custom/style.css");
    }
    $models = ["tipps-hero" => "banner", "tipps-stage" => "stage", "tipps-pillars" => "pillars", "tipps-faculty" => "faculty",
        "tipps-students" => "students", "tipps-faq" => "faq"];
    foreach ($models as $model => $key) {
        $place = in_array($model, ["tipps-faculty", "tipps-students", "tipps-faq"]) ? "tippsend" : "tippshero";
        $html = file_get_contents("{$modeldir}/{$model}/editor.html");
        if ($model === "tipps-hero" && $tlpage !== "") {
            // Only the header.
            $html = preg_replace('~<div class="tipps-hero__inner">.*(?=</section>)~s', "", $html);
        }
        if ($model === "tipps-hero" && !array_filter($stringlang, fn($text, $key) => $text !== "\u{E000}"
                && preg_match('/^tipps_hero_(?:work|video|guide|ai)_/', $key), ARRAY_FILTER_USE_BOTH)) {
            // Every text of the preview card is hidden (landing_texts::HIDDEN): no empty card either.
            $html = preg_replace('~<div class="tipps-work">.*(?=</div>\s*</section>)~s', "", $html);
        }
        if ($model === "tipps-stage" && !\theme_eadtraining\local\landing_texts::is_tipps()) {
            $html = str_replace(['aria-hidden="true">PG<', 'aria-hidden="true">MD<', 'aria-hidden="true">Ψ<'],
                ['aria-hidden="true">1<', 'aria-hidden="true">2<', 'aria-hidden="true">3<'], $html);
        }
        if ($model === "tipps-hero" && $templatecontext["planssoon"]) {
            $html = str_replace('href="/local/lmssub/index.php" data-tl-loginnext',
                'href="/local/lmssub/index.php" data-tl-open="plans" aria-haspopup="dialog"', $html);
            // Explore Free Samples: the video academy ($fixlinks below).
            $html = str_replace('<a class="tipps-btn tipps-btn--red" href="/course/index.php">',
                '<a class="tipps-btn tipps-btn--red" href="#tipps-videos">', $html);
        }
        if ($model === "tipps-stage" && \theme_eadtraining\local\landing_texts::is_tipps()) {
            // Explore PG Track, Open Guidelines and Explore Psychotherapy Hub: the pages of these sections ($fixlinks below).
            foreach (["pg" => "videos", "md" => "guides", "psy" => "therapyhub"] as $stage => $goto) {
                $html = preg_replace("~data-courses=\"tipps-courses-{$stage}\" href=\"[^\"]*\"~", "href=\"#tipps-{$goto}\"", $html);
            }
        }
        if ($model === "tipps-pillars") {
            // Even when the section is hidden: its tabs may have been moved to another one.
            try {
                $html = \theme_eadtraining\local\landing_tabs::prepare($html, $hidden);
            } catch (\Throwable $e) {
                debugging("Landing page tabs: " . $e->getMessage(), DEBUG_DEVELOPER);
                $html = isset($hidden[$key]) ? "" : $html;
            }
        } else if (isset($hidden[$key])) {
            $html = "";
        }
        // The added sections come in last, so that nothing below changes their texts.
        $sections[$place] .= "{$html}<!-- tipps-after-{$key} -->";
        if ($key === "pillars") {
            $sections[$place] .= "<!-- tipps-cards -->";
        }
        $templatecontext["tippscss"][] = "{$CFG->wwwroot}/theme/eadtraining/_editor/model/{$model}/style.css?v=" .
            filemtime("{$modeldir}/{$model}/style.css");
    }
    foreach ($sections as $place => $html) {
        $html = preg_replace_callback('/lang::(\w+)/', function ($match) use ($stringlang) {
            return s($stringlang[$match[1]] ?? "");
        }, $html);
        // The courses are further down this same page.
        if (!isset($hidden["courses"])) {
            $html = str_replace('href="/course/index.php"', 'href="#tl-courses"', $html);
        }
        if (!$templatecontext["cansignup"]) {
            $html = preg_replace('/<a class="tipps-header__trial".*?<\/a>/s', "", $html);
        }
        $templatecontext[$place] = \theme_eadtraining\link_map::fix_html($html);
    }
    $templatecontext["tippsverify"] = $stringlang["tipps_verify"];

    // The courses of each role card, shown by its button (on the TIPPS sites it opens a page instead). With the course list hidden there are no courses on this page:
    // the button is the link of the markup, to the course search.
    $stagehtml = "";
    try {
        if (!isset($hidden["stage"]) && !isset($hidden["courses"]) && !\theme_eadtraining\local\landing_texts::is_tipps()) {
            $stagehtml = $OUTPUT->render_from_template("theme_eadtraining/landing_stagecourses", [
                "stages" => \theme_eadtraining\local\course_levels::by_stage($templatecontext["tlgroups"]),
                "none" => $stringlang["tipps_stage_none"],
            ]);
        }
    } catch (\Throwable $e) {
        debugging("Landing page role cards: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    $templatecontext["tippshero"] = str_replace("<!-- tipps-stage-courses -->", $stagehtml, $templatecontext["tippshero"]);

    // "Recent Updates" tab: the editorial feed.
    $updateshtml = "";
    try {
        if (str_contains($templatecontext["tippshero"], "<!-- tipps-updates -->")) {
            $updateshtml = $OUTPUT->render_from_template("theme_eadtraining/landing_updates",
                \theme_eadtraining\local\landing_updates::export($stringlang));
        }
    } catch (\Throwable $e) {
        debugging("Landing page updates: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    $templatecontext["tippshero"] = str_replace("<!-- tipps-updates -->", $updateshtml, $templatecontext["tippshero"]);

    // The sections made of cards.
    $cardshtml = "";
    try {
        foreach (array_keys(\theme_eadtraining\local\landing_cards::SECTIONS) as $key) {
            if (isset($cards[$key])) {
                // The courses of the level the admin chose for it. The guidelines can go by all courses; the courses
                // themselves are not on a landing page whose course list is hidden.
                $level = \theme_eadtraining\local\landing_cards::level($key);
                $listed = [];
                foreach ($templatecontext["tlgroups"] as $group) {
                    if ($level ? ($group["level"]["id"] ?? 0) === $level : $key === "guides") {
                        $listed = array_merge($listed, $group["tlcourses"]);
                    }
                }
                // On the TIPPS sites a section that goes by its own level is for the role of that level: also the courses
                // the plans on sale give this role in.
                $forrole = $level && $level === (\theme_eadtraining\local\landing_cards::LEVELS[$key] ?? 0)
                    && \theme_eadtraining\local\landing_texts::is_tipps();
                $all = array_merge(...array_column($templatecontext["tlgroups"], "tlcourses"));
                if ($key === "guides") {
                    if ($forrole) {
                        // Open Guidelines, on the card of the practising: the guidelines of the Practitioner role's courses.
                        $listed = \theme_eadtraining\local\landing_rolecourses::courses("practitioner", $listed, $all);
                    }
                    $cards[$key] = \theme_eadtraining\local\landing_cards::by_course($cards[$key], $listed);
                }
                if ($key === "therapyhub" && $forrole) {
                    // The hub of the Psychologist role: its courses with their details.
                    $listed = \theme_eadtraining\local\landing_rolecourses::export("psychologist", $listed, $all);
                    $cards[$key]["detailed"] = true;
                }
                $cards[$key]["tlcourses"] = $tlpage === "" && isset($hidden["courses"]) ? [] : $listed;
                $cards[$key]["hascourses"] = (bool) $cards[$key]["tlcourses"];
                $cardshtml .= $OUTPUT->render_from_template("theme_eadtraining/landing_{$key}", $cards[$key]);
            }
            $cardshtml .= "<!-- tipps-after-{$key} -->";
        }
        if ($tlpage === "updates") {
            $cardshtml = $OUTPUT->render_from_template("theme_eadtraining/landing_updatespage",
                \theme_eadtraining\local\landing_updates::export($stringlang, true));
        }
        $templatecontext["tippscss"][] = "{$CFG->wwwroot}/theme/eadtraining/_editor/model/tipps-cards/style.css?v=" .
            filemtime("{$modeldir}/tipps-cards/style.css");
    } catch (\Throwable $e) {
        debugging("Landing page cards: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    $templatecontext["tippshero"] = str_replace("<!-- tipps-cards -->", $cardshtml, $templatecontext["tippshero"]);

    // The faculty the admin picked (landingfaculty.php).
    $facultyhtml = "";
    try {
        $landingfaculty = isset($hidden["faculty"]) ? null : \theme_eadtraining\local\landing_faculty::export($stringlang);
        if ($landingfaculty) {
            $facultyhtml = $OUTPUT->render_from_template("theme_eadtraining/landing_faculty", $landingfaculty);
        }
    } catch (\Throwable $e) {
        debugging("Landing page faculty: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    if ($facultyhtml === "") {
        // Nobody to show: no empty section either.
        $templatecontext["tippsend"] = preg_replace('/<section class="tipps-faculty".*?<\/section>/s', "",
            $templatecontext["tippsend"]);
    }
    $templatecontext["tippsend"] = str_replace("<!-- tipps-faculty -->", $facultyhtml, $templatecontext["tippsend"]);

    // The students the admin picked (landingstudents.php).
    $studentshtml = "";
    try {
        $landingstudents = isset($hidden["students"]) ? null : \theme_eadtraining\local\landing_students::export($stringlang);
        if ($landingstudents) {
            $studentshtml = $OUTPUT->render_from_template("theme_eadtraining/landing_students", $landingstudents);
        }
    } catch (\Throwable $e) {
        debugging("Landing page students: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    $templatecontext["tippsend"] = str_replace("<!-- tipps-students -->", $studentshtml, $templatecontext["tippsend"]);

    // The frequently asked questions (landingfaculty.php).
    $faqhtml = "";
    try {
        $landingfaq = isset($hidden["faq"]) ? null : \theme_eadtraining\local\landing_faq::export($stringlang);
        if ($landingfaq) {
            $faqhtml = $OUTPUT->render_from_template("theme_eadtraining/landing_faq", $landingfaq);
        }
    } catch (\Throwable $e) {
        debugging("Landing page questions: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    $templatecontext["tippsend"] = str_replace("<!-- tipps-faq -->", $faqhtml, $templatecontext["tippsend"]);

    // The subscription plans, as the admin set them. Logging in must work even when they cannot be read.
    try {
        $landingplans = isset($hidden["plans"]) ? null : \theme_eadtraining\local\landing_plans::export($stringlang);
        if ($landingplans) {
            $templatecontext["tippshero"] .= $OUTPUT->render_from_template("theme_eadtraining/landing_plans", $landingplans);
            $templatecontext["tippscss"][] = "{$CFG->wwwroot}/theme/eadtraining/_editor/model/tipps-plans/style.css?v=" .
                filemtime("{$modeldir}/tipps-plans/style.css");
        }
    } catch (\Throwable $e) {
        debugging("Landing page plans: " . $e->getMessage(), DEBUG_DEVELOPER);
    }

    // The sub-sections: every tab in the section the admin chose for it (landingfaculty.php). Those of the courses, the
    // features and the steps are put in by the template.
    $blocks = [];
    try {
        [$html, $blocks] = \theme_eadtraining\local\landing_tabs::arrange($templatecontext["tippshero"], $hidden, $stringlang);
        $maintabs = $blocks[\theme_eadtraining\local\landing_tabs::MAIN] ?? ["tabs" => []];
        $blocks = array_map(fn($block) => $OUTPUT->render_from_template("theme_eadtraining/landing_tabsblock", $block), $blocks);
        $templatecontext["tippshero"] = str_replace(["<!-- tipps-tabs -->", "<!-- tipps-tabpanels -->"], [
            $OUTPUT->render_from_template("theme_eadtraining/landing_tabs", $maintabs),
            $OUTPUT->render_from_template("theme_eadtraining/landing_tabpanels", $maintabs),
        ], $html);
        $templatecontext["tltabs"] = $blocks;
    } catch (\Throwable $e) {
        debugging("Landing page tabs: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    $puttabs = fn($html) => preg_replace_callback('/<!-- tipps-tabs-in-(\w+) -->/', fn($match) => $blocks[$match[1]] ?? "", $html);
    $added = array_map($puttabs, $added);
    $templatecontext["tladded"] = $added;
    foreach (["tippshero", "tippsend"] as $place) {
        $templatecontext[$place] = $puttabs($templatecontext[$place]);
    }

    // The sections the admin added. Those after the courses, the features and the steps are put in by the template.
    $templatecontext["tippshero"] .= "<!-- tipps-after-plans -->";
    foreach (["tippshero", "tippsend"] as $place) {
        $templatecontext[$place] = preg_replace_callback('/<!-- tipps-after-(\w+) -->/',
            fn($match) => $added[$match[1]] ?? "", $templatecontext[$place]);
    }
    $page = $templatecontext["tippshero"] . $templatecontext["tippsend"];
    foreach (["courses", "features", "how"] as $key) {
        $page .= (isset($hidden[$key]) ? "" : $blocks[$key] ?? "") . ($added[$key] ?? "");
    }
    // The Updates link of the menu opens their page; there is none when the admin hid them.
    if ($hasupdates) {
        $cardurls["updates"] = \theme_eadtraining\local\landing_cards::page_url("updates");
        $current = $tlpage === "updates" ? ' aria-current="page"' : "";
        $templatecontext["tippshero"] = str_replace('<a href="#tipps-updates">', "<a href=\"{$cardurls["updates"]}\"{$current}>",
            $templatecontext["tippshero"]);
    } else {
        $templatecontext["tippshero"] = preg_replace('/<a href="#tipps-updates">.*?<\/a>/s', "", $templatecontext["tippshero"]);
    }
    // The menu goes to the sections made of cards, wherever they are, and otherwise searches the courses, as in the markup.
    $searches = ["videos" => "video", "guides" => "guidelines", "therapyhub" => "psychotherapy", "manuals" => "exam"];
    foreach (array_intersect_key($searches, $cardurls) as $key => $search) {
        $current = $key === $tlpage ? ' aria-current="page"' : "";
        $templatecontext["tippshero"] = preg_replace("~<a href=\"[^\"]*/course/search\.php\?search={$search}\">~",
            "<a href=\"{$cardurls[$key]}\"{$current}>", $templatecontext["tippshero"], 1);
    }
    // View Subscription Plans in the top banner: the plans on this page, instead of the coming soon dialog.
    if ($templatecontext["planssoon"] && str_contains($page, 'id="tipps-plans"')) {
        $templatecontext["planssoon"] = false;
        $templatecontext["tippshero"] = preg_replace('~href="[^"]*" data-tl-open="plans" aria-haspopup="dialog"~',
            'href="#tipps-plans"', $templatecontext["tippshero"]);
    }
    // So do the buttons that go to them (#tipps-guides). Without plans on this page, those to the plans open the plans page.
    $links = array_map(fn($search) => "{$CFG->wwwroot}/course/search.php?search={$search}", $searches);
    $links = $cardurls + $links;
    if (!str_contains($page, 'id="tipps-plans"')) {
        $links["plans"] = "{$CFG->wwwroot}/local/lmssub/index.php";
    }
    $fixlinks = fn($html) => preg_replace_callback('/href="#tipps-(\w+)"/',
        fn($match) => isset($links[$match[1]]) ? "href=\"{$links[$match[1]]}\"" : $match[0], $html);
    $templatecontext["tippshero"] = $fixlinks($templatecontext["tippshero"]);
    $templatecontext["tippsend"] = $fixlinks($templatecontext["tippsend"]);
    $templatecontext["tltabs"] = array_map($fixlinks, $templatecontext["tltabs"] ?? []);
    $templatecontext["tladded"] = array_map($fixlinks, $templatecontext["tladded"]);
    // The footer, which has the certificate link among its own. It follows the same rules: its links to parts of the landing
    // page lead there from the separate pages, and the one to the updates goes when they are hidden.
    try {
        $footer = $OUTPUT->render_from_template("theme_eadtraining/landing_footer",
            \theme_eadtraining\local\landing_footer::export($stringlang));
        if (!$hasupdates) {
            $footer = preg_replace('~<li><a href="#tipps-updates">.*?</a></li>~s', "", $footer);
        }
        $footer = $fixlinks($footer);
        if ($tlpage !== "") {
            $footer = str_replace('href="#', "href=\"{$landingurl}#", $footer);
        }
        $templatecontext["tippscss"][] = "{$CFG->wwwroot}/theme/eadtraining/_editor/model/tipps-footer/style.css?v=" .
            filemtime("{$modeldir}/tipps-footer/style.css");
        $templatecontext["tippsfooter"] = $footer;
        $templatecontext["tippsverify"] = "";
    } catch (\Throwable $e) {
        debugging("Landing page footer: " . $e->getMessage(), DEBUG_DEVELOPER);
    }
    // The TIPPS Excel logo belongs to the tipps site. Every other site has its own logo, or its name.
    if (!\theme_eadtraining\local\landing_texts::is_tipps()) {
        $logourl = $OUTPUT->get_logo_url();
        $logo = $logourl ? '<img class="tipps-logo__image" src="' . s($logourl->out(false)) . '" alt="">'
            : '<span class="tl-brand-mark" aria-hidden="true"><svg width="20" height="20"><use href="#tl-i-cap"/></svg></span>' .
                '<span class="tipps-logo__name">' . s($templatecontext["sitename"]) . "</span>";
        foreach (["tippshero", "tippsfooter"] as $place) {
            $html = preg_replace_callback('~(<a class="tipps-logo"[^>]*>).*?</a>~s',
                fn($match) => $match[1] . $logo . "</a>", $templatecontext[$place]);
            $templatecontext[$place] = str_replace('aria-label="TIPPS Excel"',
                'aria-label="' . s($templatecontext["sitename"]) . '"', $html);
        }
    }
    // Not empty even with every section hidden: the template would show the standard last section.
    $templatecontext["tippsend"] .= "<!-- end -->";

    $page = $OUTPUT->render_from_template("theme_eadtraining/login_tealglass", $templatecontext);
    if (!empty($templatecontext["tltexts"])) {
        // The headings and texts the admin hid (landingfaculty.php).
        $page = \theme_eadtraining\local\landing_texts::remove_hidden($page);
    }
    echo $page;
    return;
}

echo $OUTPUT->render_from_template("theme_eadtraining/login", $templatecontext);
