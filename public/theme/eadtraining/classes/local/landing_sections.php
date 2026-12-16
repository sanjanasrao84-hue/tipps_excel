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
 * The sections of the landing page, managed by the admin in landingfaculty.php: which of the page's own sections are
 * shown, and the sections the admin added (heading, text and button).
 *
 * Kept as JSON in the setting theme_eadtraining/landingsections: hidden (keys of SECTIONS) and custom (list, in order,
 * each with an id that its sub-sections, landing_tabs, refer to) and lastid, the last id given.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_sections {

    /** @var string Setting of theme_eadtraining that holds the sections. */
    const SETTING = 'landingsections';

    /** @var string[] The sections that can be hidden, as on the page. The top banner, with the Log in button, stays. */
    const SECTIONS = ['stage', 'pillars', 'videos', 'guides', 'therapyhub', 'manuals', 'plans', 'courses', 'features', 'how', 'faculty',
        'students', 'faq', 'refer'];

    /** @var string[] Section => key of its heading on the page (landing_texts), which the admin can change in the list. */
    const HEADINGS = [
        'stage' => 'tipps_stage_title',
        'pillars' => 'tipps_pillars_title',
        'videos' => 'tipps_videos_title',
        'guides' => 'tipps_guides_title',
        'therapyhub' => 'tipps_therapyhub_title',
        'manuals' => 'tipps_manuals_title',
        'plans' => 'tipps_plans_title',
        'courses' => 'tealglass_courses_title',
        'features' => 'tealglass_features_title',
        'how' => 'tealglass_how_title',
        'faculty' => 'tipps_faculty_title',
        'students' => 'tipps_students_title',
        'faq' => 'tipps_faq_title',
        'refer' => 'tipps_refer_title',
    ];

    /** @var string[] The sections an added section can follow: all but the referral banner, which is on the Dashboard. */
    const PLACES = ['banner', 'stage', 'pillars', 'videos', 'guides', 'therapyhub', 'manuals', 'plans', 'courses', 'features', 'how',
        'faculty', 'students', 'faq'];

    /** @var int[] Texts of an added section => longest, in characters. */
    const TEXTS = ['heading' => 200, 'text' => 5000, 'button' => 60, 'link' => 500];

    /**
     * What was saved.
     *
     * @return array hidden, custom, lastid
     */
    protected static function saved(): array {
        $saved = json_decode((string) get_config('theme_eadtraining', self::SETTING), true);
        $saved = (is_array($saved) ? $saved : ['hidden' => landing_texts::defaults('sections')]) + ['hidden' => [], 'custom' => []];
        foreach ($saved['custom'] as $i => &$item) {
            $item += ['id' => $i + 1]; // Saved before sections had an id.
            // Saved when the referral banner was still on the landing page, after the faculty.
            $item['place'] = $item['place'] === 'refer' ? 'faculty' : $item['place'];
        }
        unset($item);
        return $saved + ['lastid' => max([0, ...array_column($saved['custom'], 'id')])];
    }

    /**
     * The sections the admin added, also the ones not shown.
     *
     * @return string[] id => heading, or the start of the text
     */
    public static function custom_names(): array {
        $names = [];
        foreach (self::saved()['custom'] as $item) {
            $names[$item['id']] = $item['heading'] !== '' ? $item['heading'] : shorten_text($item['text'], 60);
        }
        return $names;
    }

    /**
     * Cleans the texts of a posted row. Only those called text and points keep their line breaks.
     *
     * @param array $row
     * @param int[] $texts key => longest, in characters
     * @return string[] key => text
     */
    public static function clean_texts(array $row, array $texts): array {
        $item = [];
        foreach ($texts as $key => $max) {
            $value = is_scalar($row[$key] ?? '') ? (string) ($row[$key] ?? '') : '';
            $value = str_replace(["\r\n", "\r"], "\n", clean_param($value, PARAM_TEXT));
            $value = in_array($key, ['text', 'points'], true) ? $value : preg_replace('/\s+/u', ' ', $value);
            $item[$key] = \core_text::substr(trim($value), 0, $max);
        }
        return $item;
    }

    /**
     * Whether a button has both a text and a valid link, or neither.
     *
     * @param array $item button, link
     * @return bool
     */
    public static function button_complete(array $item): bool {
        return ($item['button'] === '' && $item['link'] === '') || self::button($item) !== null;
    }

    /**
     * Template context of a button.
     *
     * @param array $item button, link
     * @return array|null null when its text or a valid link is missing
     */
    public static function button(array $item): ?array {
        $url = $item['button'] !== '' ? self::url($item['link']) : null;
        return $url !== null ? ['label' => $item['button'], 'url' => $url] : null;
    }

    /**
     * The hidden sections.
     *
     * @return array key => true
     */
    public static function hidden(): array {
        return array_fill_keys(self::saved()['hidden'], true);
    }

    /**
     * Saves the form. An added section needs a heading or a text to be shown, its button both a text and a valid link.
     *
     * @param array $shown key => 1, the ticked sections
     * @param array $custom list of [id, show, place, order, heading, text, button, link]; what is not posted is removed
     * @return int how many added sections have something missing
     */
    public static function save(array $shown, array $custom): int {
        ['custom' => $before, 'lastid' => $lastid] = self::saved();
        $free = array_fill_keys(array_column($before, 'id'), true);
        $items = [];
        $incomplete = 0;
        foreach ($custom as $row) {
            if (!is_array($row)) {
                continue;
            }
            $item = self::clean_texts($row, self::TEXTS);
            if (implode('', $item) === '') {
                continue;
            }
            $complete = $item['heading'] !== '' || $item['text'] !== '';
            $incomplete += (int) (!$complete || !self::button_complete($item));
            $id = clean_param($row['id'] ?? 0, PARAM_INT);
            if (isset($free[$id])) {
                unset($free[$id]);
            } else {
                $id = ++$lastid;
            }
            $place = $row['place'] ?? '';
            $items[] = $item + [
                'id' => $id,
                'show' => $complete && !empty($row['show']),
                'place' => in_array($place, self::PLACES, true) ? $place : 'faq',
                'order' => clean_param($row['order'] ?? 0, PARAM_INT),
            ];
        }
        usort($items, fn($a, $b) => $a['order'] <=> $b['order']);
        $hidden = array_values(array_filter(self::SECTIONS, fn($key) => empty($shown[$key])));
        set_config(self::SETTING, json_encode(['hidden' => $hidden, 'custom' => $items, 'lastid' => $lastid],
            JSON_UNESCAPED_UNICODE), 'theme_eadtraining');
        return $incomplete;
    }

    /**
     * Saves which sections are shown, of those whose texts are in the Headings and texts form; everything else stays.
     *
     * @param array $shown key => 1; the sections of that form that are not in it are hidden
     */
    public static function save_shown(array $shown): void {
        $saved = self::saved();
        $inform = array_diff(self::SECTIONS, landing_texts::OWN_FORM);
        $saved['hidden'] = array_merge(array_diff($saved['hidden'], $inform),
            array_filter($inform, fn($key) => empty($shown[$key])));
        set_config(self::SETTING, json_encode($saved, JSON_UNESCAPED_UNICODE), 'theme_eadtraining');
    }

    /**
     * The address of a button: a web address, a page of this site (/course/index.php) or a place on the page (#tl-courses).
     *
     * @param string $link
     * @return string|null null when it is not one of these
     */
    public static function url(string $link): ?string {
        global $CFG;

        if (preg_match('/^#[\w-]+$/', $link)) {
            return $link;
        }
        if (preg_match('~^/(?!/)~', $link)) {
            $link = $CFG->wwwroot . $link;
        } else if (preg_match('/^www\./i', $link)) {
            $link = "https://$link";
        }
        return preg_match('~^https?://~i', $link) ? (clean_param($link, PARAM_URL) ?: null) : null;
    }

    /**
     * The added sections that are shown, by the section they follow.
     *
     * @return array[] place => list of contexts of theme_eadtraining/landing_section
     */
    public static function export(): array {
        $places = [];
        foreach (self::saved()['custom'] as $item) {
            if ($item['show']) {
                $places[$item['place']][] = [
                    'heading' => $item['heading'],
                    'text' => nl2br(s($item['text'])),
                    'button' => self::button($item),
                    'id' => $item['id'],
                ];
            }
        }
        return $places;
    }

    /**
     * Context of the admin form (theme_eadtraining/landingfaculty_sections).
     *
     * @return array
     */
    public static function export_form(): array {
        $hidden = self::hidden();
        // The sub-sections, in the section they are in, with their place among those.
        $tabs = landing_tabs::export_form();
        $bysection = [];
        foreach ($tabs['items'] as $tab) {
            $in = array_column(array_filter($tab['sections'], fn($section) => $section['selected']), 'key')[0];
            $bysection[$in][] = ['order' => count($bysection[$in] ?? []) + 1] + $tab;
        }
        $subs = fn($section) => ['section' => $section, 'tabs' => $bysection[$section] ?? []];
        $headings = landing_texts::export_names(self::HEADINGS);
        $sections = [];
        foreach (self::SECTIONS as $key) {
            $sections[] = ['key' => $key, 'name' => self::name($key), 'show' => !isset($hidden[$key]),
                'subs' => in_array($key, landing_tabs::SECTIONS, true) ? $subs($key) : null] + $headings[$key];
        }
        $items = [];
        foreach (self::saved()['custom'] as $i => $item) {
            $items[] = ['index' => $i, 'order' => $i + 1, 'places' => self::places($item['place']), 'subs' => $subs($item['id'])] + $item;
        }
        return [
            'own' => $sections,
            'items' => $items,
            // Copied by the Add section button, which fills in the index.
            'blanktab' => $tabs['blank'],
            'blank' => ['index' => 'INDEX', 'id' => 0, 'subs' => null, 'order' => 0, 'show' => true, 'places' => self::places('faq')]
                + array_fill_keys(array_keys(self::TEXTS), ''),
        ];
    }

    /**
     * The places an added section can have, for a select.
     *
     * @param string $selected
     * @return array
     */
    protected static function places(string $selected): array {
        return array_map(fn($key) => ['key' => $key, 'place' => self::name($key), 'selected' => $key === $selected],
            self::PLACES);
    }

    /**
     * Name of a section.
     *
     * @param string $key
     * @return string
     */
    public static function name(string $key): string {
        return get_string("landingtexts_section_$key", 'theme_eadtraining');
    }
}
