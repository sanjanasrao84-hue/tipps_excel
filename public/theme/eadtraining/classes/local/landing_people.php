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
 * Users a site admin picks for the landing page, and what their cards say: the faculty and the students.
 *
 * Nobody is shown without being ticked. The choice is kept as JSON in a setting of theme_eadtraining: user id => texts
 * and order, the ticked users only.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class landing_people {

    /** @var string Setting of theme_eadtraining that holds the choice. */
    const SETTING = '';

    /** @var array Text of a card => user profile field used when it is empty, null for none (the name: fullname()). */
    const TEXTS = ['name' => null];

    /** @var int Longest text, in characters. */
    const MAX_LENGTH = 120;

    /**
     * The roles whose users can be picked.
     *
     * @return string[] role id => name
     */
    abstract public static function roles(): array;

    /**
     * Active users with one of the roles anywhere on the site, by name, with their role names in ->rolenames.
     *
     * @param int[]|null $userids only these users
     * @return \stdClass[] by user id
     */
    public static function users(?array $userids = null): array {
        global $CFG, $DB;

        $roles = static::roles();
        if (!$roles || $userids === []) {
            return [];
        }
        [$rolein, $params] = $DB->get_in_or_equal(array_keys($roles), SQL_PARAMS_NAMED, 'role');
        $userwhere = '';
        if ($userids !== null) {
            [$userin, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'user');
            $userwhere = "AND u.id $userin";
            $params += $userparams;
        }
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $params['guest'] = (int) $CFG->siteguest;
        $rows = $DB->get_recordset_sql(
            "SELECT DISTINCT u.id, u.email, u.institution, u.department, ra.roleid, $namefields
               FROM {user} u
               JOIN {role_assignments} ra ON ra.userid = u.id
              WHERE ra.roleid $rolein AND u.deleted = 0 AND u.suspended = 0 AND u.id <> :guest $userwhere
           ORDER BY u.firstname, u.lastname, u.id", $params);
        $users = [];
        foreach ($rows as $row) {
            $users[$row->id] = $users[$row->id] ?? $row;
            $users[$row->id]->rolenames[$row->roleid] = $roles[$row->roleid];
        }
        $rows->close();
        return $users;
    }

    /**
     * The saved choice; null when the admin has not made one yet.
     *
     * @return array|null user id => [name, degree, role, order]
     */
    public static function selection(): ?array {
        $value = get_config('theme_eadtraining', static::SETTING);
        if ($value === false || $value === null || $value === '') {
            return null;
        }
        return json_decode($value, true) ?: [];
    }

    /**
     * Saves the choice. Only users with one of the roles are kept.
     *
     * @param array $people user id => [show, name, degree, role, order] as posted
     * @return int how many people are shown
     */
    public static function save(array $people): int {
        $selection = [];
        $shown = array_filter($people, fn($person) => is_array($person) && !empty($person['show']));
        foreach (array_keys(static::users(array_map('intval', array_keys($shown)))) as $userid) {
            $entry = ['order' => max(0, min(999, clean_param($shown[$userid]['order'] ?? 0, PARAM_INT)))];
            foreach (array_keys(static::TEXTS) as $key) {
                $text = trim(clean_param((string) ($shown[$userid][$key] ?? ''), PARAM_TEXT));
                $entry[$key] = \core_text::substr($text, 0, static::MAX_LENGTH);
            }
            $selection[$userid] = $entry;
        }
        set_config(static::SETTING, json_encode($selection, JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE), 'theme_eadtraining');
        return count($selection);
    }

    /**
     * What a card says when the admin leaves a text empty.
     *
     * @param \stdClass $user
     * @return array text => value
     */
    public static function from_profile(\stdClass $user): array {
        $texts = [];
        foreach (static::TEXTS as $key => $field) {
            $texts[$key] = $key === 'name' ? fullname($user) : ($field === null ? '' : trim((string) $user->$field));
        }
        return $texts;
    }

    /**
     * The cards of the picked users. Someone who lost the role, was suspended or deleted is no longer shown. The order
     * number comes first, then the name.
     *
     * @return array list of texts, with the initials
     */
    protected static function cards(): array {
        $selection = static::selection() ?? [];
        $users = static::users(array_map('intval', array_keys($selection)));
        uasort($users, fn($a, $b) => $selection[$a->id]['order'] <=> $selection[$b->id]['order']);
        $cards = [];
        foreach ($users as $user) {
            $own = array_filter(array_intersect_key($selection[$user->id], static::TEXTS), fn($value) => $value !== '');
            $card = $own + static::from_profile($user);
            $cards[] = $card + ['initials' => static::initials($card['name'])];
        }
        return $cards;
    }

    /**
     * Initials of a name without titles and degrees: "Dr. Sneha Rao, PhD" gives SR.
     *
     * @param string $name
     * @return string
     */
    public static function initials(string $name): string {
        $name = trim(explode(',', $name)[0]);
        $name = preg_replace('/^(?:(?:dr|prof|professor|mr|mrs|ms|miss)\b\.?\s*)+(?=\S)/iu', '', $name);
        $words = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return '';
        }
        $first = \core_text::substr($words[0], 0, 1);
        $last = count($words) > 1 ? \core_text::substr(end($words), 0, 1) : '';
        return \core_text::strtoupper($first . $last);
    }
}
