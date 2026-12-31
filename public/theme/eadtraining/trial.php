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
 * Receives the tipps site's "Start Free Trial" form (layout/login.php): creates the account and emails the set-password
 * link (see theme_eadtraining\local\trial_signup).
 *
 * The form posts here with fetch (ajax=1) and gets JSON back: {ok: true} or {ok: false, errors: {field: message}}.
 * Without JavaScript the browser posts normally and is sent back to the landing page with a message.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use theme_eadtraining\local\trial_signup;

require_once(__DIR__ . "/../../config.php");

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url("/theme/eadtraining/trial.php"));

$ajax = optional_param("ajax", 0, PARAM_BOOL);
$back = new moodle_url("/login/index.php");

/**
 * Sends the answer as JSON (fetch) or as a redirect to the landing page.
 *
 * @param array $errors field => message; empty on success
 * @return void
 */
function theme_eadtraining_trial_answer(array $errors): void {
    global $ajax, $back;
    $sent = get_string(trial_signup::plan_wanted() ? "trial_plansent" : "trial_sent", "theme_eadtraining");
    if ($ajax) {
        @header("Content-Type: application/json; charset=utf-8");
        echo json_encode($errors
            ? ["ok" => false, "errors" => $errors]
            : ["ok" => true, "message" => $sent]);
        exit;
    }
    if ($errors) {
        redirect(new moodle_url($back, ["tlopen" => "signup"]), reset($errors), null,
            \core\output\notification::NOTIFY_ERROR);
    }
    redirect($back, $sent, null, \core\output\notification::NOTIFY_SUCCESS);
}

if (!trial_signup::enabled() || isloggedin() && !isguestuser()) {
    if ($ajax) {
        theme_eadtraining_trial_answer(["form" => get_string("trial_unavailable", "theme_eadtraining")]);
    }
    redirect($back);
}
if (!confirm_sesskey()) {
    theme_eadtraining_trial_answer(["form" => get_string("trial_sessionexpired", "theme_eadtraining")]);
}

$errors = trial_signup::signup(
    optional_param("fullname", "", PARAM_TEXT),
    optional_param("email", "", PARAM_RAW_TRIMMED),
    optional_param("profession", "", PARAM_TEXT)
);
theme_eadtraining_trial_answer($errors);
