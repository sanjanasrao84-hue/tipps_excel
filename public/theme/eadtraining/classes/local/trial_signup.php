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

namespace theme_eadtraining\local;

/**
 * The "Start Free Trial" signup of tipps: full name, email and profession only.
 *
 * It replaces the standard signup form on tipps (layout/login.php, trial.php). The account is created
 * unconfirmed with a random password, and an email with a link to trialpassword.php lets the person choose a
 * password: that confirms the account and logs them in. The profession is saved in the profile field
 * FIELD. The trial gives no course access by itself: what they can open is decided by the plans.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class trial_signup {

    /** @var string Short name of the profile field that holds the profession. */
    const FIELD = 'trialprofession';

    /** @var string User preference with "<sha256 of the token>:<expiry time>". */
    const PREF = 'theme_eadtraining_trialtoken';

    /** @var int How long the set-password link works. */
    const LINK_LIFETIME = 7 * DAYSECS;

    /** @var string[] The choices of the profession menu, in this order (the first is the default). */
    const PROFESSIONS = [
        'PG Psychiatry Resident (MD / DNB / DPM)',
        'Practicing Psychiatrist',
        'Clinical / Counseling Psychologist',
        'Other',
    ];

    /**
     * Whether this site uses the trial signup: tipps, with self-registration enabled.
     *
     * @return bool
     */
    public static function enabled(): bool {
        global $CFG;
        require_once($CFG->libdir . '/authlib.php');
        return landing_texts::is_tipps() && signup_is_enabled() !== false;
    }

    /**
     * Creates the profile field of the profession when it does not exist yet, and keeps its choices those of
     * PROFESSIONS (a value that is not one of them is not saved).
     *
     * @return int its id
     */
    public static function ensure_field(): int {
        global $DB;

        if ($field = $DB->get_record('user_info_field', ['shortname' => self::FIELD], 'id, param1, defaultdata')) {
            $param1 = implode("\n", self::PROFESSIONS);
            if ($field->param1 !== $param1 || $field->defaultdata !== self::PROFESSIONS[0]) {
                $DB->update_record('user_info_field', (object) [
                    'id' => $field->id,
                    'param1' => $param1,
                    'defaultdata' => self::PROFESSIONS[0],
                ]);
            }
            return (int) $field->id;
        }
        $categoryname = get_string('trial_profilecategory', 'theme_eadtraining');
        if (!$categoryid = $DB->get_field('user_info_category', 'id', ['name' => $categoryname])) {
            $categoryid = $DB->insert_record('user_info_category', (object) [
                'name' => $categoryname,
                'sortorder' => (int) $DB->get_field_sql('SELECT MAX(sortorder) FROM {user_info_category}') + 1,
            ]);
        }
        return (int) $DB->insert_record('user_info_field', (object) [
            'shortname' => self::FIELD,
            'name' => get_string('trial_profession', 'theme_eadtraining'),
            'datatype' => 'menu',
            'description' => '',
            'descriptionformat' => FORMAT_HTML,
            'categoryid' => $categoryid,
            'sortorder' => (int) $DB->count_records('user_info_field', ['categoryid' => $categoryid]) + 1,
            'required' => 0,
            'locked' => 0,
            'visible' => PROFILE_VISIBLE_PRIVATE,
            'forceunique' => 0,
            // Not on the standard signup form: tipps does not show that form (hook_callbacks::before_http_headers).
            'signup' => 0,
            'defaultdata' => self::PROFESSIONS[0],
            'defaultdataformat' => FORMAT_HTML,
            'param1' => implode("\n", self::PROFESSIONS),
        ]);
    }

    /**
     * Checks the form and creates the account, or sends the link again to an account that never set a password.
     *
     * @param string $fullname
     * @param string $email
     * @param string $profession one of PROFESSIONS
     * @return array field name => error message; empty when the email was sent
     */
    public static function signup(string $fullname, string $email, string $profession): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/editlib.php');
        require_once($CFG->dirroot . '/user/profile/lib.php');
        require_once($CFG->libdir . '/authlib.php');

        $fullname = trim(preg_replace('/\s+/u', ' ', $fullname));
        $email = trim(\core_text::strtolower($email));
        $errors = [];

        if ($fullname === '') {
            $errors['fullname'] = get_string('trial_required_fullname', 'theme_eadtraining');
        } else if (\core_text::strlen($fullname) > 200) {
            $errors['fullname'] = get_string('trial_fullname_toolong', 'theme_eadtraining');
        }
        if ($email === '') {
            $errors['email'] = get_string('trial_required_email', 'theme_eadtraining');
        } else if (!validate_email($email) || \core_text::strlen($email) > 100 || clean_param($email, PARAM_USERNAME) !== $email) {
            $errors['email'] = get_string('invalidemail');
        } else if ($notallowed = email_is_not_allowed($email)) {
            $errors['email'] = $notallowed;
        }
        if (!in_array($profession, self::PROFESSIONS, true)) {
            $errors['profession'] = get_string('trial_required_profession', 'theme_eadtraining');
        }
        if ($errors) {
            return $errors;
        }

        $existing = $DB->get_records_select('user', 'deleted = 0 AND mnethostid = :host AND (LOWER(email) = :email OR username = :username)',
            ['host' => $CFG->mnet_localhost_id, 'email' => $email, 'username' => $email]);
        if ($existing) {
            $user = reset($existing);
            // Signed up before but never chose a password: send the link again.
            if (count($existing) === 1 && !$user->confirmed && get_user_preferences(self::PREF, null, $user)) {
                self::send_link($user);
                return [];
            }
            return ['email' => get_string('trial_emailexists', 'theme_eadtraining')];
        }

        // "Dr. Ananya Sharma": last name "Sharma", first name the rest.
        $parts = explode(' ', $fullname);
        $lastname = count($parts) > 1 ? array_pop($parts) : '';
        $firstname = implode(' ', $parts);

        $user = signup_setup_new_user((object) [
            'username' => $email,
            'email' => $email,
            'firstname' => \core_text::substr($firstname, 0, 100),
            'lastname' => \core_text::substr($lastname, 0, 100),
            // Never told to anyone: the person chooses their own through the emailed link.
            'password' => random_string(40) . 'aA1!',
        ]);
        $user->id = \core\user::create_user($user, true, false);

        // The profile is saved before the event, as on the standard signup, for the observers of user_created.
        self::ensure_field();
        profile_save_data((object) ['id' => $user->id, 'profile_field_' . self::FIELD => $profession]);
        \core\event\user_created::create_from_userid($user->id)->trigger();

        self::send_link($DB->get_record('user', ['id' => $user->id], '*', MUST_EXIST));
        return [];
    }

    /**
     * Emails a new set-password link (any older one stops working).
     *
     * @param \stdClass $user
     * @return bool whether the email was sent
     */
    public static function send_link(\stdClass $user): bool {
        $token = random_string(40);
        set_user_preference(self::PREF, hash('sha256', $token) . ':' . (time() + self::LINK_LIFETIME), $user);

        $site = get_site();
        $a = (object) [
            'name' => fullname($user),
            'sitename' => format_string($site->fullname),
            'link' => (new \moodle_url('/theme/eadtraining/trialpassword.php', ['u' => $user->id, 't' => $token]))->out(false),
            'days' => self::LINK_LIFETIME / DAYSECS,
            'admin' => generate_email_signoff(),
        ];
        $subject = get_string('trial_email_subject', 'theme_eadtraining', $a);
        $text = get_string('trial_email_body', 'theme_eadtraining', $a);
        $html = text_to_html($text, false, false, true);
        return email_to_user($user, \core_user::get_support_user(), $subject, $text, $html);
    }

    /**
     * The user a set-password link belongs to, if the link is valid and not expired.
     *
     * @param int $userid
     * @param string $token
     * @return \stdClass|null
     */
    public static function user_for_link(int $userid, string $token): ?\stdClass {
        global $DB;
        if (!$userid || $token === '') {
            return null;
        }
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0]);
        if (!$user) {
            return null;
        }
        $saved = (string) get_user_preferences(self::PREF, '', $user);
        [$hash, $expiry] = array_pad(explode(':', $saved, 2), 2, 0);
        if ($hash === '' || (int) $expiry < time() || !hash_equals($hash, hash('sha256', $token))) {
            return null;
        }
        return $user;
    }

    /**
     * Sets the chosen password, confirms the account and ends the link.
     *
     * @param \stdClass $user
     * @param string $password already checked against the password policy
     * @return void
     */
    public static function set_password(\stdClass $user, string $password): void {
        global $DB;
        update_internal_user_password($user, $password);
        if (!$user->confirmed) {
            $DB->set_field('user', 'confirmed', 1, ['id' => $user->id]);
            $user->confirmed = 1;
            \core\event\user_updated::create_from_userid($user->id)->trigger();
        }
        unset_user_preference(self::PREF, $user);
    }
}
