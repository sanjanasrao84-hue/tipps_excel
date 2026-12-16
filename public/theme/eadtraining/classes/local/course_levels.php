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
 * Course levels (Beginner, Advanced...), defined by the admin in courselevels.php, which also puts the courses in them.
 * The landing page lists the courses by level. A level is only for display: it does not change who can open a course.
 *
 * Kept as JSON in the setting theme_eadtraining/courselevels: levels (list of [id, name, tag, text, show], in order), courses
 * (course id => level id, at most one level for a course) and hidden (ids of the courses not on the landing page). Until it is saved for the first time, the levels are the stages
 * of practice on the landing page's role cards. These levels keep the ids 1 to 3 and share their name, tag and description with
 * the cards: changing one changes the other.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_levels {

    /** @var string Setting of theme_eadtraining that holds the levels. */
    const SETTING = 'courselevels';

    /** @var int Longest name, in characters. */
    const MAX_NAME = 100;

    /** @var int Longest tag (the short label beside the name), in characters. */
    const MAX_TAG = 40;

    /** @var int Longest description, in characters. */
    const MAX_TEXT = 300;

    /** @var string[] The role cards of the landing page (tipps_stage_* in landing_texts). */
    const STAGES = ['pg', 'md', 'psy'];

    /** @var array Field of a level => [the same text of a role card, longest]. */
    const FIELDS = ['name' => ['title', self::MAX_NAME], 'tag' => ['tag', self::MAX_TAG], 'text' => ['text', self::MAX_TEXT]];

    /**
     * What was saved, or the stages of the role cards.
     *
     * @return array levels, courses, hidden
     */
    protected static function saved(): array {
        $saved = json_decode((string) get_config('theme_eadtraining', self::SETTING), true);
        $saved = (is_array($saved) ? $saved : ['levels' => self::stages()]) + ['levels' => [], 'courses' => [], 'hidden' => []];
        // Levels saved before they had a tag take the one of their role card.
        $tags = array_column(self::stages(), 'tag', 'id');
        $saved['levels'] = array_map(fn($level) => $level + ['show' => true, 'tag' => $tags[$level['id']] ?? ''], $saved['levels']);
        return $saved;
    }

    /**
     * The role cards as levels.
     *
     * @param bool $original with the texts in the code, not those the admin gave them
     * @return array list of [id, name, tag, text]
     */
    protected static function stages(bool $original = false): array {
        $text = array_merge(landing_texts::model_texts(), $original ? [] : landing_texts::changed());
        $levels = [];
        foreach (self::STAGES as $i => $stage) {
            $levels[$i] = ['id' => $i + 1];
            foreach (self::FIELDS as $field => [$part]) {
                $levels[$i][$field] = $text["tipps_stage_{$stage}_{$part}"];
            }
        }
        return $levels;
    }

    /**
     * Writes the setting.
     *
     * @param array $levels
     * @param array $courses
     * @param int[] $hidden
     */
    protected static function write(array $levels, array $courses, array $hidden): void {
        set_config(self::SETTING, json_encode(['levels' => $levels, 'courses' => $courses, 'hidden' => array_values($hidden)],
            JSON_UNESCAPED_UNICODE), 'theme_eadtraining');
    }

    /**
     * The levels, in order.
     *
     * @return array list of [id, name, tag, text, show]
     */
    public static function levels(): array {
        return self::saved()['levels'];
    }

    /**
     * The level of every course that has one.
     *
     * @return int[] course id => level id
     */
    public static function courses(): array {
        return self::saved()['courses'];
    }

    /**
     * The courses the admin took off the landing page.
     *
     * @return int[] course ids
     */
    public static function hidden(): array {
        return self::saved()['hidden'];
    }

    /**
     * Saves the levels: what is not posted, or has no name, is removed and its courses have no level any more.
     *
     * @param array $posted list of [id, name, tag, text, order, show]; id 0 for a new level
     * @return int number of levels
     */
    public static function save_levels(array $posted): int {
        $saved = self::saved();
        $free = array_fill_keys(array_column($saved['levels'], 'id'), true);
        // The first ids are those of the stages.
        $next = max([count(self::STAGES), ...array_keys($free)]) + 1;
        $originals = array_column(self::stages(true), null, 'id');
        $levels = [];
        foreach ($posted as $row) {
            if (!is_array($row)) {
                continue;
            }
            $clean = fn($key, $max) => \core_text::substr(trim(preg_replace('/\s+/u', ' ',
                clean_param((string) ($row[$key] ?? ''), PARAM_TEXT))), 0, $max);
            $name = $clean('name', self::MAX_NAME);
            if ($name === '') {
                continue;
            }
            $id = clean_param($row['id'] ?? 0, PARAM_INT);
            if (isset($free[$id])) {
                unset($free[$id]);
            } else {
                $id = $next++;
            }
            // Like the texts of its role card, an emptied one of a stage goes back to the original.
            $levels[] = ['id' => $id, 'name' => $name,
                'tag' => $clean('tag', self::MAX_TAG) ?: ($originals[$id]['tag'] ?? ''),
                'text' => $clean('text', self::MAX_TEXT) ?: ($originals[$id]['text'] ?? ''),
                'show' => !empty($row['show']),
                'order' => clean_param($row['order'] ?? 0, PARAM_INT)];
        }
        usort($levels, fn($a, $b) => $a['order'] <=> $b['order']);
        $levels = array_map(fn($level) => array_diff_key($level, ['order' => 0]), $levels);
        $ids = array_column($levels, 'id');
        self::write($levels, array_filter($saved['courses'], fn($id) => in_array($id, $ids)), $saved['hidden']);

        // The role cards of the stages say the same.
        $texts = [];
        foreach ($levels as $level) {
            if ($stage = self::STAGES[$level['id'] - 1] ?? null) {
                foreach (self::FIELDS as $field => [$part]) {
                    $texts["tipps_stage_{$stage}_{$part}"] = $level[$field];
                }
            }
        }
        landing_texts::save($texts);
        return count($levels);
    }

    /**
     * Gives the stages the texts of their role cards that the admin has just changed (landing_texts::save()).
     *
     * @param array $texts text key => text, the changed ones only
     */
    public static function update_stages(array $texts): void {
        if (!get_config('theme_eadtraining', self::SETTING)) {
            return; // Not saved yet: the levels are read from the cards.
        }
        ['levels' => $levels, 'courses' => $courses, 'hidden' => $hidden] = self::saved();
        $before = $levels;
        foreach ($levels as &$level) {
            $stage = self::STAGES[$level['id'] - 1] ?? '';
            foreach (self::FIELDS as $key => [$part, $max]) {
                if (isset($texts["tipps_stage_{$stage}_{$part}"])) {
                    $level[$key] = \core_text::substr($texts["tipps_stage_{$stage}_{$part}"], 0, $max);
                }
            }
        }
        unset($level);
        if ($levels !== $before) {
            self::write($levels, $courses, $hidden);
        }
    }

    /**
     * Saves the posted courses; the other courses stay as they are.
     *
     * @param array $posted course id => level id, 0 for none
     * @param array $shown course id => 1, the posted courses that are on the landing page
     */
    public static function save_courses(array $posted, array $shown): void {
        ['levels' => $levels, 'courses' => $courses, 'hidden' => $hidden] = self::saved();
        $hidden = array_merge(array_diff($hidden, array_keys($posted)),
            array_filter(array_keys($posted), fn($courseid) => empty($shown[$courseid])));
        $ids = array_column($levels, 'id');
        foreach ($posted as $courseid => $levelid) {
            $levelid = is_scalar($levelid) ? (int) $levelid : 0;
            unset($courses[(int) $courseid]);
            if (in_array($levelid, $ids, true)) {
                $courses[(int) $courseid] = $levelid;
            }
        }
        self::write($levels, $courses, $hidden);
    }

    /**
     * Course cards by level, in the order of the levels; the cards without a level come last. Levels without a card are
     * left out, and so are the courses and the levels, with their courses, that the admin hid. One group without a heading
     * when no card has a level.
     *
     * @param array $cards course_card::export() of each course
     * @return array list of [level => [id, name, tag, text]|null, tlcourses => cards]
     */
    public static function group(array $cards): array {
        ['levels' => $levels, 'courses' => $courses, 'hidden' => $hidden] = self::saved();
        $bylevel = [];
        foreach ($cards as $card) {
            if (in_array((int) $card['id'], $hidden, true)) {
                continue;
            }
            $bylevel[$courses[$card['id']] ?? 0][] = $card;
        }
        $groups = [];
        foreach ($levels as $level) {
            if ($level['show'] && isset($bylevel[$level['id']])) {
                $groups[] = ['level' => ['id' => $level['id'], 'name' => $level['name'], 'tag' => $level['tag'], 'text' => $level['text']],
                    'tlcourses' => $bylevel[$level['id']]];
            }
        }
        if (isset($bylevel[0])) {
            $other = ['id' => 0, 'name' => get_string('courselevels_other', 'theme_eadtraining'), 'tag' => '', 'text' => ''];
            $groups[] = ['level' => $groups ? $other : null, 'tlcourses' => $bylevel[0]];
        }
        return $groups;
    }

    /**
     * The courses of each role card, for its button (theme_eadtraining/landing_stagecourses).
     *
     * @param array $groups group()
     * @return array list of [stage, name, hascourses, tlcourses]
     */
    public static function by_stage(array $groups): array {
        $cards = [];
        foreach ($groups as $group) {
            $cards[$group['level']['id'] ?? 0] = $group['tlcourses'];
        }
        $names = array_column(self::stages(), 'name', 'id');
        $stages = [];
        foreach (self::STAGES as $i => $stage) {
            $courses = $cards[$i + 1] ?? [];
            $stages[] = ['stage' => $stage, 'name' => $names[$i + 1], 'hascourses' => (bool) $courses, 'tlcourses' => $courses];
        }
        return $stages;
    }
}
