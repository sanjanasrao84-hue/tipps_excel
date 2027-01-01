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
 * Which pages each role sees (pageaccess.php), before and after someone has joined a course.
 *
 * The roles are those of the site. The pages are Home, Dashboard, My courses, Subscription plans and My subscriptions, and
 * any page admins add by its address. A role nobody has set sees every page.
 *
 * On the main site only: tenants show every page to everyone (available()). On every site, whatever the choices, someone
 * whose only course is Feeds has no Dashboard and no My courses (feeds_only()).
 *
 * It controls pages only: access to courses still comes from enrolments and subscriptions. Whoever may change these choices
 * (site administrators, Managers) sees every page.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_access {

    /** @var string Permission to change the choices; its holders see every page. */
    const CAPABILITY = 'local/rolerequest:managepages';

    /** @var string Plugin setting with the choices: JSON, role => state => pages seen. */
    const SETTING = 'pageaccess';

    /** @var string Plugin setting with the pages admins added: JSON, key => [name, path]. */
    const ADDED = 'pageaccess_pages';

    /** @var string[] Before and after joining a course. */
    const STATES = ['before', 'after'];

    /** @var string[] Built-in page => its string (identifier, component). */
    const PAGES = [
        'home' => ['home', 'moodle'],
        'dashboard' => ['myhome', 'moodle'],
        'mycourses' => ['mycourses', 'moodle'],
        'plans' => ['page_plans', 'local_rolerequest'],
        'mysubscriptions' => ['page_mysubscriptions', 'local_rolerequest'],
    ];

    /** @var string[] Pages a user can land on => the core setting that switches each on. */
    const LANDING = ['home' => 'enablemyhome', 'dashboard' => 'enabledashboard', 'mycourses' => 'enablemycourses'];

    /** @var string[] Scripts of the built-in pages that are not core's. */
    const SCRIPTS = [
        '/local/lmssub/index.php' => 'plans',
        '/local/lmssub/bundle.php' => 'plans',
        '/local/lmssub/plan.php' => 'plans',
        '/local/lmssub/checkout.php' => 'plans',
        '/local/lmssub/my.php' => 'mysubscriptions',
    ];

    /** @var string[] Role archetypes that are not listed: they see every page, or are not given to people. */
    const SKIP_ARCHETYPES = ['manager', 'guest', 'user', 'frontpage'];

    /** @var string Short name of the role Feed editor (local_editorial): it adds to someone's role and decides no pages. */
    const FEED_EDITOR = 'feededitor';

    /**
     * @var string[] Pages that cannot be added: the site needs them for everyone (login, account set-up, payment, files), or
     * enrolment decides about them (courses and activities). A path ending in "/" covers the folder.
     */
    const PROTECTED = ['/index.php', '/my/', '/login/', '/admin/', '/lib/', '/auth/', '/user/edit.php', '/user/editadvanced.php',
        '/user/preferences.php', '/user/policy.php', '/course/', '/mod/', '/enrol/', '/payment/', '/webservice/', '/error/',
        '/local/rolerequest/', '/local/lmssub/', '/pluginfile.php', '/draftfile.php', '/tokenpluginfile.php', '/file.php',
        '/r.php', '/config.php'];

    /** @var string[] Exceptions to PROTECTED. */
    const ALLOWED = ['/course/index.php', '/course/search.php'];

    /** @var string[] Pages offered when adding one: path => its string (identifier, component). */
    const SUGGESTED = [
        '/calendar/view.php' => ['calendar', 'calendar'],
        '/message/index.php' => ['messages', 'message'],
        '/user/files.php' => ['privatefiles', 'moodle'],
        '/grade/report/overview/index.php' => ['grades', 'grades'],
        '/badges/mybadges.php' => ['badges', 'badges'],
        '/course/index.php' => ['fulllistofcourses', 'moodle'],
        '/theme/eadtraining/help.php' => ['help', 'moodle'],
    ];

    /** @var array User id => pages, for this request. */
    private static array $cache = [];

    /**
     * Whether this site has page access by role: the main site only, not the tenants (config.php sets tenantslug).
     *
     * @return bool
     */
    public static function available(): bool {
        global $CFG;
        return ($CFG->tenantslug ?? '') === '';
    }

    /**
     * The roles of this site whose pages can be set: those people can hold on the site or in a course.
     *
     * @return array short name => name, in the site's role order
     */
    public static function roles(): array {
        $assignable = array_merge(get_roles_for_contextlevels(CONTEXT_COURSE), get_roles_for_contextlevels(CONTEXT_SYSTEM));
        $roles = [];
        foreach (role_fix_names(get_all_roles(), \context_system::instance(), ROLENAME_ORIGINAL) as $role) {
            if (in_array($role->id, $assignable) && !in_array($role->archetype, self::SKIP_ARCHETYPES, true)
                    && $role->shortname !== self::FEED_EDITOR) {
                $roles[$role->shortname] = $role->localname;
            }
        }
        return $roles;
    }

    /**
     * The pages: the built-in ones, then those added.
     *
     * @return array key => ['name' => name, 'path' => script, empty for a built-in page]
     */
    public static function pages(): array {
        $pages = [];
        foreach (self::PAGES as $key => [$identifier, $component]) {
            $pages[$key] = ['name' => get_string($identifier, $component), 'path' => ''];
        }
        return $pages + self::added();
    }

    /**
     * The pages admins added.
     *
     * @return array key => ['name' => name, 'path' => script]
     */
    public static function added(): array {
        $added = json_decode((string) get_config('local_rolerequest', self::ADDED), true);
        return is_array($added) ? $added : [];
    }

    /**
     * The choices a site starts with: learners see Home and the plans, and everything once they have joined a course.
     *
     * @return array role => state => pages
     */
    public static function defaults(): array {
        $learner = ['before' => ['home', 'plans'], 'after' => array_keys(self::PAGES)];
        return ['student' => $learner, 'pg' => $learner];
    }

    /**
     * The choices as saved.
     *
     * @return array|null role => state => pages; null when nothing is set up yet.
     */
    private static function saved(): ?array {
        if (!self::available()) {
            return null;
        }
        $saved = json_decode((string) get_config('local_rolerequest', self::SETTING), true);
        return is_array($saved) ? $saved : null;
    }

    /**
     * The pages a role sees.
     *
     * @param string $role Short name.
     * @param string $state One of STATES.
     * @return string[] Page keys.
     */
    public static function choice(string $role, string $state): array {
        $all = array_keys(self::pages());
        return array_values(array_intersect($all, self::saved()[$role][$state] ?? $all));
    }

    /**
     * Saves the pages a role sees.
     *
     * @param string $role Short name.
     * @param string $state One of STATES.
     * @param string[] $pages Page keys.
     * @return bool False, and nothing saved, when the role would have no page to land on.
     */
    public static function save(string $role, string $state, array $pages): bool {
        if (!self::available() || !isset(self::roles()[$role]) || !in_array($state, self::STATES, true)) {
            throw new \invalid_parameter_exception('Unknown role or state');
        }
        $pages = array_values(array_intersect(array_keys(self::pages()), $pages));
        if (!array_intersect(array_keys(self::LANDING), $pages)) {
            return false;
        }
        $saved = self::saved() ?? [];
        $saved[$role][$state] = $pages;
        self::store(self::SETTING, $saved);
        return true;
    }

    /**
     * Saves the starting choices, unless the site has choices.
     *
     * @return void
     */
    public static function ensure(): void {
        if (self::available() && self::saved() === null) {
            set_config(self::SETTING, json_encode(self::defaults()), 'local_rolerequest');
            self::$cache = [];
        }
    }

    /**
     * The script of an address on this site, if it is a page that can be added.
     *
     * @param string $address Full address, or the part after the site's address; parameters are ignored.
     * @return string|null
     */
    public static function path_from_address(string $address): ?string {
        global $CFG;

        $address = trim($address);
        if (stripos($address, $CFG->wwwroot) === 0) {
            $address = substr($address, strlen($CFG->wwwroot));
        }
        $path = '/' . ltrim(preg_replace('/[?#].*$/', '', $address), '/');
        if (!preg_match('~^/[A-Za-z0-9_\-./]+$~', $path) || str_contains($path, '..') || str_contains($path, '//')) {
            return null;
        }
        if (is_dir($CFG->dirroot . $path)) {
            $path = rtrim($path, '/') . '/index.php';
        }
        if (!str_ends_with($path, '.php') || !is_file($CFG->dirroot . $path)) {
            return null;
        }
        if (in_array($path, self::ALLOWED, true)) {
            return $path;
        }
        foreach (self::PROTECTED as $protected) {
            // Compared without case: some servers' file names are not case sensitive.
            if (strcasecmp($path, $protected) === 0
                    || (str_ends_with($protected, '/') && stripos($path, $protected) === 0)) {
                return null;
            }
        }
        return $path;
    }

    /**
     * Adds a page. Every role sees it until it is switched off.
     *
     * @param string $name
     * @param string $address
     * @return string|null Why it was not added (a string identifier), or null.
     */
    public static function add_page(string $name, string $address): ?string {
        $path = self::path_from_address($address);
        $name = trim($name);
        if ($path === null) {
            return 'pageaccess_badaddress';
        }
        if ($name === '') {
            return 'pageaccess_noname';
        }
        $added = self::added();
        if (in_array($path, array_column($added, 'path'), true)) {
            return 'pageaccess_exists';
        }
        $key = 'p' . substr(sha1($path), 0, 12);
        $added[$key] = ['name' => $name, 'path' => $path];
        $saved = self::saved() ?? [];
        foreach ($saved as $role => $states) {
            foreach ($states as $state => $pages) {
                $saved[$role][$state] = array_values(array_unique(array_merge($pages, [$key])));
            }
        }
        // First the choices: a page that is known but in nobody's list would be hidden from everyone.
        self::store(self::SETTING, $saved);
        self::store(self::ADDED, $added);
        return null;
    }

    /**
     * Takes an added page off the list: everyone sees it again.
     *
     * @param string $key
     * @return void
     */
    public static function remove_page(string $key): void {
        $added = self::added();
        if (isset($added[$key])) {
            unset($added[$key]);
            self::store(self::ADDED, $added);
        }
    }

    /**
     * Saves one of the two settings, with an entry in the configuration log.
     *
     * @param string $setting
     * @param array $value
     * @return void
     */
    private static function store(string $setting, array $value): void {
        $old = get_config('local_rolerequest', $setting);
        $new = json_encode($value);
        set_config($setting, $new, 'local_rolerequest');
        add_to_config_log($setting, $old === false ? null : $old, $new, 'local_rolerequest');
        self::$cache = [];
    }

    /**
     * The pages a user sees.
     *
     * @param int $userid
     * @return string[]|null null: every page.
     */
    public static function pages_for_user(int $userid): ?array {
        if (array_key_exists($userid, self::$cache)) {
            return self::$cache[$userid];
        }
        $pages = self::work_out($userid);
        if (self::feeds_only($userid)) {
            $pages = array_diff($pages ?? array_keys(self::pages()), ['dashboard', 'mycourses']);
            $pages = array_values(array_unique(array_merge(['home'], $pages)));
        }
        return self::$cache[$userid] = $pages;
    }

    /**
     * Whether a user is in the course Feeds and in no other: to them it is updates on Home, not a course. Not for those who
     * may change the choices: they see every page.
     *
     * @param int $userid
     * @return bool
     */
    private static function feeds_only(int $userid): bool {
        $system = '\local_editorial\system_updates';
        return class_exists($system) && method_exists($system, 'only_feeds') && $system::only_feeds($userid)
            && !has_capability(self::CAPABILITY, \context_system::instance(), $userid);
    }

    /**
     * Whether the current user sees a page.
     *
     * @param string $page Page key.
     * @return bool
     */
    public static function can_see(string $page): bool {
        global $USER;
        if (!isloggedin() || isguestuser()) {
            return true;
        }
        $pages = self::pages_for_user((int) $USER->id);
        return $pages === null || in_array($page, $pages, true);
    }

    /**
     * Scripts the current user does not see.
     *
     * @return string[]
     */
    public static function hidden_scripts(): array {
        global $USER;
        if (!isloggedin() || isguestuser() || ($pages = self::pages_for_user((int) $USER->id)) === null) {
            return [];
        }
        $scripts = self::SCRIPTS;
        foreach (self::added() as $key => $page) {
            $scripts[$page['path']] = $key;
        }
        return array_keys(array_filter($scripts, fn($key) => !in_array($key, $pages, true)));
    }

    /**
     * The script an address of this site opens.
     *
     * @param \moodle_url $url
     * @return string From the web root, empty for another site's address.
     */
    public static function script_of(\moodle_url $url): string {
        global $CFG;
        $address = $url->out_omit_querystring();
        if (!str_starts_with($address, $CFG->wwwroot . '/')) {
            return '';
        }
        $path = substr($address, strlen($CFG->wwwroot));
        return str_ends_with($path, '/') ? $path . 'index.php' : $path;
    }

    /**
     * Forgets what was worked out in this request (tests).
     *
     * @return void
     */
    public static function reset(): void {
        self::$cache = [];
    }

    /**
     * How many people have each role.
     *
     * @return int[] Role short name => people.
     */
    public static function people(): array {
        global $DB;
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT r.shortname, COUNT(DISTINCT ra.userid)
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid
               JOIN {user} u ON u.id = ra.userid AND u.deleted = 0
           GROUP BY r.shortname"));
    }

    /**
     * Works out the pages of a user.
     *
     * @param int $userid
     * @return string[]|null null: every page.
     */
    private static function work_out(int $userid): ?array {
        $saved = self::saved();
        if ($saved === null || has_capability(self::CAPABILITY, \context_system::instance(), $userid)) {
            return null;
        }
        $state = self::has_joined($userid) ? 'after' : 'before';
        $pages = [];
        foreach (self::user_roles($userid) as $role) {
            if (!isset($saved[$role][$state])) {
                return null; // Never set: this role sees every page.
            }
            $pages = array_merge($pages, $saved[$role][$state]);
        }
        return array_values(array_unique($pages));
    }

    /**
     * Why a user sees the pages they see, for the check on pageaccess.php.
     *
     * @param int $userid
     * @return array ['everything' => bool (admin or Manager), 'state' => one of STATES, 'pages' => page keys,
     *     'roles' => list of ['role' => short name, 'set' => bool, 'pages' => page keys]]
     */
    public static function explain(int $userid): array {
        $state = self::has_joined($userid) ? 'after' : 'before';
        $saved = self::saved();
        $roles = [];
        foreach (self::user_roles($userid) as $role) {
            $roles[] = ['role' => $role, 'set' => isset($saved[$role][$state]), 'pages' => self::choice($role, $state)];
        }
        return ['everything' => has_capability(self::CAPABILITY, \context_system::instance(), $userid), 'state' => $state,
            'roles' => $roles, 'pages' => self::pages_for_user($userid) ?? array_keys(self::pages())];
    }

    /**
     * Short names of a user's roles on the site, in categories and in courses; for someone without any, the role of their
     * "I am signing up as" choice, else Student.
     *
     * @param int $userid
     * @return string[]
     */
    private static function user_roles(int $userid): array {
        global $DB;

        [$in, $params] = $DB->get_in_or_equal([CONTEXT_SYSTEM, CONTEXT_COURSECAT, CONTEXT_COURSE], SQL_PARAMS_NAMED);
        $roles = $DB->get_fieldset_sql(
            "SELECT DISTINCT r.shortname
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid
               JOIN {context} ctx ON ctx.id = ra.contextid
              WHERE ra.userid = :userid AND r.shortname <> :editor AND ctx.contextlevel $in",
            $params + ['userid' => $userid, 'editor' => self::FEED_EDITOR]);
        if ($roles) {
            return $roles;
        }
        $signup = \core_text::strtolower(trim((string) $DB->get_field_sql(
            'SELECT d.data FROM {user_info_data} d JOIN {user_info_field} f ON f.id = d.fieldid
              WHERE f.shortname = ? AND d.userid = ?', [manager::FIELD, $userid])));
        // Faculty and Admin are requests, not roles: a student until approved. Other is a student.
        return [$signup !== '' && !in_array($signup, manager::STUDENT_CHOICES, true)
            && $DB->record_exists('role', ['shortname' => $signup]) ? $signup : 'student'];
    }

    /**
     * Whether a user is in a course now: an active enrolment, or a live subscription (its enrolments can follow a moment
     * later, in the background).
     *
     * @param int $userid
     * @return bool
     */
    private static function has_joined(int $userid): bool {
        global $DB;

        $now = time();
        $enrolled = $DB->record_exists_sql(
            "SELECT 1
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid AND e.status = :enabled AND e.courseid <> :siteid
              WHERE ue.userid = :userid AND ue.status = :active AND ue.timestart <= :now1
                    AND (ue.timeend = 0 OR ue.timeend > :now2)",
            ['enabled' => ENROL_INSTANCE_ENABLED, 'siteid' => SITEID, 'userid' => $userid, 'active' => ENROL_USER_ACTIVE,
                'now1' => $now, 'now2' => $now]);
        if ($enrolled) {
            return true;
        }
        return class_exists('\local_lmssub\access_engine') && get_config('local_lmssub', 'version')
            && \local_lmssub\access_engine::compute_user_access($userid);
    }
}
