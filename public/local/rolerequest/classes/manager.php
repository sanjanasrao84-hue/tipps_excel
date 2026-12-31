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

namespace local_rolerequest;

use context_system;
use core_user;
use moodle_exception;
use moodle_url;

/**
 * Role requests made at signup ("I am signing up as" Student / Practitioner / Psychologist / Faculty / Admin / Other).
 *
 * Other is a student account under another name (STUDENT_CHOICES).
 * Student is a normal account: the choice is only kept on the profile. Practitioner, Psychologist and Faculty are all
 * faculty: they create a pending Faculty request, and Admin an Admin one. Nothing is granted until a site admin approves
 * it, which assigns the role chosen in the plugin settings in the system context. (Practitioner and Psychologist are also
 * course roles, teacher_roles, given when an admin enrols the user in a course or by a plan.)
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {

    /** @var string Short name of the signup profile field. */
    const FIELD = 'signupas';

    /** @var int Request waiting for a site admin. */
    const PENDING = 0;

    /** @var int Request approved: the role was assigned. */
    const APPROVED = 1;

    /** @var int Request rejected. */
    const REJECTED = 2;

    /** @var string[] Options of the profile field, in menu order. */
    const CHOICES = ['Student', 'Practitioner', 'Psychologist', 'Faculty', 'Admin', 'Other'];

    /** @var string[] Options, in lower case, that count as Student wherever the choice stands for a role. */
    const STUDENT_CHOICES = ['other'];

    /** @var string[] Option of the profile field => requested role. The other options ask for nothing. */
    const OPTIONS = ['Practitioner' => 'faculty', 'Psychologist' => 'faculty', 'Faculty' => 'faculty', 'Admin' => 'admin'];

    /**
     * Creates the "I am signing up as" menu field (shown on the signup form, visible to the user and admins, only
     * admins can change it), unless it exists. An existing field gets the CHOICES it lacks, in their place; options an
     * admin added are kept, after them.
     *
     * @return int Field id.
     */
    public static function ensure_profile_field(): int {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');

        if ($field = $DB->get_record('user_info_field', ['shortname' => self::FIELD], 'id, param1')) {
            $current = array_values(array_filter(array_map('trim', explode("\n", (string) $field->param1)), 'strlen'));
            $options = array_merge(self::CHOICES, array_diff($current, self::CHOICES));
            if ($options !== $current && array_diff(self::CHOICES, $current)) {
                $DB->set_field('user_info_field', 'param1', implode("\n", $options), ['id' => $field->id]);
            }
            return (int) $field->id;
        }
        $categoryname = get_string('profilecategory', 'local_rolerequest');
        if (!$categoryid = $DB->get_field('user_info_category', 'id', ['name' => $categoryname])) {
            $categoryid = $DB->insert_record('user_info_category', (object) [
                'name' => $categoryname,
                'sortorder' => (int) $DB->get_field_sql('SELECT MAX(sortorder) FROM {user_info_category}') + 1,
            ]);
        }
        return (int) $DB->insert_record('user_info_field', (object) [
            'shortname' => self::FIELD,
            'name' => get_string('profilefield', 'local_rolerequest'),
            'datatype' => 'menu',
            'description' => get_string('profilefield_desc', 'local_rolerequest'),
            'descriptionformat' => FORMAT_HTML,
            'categoryid' => $categoryid,
            'sortorder' => (int) $DB->count_records('user_info_field', ['categoryid' => $categoryid]) + 1,
            // Not "required": a required field that users cannot edit would lock existing users out.
            // The menu always has a value anyway (Student by default).
            'required' => 0,
            'locked' => 1,
            // Signup only shows visible fields: the user and admins see it; "locked" stops the user changing it.
            'visible' => PROFILE_VISIBLE_PRIVATE,
            'forceunique' => 0,
            'signup' => 1,
            'defaultdata' => 'Student',
            'defaultdataformat' => FORMAT_HTML,
            'param1' => implode("\n", self::CHOICES),
        ]);
    }

    /**
     * The plan someone signing up is about to pay for (local_lmssub): it gives them their role in its courses, so they ask for none.
     *
     * @return array|null local_lmssub\plan_details::wanted(), with choices: those of CHOICES the plan is for; null also when
     *                    the plan is for everyone or for a role that cannot be chosen
     */
    public static function plan_wanted(): ?array {
        if (!class_exists('\local_lmssub\plan_details') || !($plan = \local_lmssub\plan_details::wanted())) {
            return null;
        }
        $plan['choices'] = array_values(array_diff(
            \local_lmssub\account_role::choices_for(self::CHOICES, $plan['roleshortnames']), ['Other']));
        return $plan['choices'] ? $plan : null;
    }

    /**
     * The role a user asked for at signup (faculty or admin), or null.
     *
     * @param int $userid
     * @return string|null
     */
    public static function requested_role(int $userid): ?string {
        global $DB;
        $value = $DB->get_field_sql(
            'SELECT d.data FROM {user_info_data} d JOIN {user_info_field} f ON f.id = d.fieldid
              WHERE f.shortname = ? AND d.userid = ?', [self::FIELD, $userid]);
        return self::OPTIONS[trim((string) $value)] ?? null;
    }

    /**
     * Records a pending request and tells the site admins. One open request per user.
     *
     * @param int $userid
     * @param string $role faculty or admin
     * @return int|null Request id, or null if the user already has one pending.
     */
    public static function create_request(int $userid, string $role): ?int {
        global $DB;
        if (!in_array($role, self::OPTIONS, true)) {
            throw new \coding_exception("Unknown role request '{$role}'");
        }
        if ($DB->record_exists('local_rolerequest', ['userid' => $userid, 'status' => self::PENDING])) {
            return null;
        }
        $id = $DB->insert_record('local_rolerequest', (object) [
            'userid' => $userid,
            'role' => $role,
            'status' => self::PENDING,
            'timecreated' => time(),
        ]);
        self::notify_admins($userid, $role);
        return $id;
    }

    /**
     * Approves a pending request: assigns the configured role in the system context and tells the user.
     *
     * @param int $requestid
     * @param int $reviewerid
     * @return void
     */
    public static function approve(int $requestid, int $reviewerid): void {
        global $DB;
        $request = self::pending($requestid);
        $roleid = (int) get_config('local_rolerequest', $request->role . 'role');
        if (!$roleid || !$DB->record_exists('role', ['id' => $roleid])) {
            throw new moodle_exception('norolemapped', 'local_rolerequest');
        }
        role_assign($roleid, $request->userid, context_system::instance()->id);
        $DB->update_record('local_rolerequest', (object) ['id' => $request->id, 'status' => self::APPROVED,
            'reviewerid' => $reviewerid, 'roleid' => $roleid, 'timereviewed' => time()]);
        self::notify_user($request, true);
    }

    /**
     * Rejects a pending request (the account stays a normal account) and tells the user.
     *
     * @param int $requestid
     * @param int $reviewerid
     * @return void
     */
    public static function reject(int $requestid, int $reviewerid): void {
        global $DB;
        $request = self::pending($requestid);
        $DB->update_record('local_rolerequest', (object) ['id' => $request->id, 'status' => self::REJECTED,
            'reviewerid' => $reviewerid, 'timereviewed' => time()]);
        self::notify_user($request, false);
    }

    /**
     * A pending request.
     *
     * @param int $requestid
     * @return \stdClass
     */
    private static function pending(int $requestid): \stdClass {
        global $DB;
        $request = $DB->get_record('local_rolerequest', ['id' => $requestid], '*', MUST_EXIST);
        if ((int) $request->status !== self::PENDING) {
            throw new moodle_exception('alreadydecided', 'local_rolerequest');
        }
        return $request;
    }

    /**
     * Name of a requested role, for messages and the admin page.
     *
     * @param string $role
     * @return string
     */
    public static function role_name(string $role): string {
        return get_string('role_' . $role, 'local_rolerequest');
    }

    /**
     * Name of a requested role, with the signup choice when that has another name: "Faculty (Practitioner)".
     *
     * @param string $role
     * @param string $choice The user's "I am signing up as" choice.
     * @return string Plain text.
     */
    public static function request_name(string $role, string $choice): string {
        $name = self::role_name($role);
        $choice = trim($choice);
        return $choice !== '' && $choice !== $name && (self::OPTIONS[$choice] ?? '') === $role ? "{$name} ({$choice})" : $name;
    }

    /**
     * The "I am signing up as" choices of some users.
     *
     * @param int[] $userids
     * @return string[] User id => choice.
     */
    public static function signup_choices(array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_unique($userids), SQL_PARAMS_NAMED);
        return $DB->get_records_sql_menu(
            "SELECT d.userid, d.data
               FROM {user_info_data} d
               JOIN {user_info_field} f ON f.id = d.fieldid
              WHERE f.shortname = :field AND d.userid $in", $params + ['field' => self::FIELD]);
    }

    /**
     * Tells every site admin about a new request.
     *
     * @param int $userid
     * @param string $role
     * @return void
     */
    private static function notify_admins(int $userid, string $role): void {
        $user = core_user::get_user($userid, '*', MUST_EXIST);
        $url = new moodle_url('/local/rolerequest/index.php');
        $a = (object) ['name' => fullname($user), 'email' => $user->email,
            'role' => self::request_name($role, (string) (self::signup_choices([$userid])[$userid] ?? '')),
            'url' => $url->out(false)];
        foreach (get_admins() as $admin) {
            self::send($admin, 'newrequest', get_string('newrequest_subject', 'local_rolerequest', $a),
                get_string('newrequest_body', 'local_rolerequest', $a), $url,
                get_string('pluginname', 'local_rolerequest'));
        }
    }

    /**
     * Tells the user the decision.
     *
     * @param \stdClass $request
     * @param bool $approved
     * @return void
     */
    private static function notify_user(\stdClass $request, bool $approved): void {
        $user = core_user::get_user($request->userid);
        if (!$user || $user->deleted) {
            return;
        }
        $a = (object) ['name' => fullname($user), 'role' => self::role_name($request->role)];
        $key = $approved ? 'approved' : 'rejected';
        self::send($user, 'decision', get_string("{$key}_subject", 'local_rolerequest', $a),
            get_string("{$key}_body", 'local_rolerequest', $a), new moodle_url('/my/'), get_string('myhome'));
    }

    /**
     * Sends a notification.
     *
     * @param \stdClass $to
     * @param string $name Message provider.
     * @param string $subject
     * @param string $body Plain text.
     * @param moodle_url $url
     * @param string $urlname
     * @return void
     */
    private static function send(\stdClass $to, string $name, string $subject, string $body, moodle_url $url,
            string $urlname): void {
        $message = new \core\message\message();
        $message->component = 'local_rolerequest';
        $message->name = $name;
        $message->userfrom = core_user::get_noreply_user();
        $message->userto = $to;
        $message->subject = $subject;
        $message->fullmessage = $body;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($body), false, false, true);
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $urlname;
        message_send($message);
    }
}
