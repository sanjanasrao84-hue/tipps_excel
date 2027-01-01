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

namespace local_editorial;

/**
 * The people an administrator can let write in the Featured Feed, listed by role.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class writer_list {

    /** @var int Instead of a role: the people who can write now. */
    const CURRENT = -1;

    /**
     * Everyone who can write besides the administrators: those with the permission and the feed editors.
     *
     * @return int[] User ids
     */
    public static function current(): array {
        return array_values(array_unique(array_merge(post::writers(), editor_role::userids())));
    }

    /**
     * The roles somebody has, on the site or in any course.
     *
     * @return string[] Role id => name and number of people
     */
    public static function roles(): array {
        global $DB;
        $counts = $DB->get_records_sql_menu("SELECT ra.roleid, COUNT(DISTINCT ra.userid)
                                               FROM {role_assignments} ra
                                               JOIN {user} u ON u.id = ra.userid AND u.deleted = 0 AND u.confirmed = 1
                                           GROUP BY ra.roleid");
        $roles = [];
        foreach (role_get_names(\context_system::instance(), ROLENAME_ALIAS, true) as $id => $name) {
            if (!empty($counts[$id])) {
                $roles[$id] = get_string('writers_rolecount', 'local_editorial', ['role' => $name, 'count' => $counts[$id]]);
            }
        }
        return $roles;
    }

    /**
     * The people with a role, by name.
     *
     * @param int $roleid Or CURRENT.
     * @param string $search Part of a name, email or username; empty: everyone.
     * @param int $offset
     * @param int $limit
     * @return array [users, how many there are in all]
     */
    public static function users(int $roleid, string $search, int $offset, int $limit): array {
        global $DB;
        [$where, $params] = users_search_sql($search, 'u', USER_SEARCH_CONTAINS, ['email', 'username']);
        if ($roleid === self::CURRENT) {
            [$in, $inparams] = $DB->get_in_or_equal(self::current() ?: [0], SQL_PARAMS_NAMED, 'writer');
            $where .= " AND u.id $in";
            $params += $inparams;
        } else {
            $where .= ' AND EXISTS (SELECT 1 FROM {role_assignments} ra WHERE ra.userid = u.id AND ra.roleid = :roleid)';
            $params['roleid'] = $roleid;
        }
        $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $users = $DB->get_records_sql("SELECT u.id, u.email, $names FROM {user} u WHERE $where
            ORDER BY u.firstname, u.lastname, u.id", $params, $offset, $limit);
        return [$users, $DB->count_records_sql("SELECT COUNT(1) FROM {user} u WHERE $where", $params)];
    }

    /**
     * Saves the ticks of one page of the list; everyone not on that page keeps what they have.
     *
     * @param int[] $shown The people on the page
     * @param int[] $ticked Those of them who may write
     * @return void
     */
    public static function save(array $shown, array $ticked): void {
        post::set_writers(array_merge(array_diff(post::writers(), $shown), array_intersect($shown, $ticked)));
    }
}
