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
    $field = 'profile_field_' . \local_rolerequest\manager::FIELD;
    if ($mform->elementExists($field) && ($plan = \local_rolerequest\manager::plan_wanted())) {
        // On the way to the payment of a plan: only the roles it is for, not asked when there is one.
        $mform->removeElement($field);
        if (count($plan['choices']) === 1) {
            $mform->addElement('hidden', $field);
            $mform->setConstant($field, $plan['choices'][0]);
        } else {
            $mform->addElement('select', $field, get_string('profilefield', 'local_rolerequest'),
                array_combine($plan['choices'], $plan['choices']));
        }
        $mform->setType($field, PARAM_TEXT);
        $mform->addElement('static', 'local_rolerequest_note', '',
            html_writer::span(get_string('signupplan', 'local_rolerequest', s($plan['roles'])), 'small'));
        return;
    }
    if ($mform->elementExists($field)) {
        $mform->addElement('static', 'local_rolerequest_note', '',
            html_writer::span(get_string('signupnote', 'local_rolerequest'), 'text-muted small'));
    }
}
