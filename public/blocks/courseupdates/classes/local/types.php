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

namespace block_courseupdates\local;

/**
 * The kinds of update, with their icon. Labels are the language strings type_<key>.
 *
 * To add a kind: add it here and its type_<key> string, then produce items of it in a source
 * (source\logstore for logged events, source\calendar for dates).
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class types {

    /** @var array Key => Font Awesome icon (theme_eadtraining and Moodle core ship Font Awesome 6). */
    const ICONS = [
        'newactivity' => 'fa-shapes',
        'newresource' => 'fa-file-lines',
        'contentupdated' => 'fa-pen-to-square',
        'announcement' => 'fa-bullhorn',
        'courseupdate' => 'fa-bolt',
        'forumpost' => 'fa-comments',
        'deadline' => 'fa-calendar-day',
        'quizopened' => 'fa-circle-question',
        'gradeposted' => 'fa-star',
        'submission' => 'fa-file-arrow-up',
        'quizattempt' => 'fa-list-check',
        'enrolment' => 'fa-user-plus',
        'coursechanged' => 'fa-sliders',
    ];

    /** @var string[] Kinds not shown unless an admin ticks them: announcements have their own Dashboard section. */
    const OFF_BY_DEFAULT = ['announcement'];

    /**
     * The kinds shown by default.
     *
     * @return string[]
     */
    public static function defaults(): array {
        return array_values(array_diff(array_keys(self::ICONS), self::OFF_BY_DEFAULT));
    }

    /**
     * The kinds the site shows (setting block_courseupdates/types; the defaults when not set).
     *
     * @return string[]
     */
    public static function enabled(): array {
        $setting = get_config('block_courseupdates', 'types');
        if ($setting === false || $setting === null) {
            return self::defaults();
        }
        $chosen = array_filter(explode(',', (string) $setting));
        return array_values(array_intersect(array_keys(self::ICONS), $chosen));
    }

    /**
     * Whether a kind is shown.
     *
     * @param string $type
     * @return bool
     */
    public static function is_enabled(string $type): bool {
        static $enabled = null;
        if ($enabled === null || (defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            $enabled = array_flip(self::enabled());
        }
        return isset($enabled[$type]);
    }

    /**
     * Choices for the admin setting.
     *
     * @return array
     */
    public static function choices(): array {
        $choices = [];
        foreach (array_keys(self::ICONS) as $key) {
            $choices[$key] = get_string('type_' . $key, 'block_courseupdates');
        }
        return $choices;
    }
}
