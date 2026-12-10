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
            $templatecontext["tlcourses"][] = \theme_eadtraining\output\course_card::export($course);
        }
    }
    $templatecontext["hastlcourses"] = !empty($templatecontext["tlcourses"]);

    // Same colours as the pages after login and the front page: the colour theme the admin picked (palettes), as CSS
    // variables.
    $palettevars = [];
    foreach (\theme_eadtraining\local\palettes::active() as $name => $value) {
        if (is_string($value) && preg_match('/^#[A-Fa-f0-9]{3,8}$/', $value)) {
            $palettevars[] = "--tl-p-{$name}: {$value}";
        }
    }
    $templatecontext["palettestyle"] = implode("; ", $palettevars);

    // On the login page, put the real signup form in the "Create account" dialog. It posts to
    // signup.php, which validates and creates the account. Only when signup.php would show the
    // form straight away: if it first asks for age/location or policy consent, the button goes
    // to signup.php instead (where the dialog opens on its own).
    if ($pagetype === "login-index" && $authplugin && !isloggedin()) {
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

    echo $OUTPUT->render_from_template("theme_eadtraining/login_tealglass", $templatecontext);
    return;
}

echo $OUTPUT->render_from_template("theme_eadtraining/login", $templatecontext);
