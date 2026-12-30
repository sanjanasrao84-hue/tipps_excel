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
 * Callbacks.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Signup form: explains under "I am signing up as" that Practitioner, Psychologist, Faculty and Admin need an admin's approval.
 * (Called after the profile fields are added, so the note comes right after the field.)
 *
 * @param MoodleQuickForm $mform
 * @return void
 */
function local_rolerequest_extend_signup_form($mform) {
    if ($mform->elementExists('profile_field_' . \local_rolerequest\manager::FIELD)) {
        $mform->addElement('static', 'local_rolerequest_note', '',
            html_writer::span(get_string('signupnote', 'local_rolerequest'), 'text-muted small'));
    }
}
