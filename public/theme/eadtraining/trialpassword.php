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
 * The link of the trial signup email: choose a password, which confirms the account and logs in
 * (see theme_eadtraining\local\trial_signup).
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use theme_eadtraining\form\trial_password_form;
use theme_eadtraining\local\trial_signup;

require_once(__DIR__ . "/../../config.php");

$userid = optional_param("u", 0, PARAM_INT);
$token = optional_param("t", "", PARAM_ALPHANUM);

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url("/theme/eadtraining/trialpassword.php"));
$PAGE->set_pagelayout("login");
$PAGE->set_title(get_string("trial_setpassword_title", "theme_eadtraining"));
$PAGE->set_heading(format_string($SITE->fullname));

if (isloggedin() && !isguestuser()) {
    redirect(new moodle_url("/"));
}

$user = trial_signup::user_for_link($userid, $token);
if (!$user) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string("trial_setpassword_title", "theme_eadtraining"));
    echo $OUTPUT->notification(get_string("trial_linkinvalid", "theme_eadtraining",
        (new moodle_url("/login/index.php", ["tlopen" => "signup"]))->out(false)), "error", false);
    echo $OUTPUT->footer();
    exit;
}

$form = new trial_password_form(null, ["user" => $user]);
$form->set_data(["u" => $userid, "t" => $token]);

if ($data = $form->get_data()) {
    trial_signup::set_password($user, $data->password);
    $user = get_complete_user_data("id", $user->id);
    complete_user_login($user);
    redirect(trial_signup::next_page($user), get_string("trial_welcome", "theme_eadtraining", fullname($user)), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string("trial_setpassword_title", "theme_eadtraining"));
echo html_writer::tag("p", get_string("trial_setpassword_intro", "theme_eadtraining", s(fullname($user))));
$form->display();
echo $OUTPUT->footer();
