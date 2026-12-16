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
 * The faculty shown on the landing page (landingfaculty.php): name, qualifications and role, by default from the user's
 * profile (full name, institution and department).
 *
 * Until the admin saves that page for the first time, the sample cards of the design are shown.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_faculty extends landing_people {

    /** @var string Setting of theme_eadtraining that holds the choice. */
    const SETTING = 'landingfaculty';

    /** @var string[] Role archetypes that count as faculty. */
    const ARCHETYPES = ['editingteacher', 'teacher', 'coursecreator'];

    /** @var array Text of a card => user profile field used when it is empty (the name: fullname()). */
    const TEXTS = ['name' => null, 'degree' => 'institution', 'role' => 'department'];

    /**
     * Roles that count as faculty: teachers and course creators, the role approved Faculty signups get
     * (local_rolerequest) and other roles that see all grades, except managers.
     *
     * @return string[] role id => name
     */
    public static function roles(): array {
        $grading = get_roles_with_capability('moodle/grade:viewall', CAP_ALLOW);
        $signup = (int) get_config('local_rolerequest', 'facultyrole');
        $names = [];
        foreach (role_fix_names(get_all_roles(), \context_system::instance(), ROLENAME_ORIGINAL) as $role) {
            $isfaculty = in_array($role->archetype, self::ARCHETYPES, true) || (int) $role->id === $signup
                || isset($grading[$role->id]);
            if ($isfaculty && $role->archetype !== 'manager') {
                $names[(int) $role->id] = $role->localname;
            }
        }
        return $names;
    }

    /**
     * Context of theme_eadtraining/landing_faculty; null when there is nobody to show.
     *
     * @param array $text strings of the section models (_editor/model/_assets/lang)
     * @return array|null
     */
    public static function export(array $text): ?array {
        $people = [];
        // Nobody picked yet: the sample people, which only mindcare has (landing_texts::model_texts()).
        if (self::selection() === null) {
            for ($i = 1; isset($text["tipps_faculty_{$i}_name"]); $i++) {
                $person = ['initials' => self::initials($text["tipps_faculty_{$i}_name"])];
                foreach (array_keys(self::TEXTS) as $key) {
                    $person[$key] = $text["tipps_faculty_{$i}_{$key}"];
                }
                $people[] = $person;
            }
        } else {
            $people = self::cards();
        }
        return $people
            ? ['title' => $text['tipps_faculty_title'], 'text' => $text['tipps_faculty_text'], 'people' => $people] : null;
    }
}
