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
 * Saves the colour theme a user picks on their profile (Colour theme section, see
 * theme_eadtraining\output\core_user\myprofile_renderer), then goes back there. Every colour theme is in the
 * stylesheet, so the choice is applied with <html data-colortheme> (classes/hook_callbacks.php).
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use theme_eadtraining\local\palettes;

require_once(__DIR__ . "/../../config.php");

require_login(null, false);
if (isguestuser()) {
    redirect(get_login_url());
}

$back = new moodle_url("/user/profile.php", [], "pf-colours");
$apply = optional_param("colortheme", null, PARAM_ALPHANUMEXT);
if ($apply === null || !palettes::users_can_choose()) {
    redirect($back);
}
require_sesskey();

if ($apply === "site") {
    unset_user_preference(palettes::USERPREF);
    $message = get_string("mycolortheme_site_applied", "theme_eadtraining");
} else if (in_array($apply, palettes::USER_CHOICES, true) && isset(palettes::all()[$apply]) && palettes::can_set_site()) {
    // A site administrator sets the colour theme of the whole site (landing and login page included); they then
    // see it as everyone does, so no personal choice of theirs is kept.
    palettes::apply_site($apply);
    unset_user_preference(palettes::USERPREF);
    $message = get_string("colortheme_applied", "theme_eadtraining", get_string("colortheme_{$apply}", "theme_eadtraining"));
} else if (in_array($apply, palettes::USER_CHOICES, true) && isset(palettes::all()[$apply])) {
    set_user_preference(palettes::USERPREF, $apply);
    $message = get_string("mycolortheme_applied", "theme_eadtraining", get_string("colortheme_{$apply}", "theme_eadtraining"));
} else {
    throw new moodle_exception("invalidparameter", "debug");
}
redirect($back, $message, null, \core\output\notification::NOTIFY_SUCCESS);
