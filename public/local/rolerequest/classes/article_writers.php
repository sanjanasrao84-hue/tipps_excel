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

/**
 * "Write an article" on Home (theme_eadtraining): which roles may post in the site announcements, whose posts every
 * logged-in user sees. Chosen per role on Page access by role (pageaccess.php), main site only.
 *
 * Moodle asks for mod/forum:addnews in the site's own forum, where course roles do not count. So someone with a chosen role
 * gets the role "Article writer" (that permission and little else) in that forum only: given and taken back when they open
 * Home or the forum (sync()), taken back from everyone when a role is switched off, and from someone who loses a role.
 * Administrators and Managers may always write.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class article_writers {

    /** @var string Plugin setting: JSON list of role short names. */
    const SETTING = 'articlewriters';

    /** @var string Short name of the role that holds the permission. */
    const ROLE = 'articlewriter';

    /** @var string Component of its assignments, so only ours are taken back. */
    const COMPONENT = 'local_rolerequest';

    /** @var string[] What the role may do. */
    const CAPABILITIES = ['mod/forum:addnews', 'mod/forum:viewdiscussion', 'mod/forum:createattachment'];

    /** @var string[] Pages before which the current user's permission is brought up to date. */
    const SCRIPTS = ['/index.php', '/mod/forum/post.php', '/mod/forum/view.php', '/mod/forum/discuss.php'];

    /**
     * The roles that may write.
     *
     * @return string[] Short names.
     */
    public static function allowed(): array {
        $roles = json_decode((string) get_config('local_rolerequest', self::SETTING), true);
        return page_access::available() && is_array($roles) ? $roles : [];
    }

    /**
     * Lets a role write, or not.
     *
     * @param string $role Short name.
     * @param bool $allow
     * @return void
     */
    public static function save(string $role, bool $allow): void {
        if (!page_access::available() || !isset(page_access::roles()[$role])) {
            throw new \invalid_parameter_exception('Unknown role');
        }
        $roles = array_values(array_diff(self::allowed(), [$role]));
        if ($allow) {
            $roles[] = $role;
        }
        $old = get_config('local_rolerequest', self::SETTING);
        $new = json_encode($roles);
        set_config(self::SETTING, $new, 'local_rolerequest');
        add_to_config_log(self::SETTING, $old === false ? null : $old, $new, 'local_rolerequest');
        if ($allow) {
            self::ensure_role();
        } else {
            // From everyone at once; those with another chosen role get it back on their next visit.
            self::take_back();
        }
    }

    /**
     * Whether a user may write because of a chosen role.
     *
     * Only roles they hold count: at site or category level, or in a course they are actively enrolled in. Their "I am
     * signing up as" choice does not, as anyone can pick it: without a role, they count as Student.
     *
     * @param int $userid
     * @return bool
     */
    public static function has_chosen_role(int $userid): bool {
        global $DB;

        $allowed = self::allowed();
        if (!$allowed || !$userid || isguestuser($userid)) {
            return false;
        }
        [$in, $params] = $DB->get_in_or_equal([CONTEXT_SYSTEM, CONTEXT_COURSECAT, CONTEXT_COURSE], SQL_PARAMS_NAMED);
        $held = $DB->get_records_sql(
            "SELECT ra.id, r.shortname, ctx.contextlevel, ctx.instanceid
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid
               JOIN {context} ctx ON ctx.id = ra.contextid
              WHERE ra.userid = :userid AND ctx.contextlevel $in", $params + ['userid' => $userid]);
        $courses = $held ? enrol_get_all_users_courses($userid, true, 'id') : [];
        $roles = [];
        foreach ($held as $ra) {
            if ((int) $ra->contextlevel !== CONTEXT_COURSE || isset($courses[$ra->instanceid])) {
                $roles[] = $ra->shortname;
            }
        }
        return (bool) array_intersect($roles ?: ['student'], $allowed);
    }

    /**
     * Gives the current user the permission, or takes it back, as their roles are now.
     *
     * @return void
     */
    public static function sync(): void {
        global $DB, $USER;

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => self::ROLE]);
        $context = $roleid ? self::context() : null;
        if (!$context) {
            return;
        }
        $has = $DB->record_exists('role_assignments', ['roleid' => $roleid, 'userid' => $USER->id,
            'contextid' => $context->id, 'component' => self::COMPONENT]);
        $should = self::has_chosen_role((int) $USER->id);
        if ($should && !$has) {
            role_assign($roleid, $USER->id, $context->id, self::COMPONENT);
        } else if (!$should && $has) {
            self::take_back((int) $USER->id);
        }
    }

    /**
     * Observer: someone lost a role. The permission goes too; if another role of theirs gives it, their next visit does.
     *
     * @param \core\event\role_unassigned $event
     * @return void
     */
    public static function role_unassigned(\core\event\role_unassigned $event): void {
        if (($event->other['component'] ?? '') !== self::COMPONENT && self::allowed()) {
            self::take_back((int) $event->relateduserid);
        }
    }

    /**
     * Whether a user may write an article now, whatever gives them the permission.
     *
     * @param int $userid
     * @return bool
     */
    public static function can_write(int $userid): bool {
        $context = self::context();
        return $context && (has_capability('mod/forum:addnews', $context, $userid) || self::has_chosen_role($userid));
    }

    /**
     * Creates the role, unless it is there.
     *
     * @return void
     */
    public static function ensure_role(): void {
        global $DB;
        if (!page_access::available() || $DB->record_exists('role', ['shortname' => self::ROLE])) {
            return;
        }
        $roleid = create_role(get_string('role_articlewriter', 'local_rolerequest'), self::ROLE,
            get_string('role_articlewriter_desc', 'local_rolerequest'));
        set_role_contextlevels($roleid, [CONTEXT_MODULE]);
        foreach (self::CAPABILITIES as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, \context_system::instance()->id);
        }
    }

    /**
     * Takes the permission back.
     *
     * @param int $userid 0: from everyone.
     * @return void
     */
    private static function take_back(int $userid = 0): void {
        global $DB;
        if ($roleid = (int) $DB->get_field('role', 'id', ['shortname' => self::ROLE])) {
            role_unassign_all(['roleid' => $roleid, 'component' => self::COMPONENT] + ($userid ? ['userid' => $userid] : []));
        }
    }

    /**
     * The site announcements forum.
     *
     * @return \context_module|null Null when the site has none yet.
     */
    private static function context(): ?\context_module {
        global $DB;
        $forumid = $DB->get_field('forum', 'id', ['course' => SITEID, 'type' => 'news'], IGNORE_MULTIPLE);
        $cm = $forumid ? get_coursemodule_from_instance('forum', $forumid, SITEID) : false;
        return $cm ? \context_module::instance($cm->id) : null;
    }
}
