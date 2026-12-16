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
 * The students shown on the landing page (landingstudents.php): name, course or batch, and a comment.
 *
 * The page is public, so only the name comes from the user's profile; the admin writes the rest. Without any ticked
 * student the section is not shown.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_students extends landing_people {

    /** @var string Setting of theme_eadtraining that holds the choice. */
    const SETTING = 'landingstudents';

    /** @var array Text of a card => user profile field used when it is empty (only the name: fullname()). */
    const TEXTS = ['name' => null, 'course' => null, 'comment' => null];

    /** @var int Longest text, in characters. */
    const MAX_LENGTH = 400;

    /** @var int Students listed on the admin page besides the ones shown; the search finds the others. */
    const LIST_LIMIT = 30;

    /** @var string[] Text keys of the heading and the text under it (landing_texts). */
    const HEADINGS = ['title' => 'tipps_students_title', 'text' => 'tipps_students_text'];

    /**
     * The student roles.
     *
     * @return string[] role id => name
     */
    public static function roles(): array {
        $names = [];
        foreach (role_fix_names(get_all_roles(), \context_system::instance(), ROLENAME_ORIGINAL) as $role) {
            if ($role->archetype === 'student') {
                $names[(int) $role->id] = $role->localname;
            }
        }
        return $names;
    }

    /**
     * Students by name or email.
     *
     * @param string $search empty for all
     * @param int[] $exclude user ids left out
     * @return array [users by id, whether there are more]
     */
    public static function search(string $search, array $exclude): array {
        global $CFG, $DB;

        $roles = self::roles();
        if (!$roles) {
            return [[], false];
        }
        [$rolein, $params] = $DB->get_in_or_equal(array_keys($roles), SQL_PARAMS_NAMED, 'role');
        $params['guest'] = (int) $CFG->siteguest;
        $where = '';
        if ($exclude) {
            [$notin, $notparams] = $DB->get_in_or_equal($exclude, SQL_PARAMS_NAMED, 'not', false);
            $where .= " AND u.id $notin";
            $params += $notparams;
        }
        if ($search !== '') {
            $where .= ' AND (' . $DB->sql_like($DB->sql_fullname('u.firstname', 'u.lastname'), ':name', false) .
                ' OR ' . $DB->sql_like('u.email', ':email', false) . ')';
            $params['name'] = $params['email'] = '%' . $DB->sql_like_escape($search) . '%';
        }
        $ids = array_keys($DB->get_records_sql(
            "SELECT u.id, u.firstname, u.lastname
               FROM {user} u
              WHERE u.deleted = 0 AND u.suspended = 0 AND u.id <> :guest
                    AND EXISTS (SELECT 1 FROM {role_assignments} ra WHERE ra.userid = u.id AND ra.roleid $rolein) $where
           ORDER BY u.firstname, u.lastname, u.id", $params, 0, self::LIST_LIMIT + 1));
        return [self::users(array_slice($ids, 0, self::LIST_LIMIT)), count($ids) > self::LIST_LIMIT];
    }

    /**
     * Context of theme_eadtraining/landing_students; null when there is nobody to show.
     *
     * @param array $text strings of the section models, with the admin's changes
     * @return array|null
     */
    public static function export(array $text): ?array {
        $people = self::cards();
        return $people ? ['title' => $text[self::HEADINGS['title']], 'text' => $text[self::HEADINGS['text']],
            'people' => $people] : null;
    }
}
