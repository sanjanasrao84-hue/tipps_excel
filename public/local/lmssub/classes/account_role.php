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

namespace local_lmssub;

/**
 * The role of an account (what the person signed up as, and the roles they hold), compared with the roles of a plan.
 *
 * Someone joins with the role of their account. A plan that does not give it cannot be bought ("Role mismatch").
 *
 * @package    local_lmssub
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class account_role {

    /** @var string[] Profile fields with what someone signed up as (local_rolerequest, trial signup of theme_eadtraining). */
    const FIELDS = ['signupas', 'trialprofession'];

    /** @var string[] Short names of the learner roles: one stands for the other. */
    const LEARNERS = ['student', 'pg'];

    /** @var string[] Short names of the professions' roles. They win over a learner role, which is also the forms' default. */
    const PROFESSIONALS = ['practitioner', 'psychologist', 'psychiatrist'];

    /** @var array[] Choice of a profile field => short names of the roles it stands for, the closest first. */
    const DECLARED = [
        'Student' => ['student', 'pg'],
        'Other' => ['student', 'pg'],
        'Practitioner' => ['practitioner', 'psychiatrist'],
        'Psychologist' => ['psychologist'],
        'PG Psychiatry Resident (MD / DNB / DPM)' => ['pg', 'student'],
        'Practicing Psychiatrist' => ['practitioner', 'psychiatrist'],
        'Clinical / Counseling Psychologist' => ['psychologist'],
    ];

    /**
     * The role(s) of an account.
     *
     * @param int $userid
     * @return array names: for display; groups: lists of role short names, of which a plan must give one
     */
    public static function of_user(int $userid): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal(self::FIELDS, SQL_PARAMS_NAMED);
        $declared = array_filter(array_map('trim', $DB->get_fieldset_sql(
            "SELECT d.data FROM {user_info_data} d JOIN {user_info_field} f ON f.id = d.fieldid
              WHERE d.userid = :userid AND f.shortname $insql", $params + ['userid' => $userid])), 'strlen');
        $assigned = $DB->get_fieldset_sql(
            "SELECT DISTINCT r.shortname FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
              WHERE ra.userid = :userid", ['userid' => $userid]);

        $professions = $learners = [];
        foreach (array_intersect_key(self::DECLARED, array_flip($declared)) as $group) {
            if (in_array($group[0], self::LEARNERS, true)) {
                $learners[] = $group;
            } else {
                $professions[] = $group;
            }
        }
        foreach (array_intersect(self::PROFESSIONALS, $assigned) as $shortname) {
            $professions[] = [$shortname];
        }
        foreach (array_intersect(self::LEARNERS, $assigned) as $shortname) {
            $learners[] = array_merge([$shortname], array_diff(self::LEARNERS, [$shortname]));
        }
        $others = array_map(fn($shortname) => [$shortname], array_values(array_diff($assigned, self::PROFESSIONALS,
            self::LEARNERS, ['user', 'guest', 'frontpage', 'feededitor'])));

        if (is_siteadmin($userid)) {
            // An administrator has every permission already and is no learner, unless they hold a profession's role.
            $own = $professions;
            $label = get_string('administrator');
        } else {
            $own = $professions ?: $learners ?: $others;
            // "Faculty" or "Admin" chosen at signup and not approved yet: no role to join with.
            $label = implode(', ', $declared);
            if (!$own && $label === '') {
                $own = [self::LEARNERS];
            }
        }
        return [
            'names' => $own ? self::names($own) : $label,
            'groups' => array_merge($own, $others),
        ];
    }

    /**
     * The roles of a plan that someone joins with.
     *
     * @param array $groups see of_user()
     * @param \stdClass $plan
     * @return int[] role ids; empty: the plan is not for them
     */
    public static function shared(array $groups, \stdClass $plan): array {
        $given = array_map(fn($role) => $role->shortname, self::plan_roles($plan));
        $ids = [];
        foreach ($groups as $group) {
            foreach ($group as $shortname) {
                if (($id = array_search($shortname, $given, true)) !== false) {
                    $ids[(int) $id] = (int) $id;
                    break;
                }
            }
        }
        return array_values($ids);
    }

    /**
     * Whether an account may buy a plan, and the role they join with.
     *
     * @param int $userid
     * @param \stdClass $plan
     * @return array ok (bool), joinas (role names), message (plain text, empty when ok)
     */
    public static function check(int $userid, \stdClass $plan): array {
        $account = self::of_user($userid);
        if (self::for_everyone($plan)) {
            return ['ok' => true, 'joinas' => $account['names'], 'message' => ''];
        }
        $roles = self::plan_roles($plan);
        if ($shared = self::shared($account['groups'], $plan)) {
            $joinas = self::role_names(array_intersect_key($roles, array_flip($shared)));
            return ['ok' => true, 'joinas' => $joinas, 'message' => ''];
        }
        return ['ok' => false, 'joinas' => $account['names'], 'message' => get_string('rolemismatch', 'local_lmssub',
            (object) ['yours' => $account['names'], 'plan' => self::role_names($roles)])];
    }

    /**
     * Whether a plan is sold to every role: it opens no course, or only the updates channel (the course Feeds).
     *
     * @param \stdClass $plan
     * @return bool
     */
    public static function for_everyone(\stdClass $plan): bool {
        global $DB;
        if (plan_manager::is_without_course((int) $plan->id)) {
            return true;
        }
        $courseids = array_values(plan_manager::courses_for_plan((int) $plan->id));
        return count($courseids) === 1 && class_exists('\local_editorial\system_updates')
            && $DB->record_exists('course', ['id' => $courseids[0], 'idnumber' => \local_editorial\system_updates::FEEDS_IDNUMBER]);
    }

    /**
     * Which signup choices make an account that may buy a plan.
     *
     * @param string[] $choices of a profile field
     * @param string[] $shortnames roles of the plan
     * @return string[]
     */
    public static function choices_for(array $choices, array $shortnames): array {
        return array_values(array_filter($choices, fn($choice) => array_intersect(self::DECLARED[$choice] ?? [], $shortnames)));
    }

    /**
     * The roles a plan gives.
     *
     * @param \stdClass $plan
     * @return \stdClass[] by id
     */
    public static function plan_roles(\stdClass $plan): array {
        global $DB;
        return $DB->get_records_list('role', 'id', access_engine::roles_for_plan($plan), 'sortorder');
    }

    /**
     * Names of roles.
     *
     * @param \stdClass[] $roles
     * @return string plain text
     */
    public static function role_names(array $roles): string {
        return implode(', ', array_map(fn($role) => role_get_name($role), $roles));
    }

    /**
     * Names of the first role of each group that the site has.
     *
     * @param array $groups
     * @return string
     */
    protected static function names(array $groups): string {
        global $DB;
        $roles = $DB->get_records_list('role', 'shortname', array_unique(array_merge(...$groups)), 'sortorder');
        $byname = array_column($roles, null, 'shortname');
        $found = [];
        foreach ($groups as $group) {
            foreach ($group as $shortname) {
                if (isset($byname[$shortname])) {
                    $found[$shortname] = $byname[$shortname];
                    break;
                }
            }
        }
        return self::role_names($found);
    }
}
