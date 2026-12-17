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

namespace theme_eadtraining\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Choose a password, from the link of the trial signup email (trialpassword.php).
 *
 * Custom data: user (the account of the link).
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class trial_password_form extends \moodleform {

    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $user = $this->_customdata['user'];

        $mform->addElement('hidden', 'u');
        $mform->setType('u', PARAM_INT);
        $mform->addElement('hidden', 't');
        $mform->setType('t', PARAM_ALPHANUM);

        $mform->addElement('static', 'username', get_string('username'), s($user->username));

        if ($policy = print_password_policy()) {
            $mform->addElement('static', 'passwordpolicyinfo', '', $policy);
        }
        $mform->addElement('password', 'password', get_string('newpassword'), ['autocomplete' => 'new-password']);
        $mform->setType('password', PARAM_RAW);
        $mform->addRule('password', get_string('required'), 'required', null, 'client');

        $mform->addElement('password', 'password2', get_string('newpassword') . ' (' . get_string('again') . ')',
            ['autocomplete' => 'new-password']);
        $mform->setType('password2', PARAM_RAW);
        $mform->addRule('password2', get_string('required'), 'required', null, 'client');

        $this->add_action_buttons(false, get_string('trial_setpassword_button', 'theme_eadtraining'));
    }

    /**
     * Same password twice, and one the password policy accepts.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $user = $this->_customdata['user'];
        if ($data['password'] !== $data['password2']) {
            $errors['password2'] = get_string('passwordsdiffer');
        } else {
            $errmsg = '';
            if (!check_password_policy($data['password'], $errmsg, $user)) {
                $errors['password'] = $errmsg;
            }
        }
        return $errors;
    }
}
