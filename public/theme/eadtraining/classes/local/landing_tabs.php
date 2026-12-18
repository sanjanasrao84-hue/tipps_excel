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
 * The sub-sections of the landing page, shown as tabs and managed by the admin in landingfaculty.php: the page's own ones
 * (_editor/model/tipps-pillars) and those the admin added. Each can be in any section: the page's own and those of
 * landing_sections.
 *
 * Kept as JSON in the setting theme_eadtraining/landingtabs. Of the page's own tabs (keys of OWN): hidden (list), places
 * (key => section, the moved ones), order (key => position) and links (key => address of the button, the changed ones);
 * their texts are landing_texts. Of the added ones: custom (list of TEXTS, show, section and order). A section is one of
 * SECTIONS or the id of an added section.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_tabs {

    /** @var string Setting of theme_eadtraining that holds the tabs. */
    const SETTING = 'landingtabs';

    /** @var string The page's own tabs section. */
    const MAIN = 'pillars';

    /** @var string[] The page's sections a tab can be in. Not the top banner, nor the referral banner of the Dashboard. */
    const SECTIONS = [self::MAIN, 'stage', 'videos', 'guides', 'therapyhub', 'manuals', 'plans', 'courses', 'features', 'how', 'faculty',
        'students', 'faq'];

    /** @var array The page's own tabs, in their first order: field of the form => text key (landing_texts). */
    const OWN = [
        'updates' => [
            'tab' => 'tipps_pillars_updates_tab',
            'kicker' => 'tipps_updates_kicker',
            'heading' => 'tipps_updates_title',
            'text' => 'tipps_updates_text',
        ],
        'video' => [
            'tab' => 'tipps_pillars_video_tab',
            'kicker' => 'tipps_pillars_video_kicker',
            'heading' => 'tipps_pillars_video_title',
            'text' => 'tipps_pillars_video_text',
            'button' => 'tipps_pillars_video_go',
        ],
        'guide' => [
            'tab' => 'tipps_pillars_guide_tab',
            'kicker' => 'tipps_pillars_guide_kicker',
            'heading' => 'tipps_pillars_guide_title',
            'text' => 'tipps_pillars_guide_text',
            'button' => 'tipps_pillars_guide_go',
        ],
        'therapy' => [
            'tab' => 'tipps_pillars_therapy_tab',
            'kicker' => 'tipps_pillars_therapy_kicker',
            'heading' => 'tipps_pillars_therapy_title',
            'text' => 'tipps_pillars_therapy_text',
            'button' => 'tipps_pillars_therapy_go',
        ],
        'quiz' => [
            'tab' => 'tipps_pillars_quiz_tab',
            'kicker' => 'tipps_pillars_quiz_kicker',
            'heading' => 'tipps_pillars_quiz_question',
        ],
    ];

    /** @var string[] What the buttons of the page's own tabs open, as in the markup. */
    const LINKS = [
        'video' => '#tipps-videos',
        'guide' => '#tipps-guides',
        'therapy' => '#tipps-therapyhub',
    ];

    /** @var string[] What these opened before the sections they go to were there. */
    const OLD_LINKS = [
        'video' => '/course/search.php?search=video',
        'guide' => '/course/search.php?search=guidelines',
        'therapy' => '/course/search.php?search=psychotherapy',
    ];

    /** @var int[] Texts of an added tab => longest, in characters. */
    const TEXTS = ['tab' => 60, 'kicker' => 100, 'heading' => 200, 'text' => 5000, 'button' => 60, 'link' => 500];

    /**
     * What was saved.
     *
     * @return array hidden, places, order, links, custom
     */
    protected static function saved(): array {
        $saved = json_decode((string) get_config('theme_eadtraining', self::SETTING), true);
        $saved = (is_array($saved) ? $saved : ['hidden' => landing_texts::defaults('tabs')]) + ['hidden' => [], 'places' => [], 'links' => [], 'custom' => []];
        // Saved from a form that still had the old link: not a choice of the admin.
        $saved['links'] = array_diff_assoc($saved['links'], self::OLD_LINKS);
        if (!isset($saved['order'])) {
            // The page's own tabs first. Saved before they had an order, the added ones only had one among themselves.
            $saved['order'] = array_combine(array_keys(self::OWN), range(1, count(self::OWN)));
            foreach ($saved['custom'] as $i => &$item) {
                $item['order'] = count(self::OWN) + $i + 1;
            }
        }
        return $saved;
    }

    /**
     * Saves the form. An added tab needs a name, and a heading or a text, to be shown; its button both a text and a valid
     * link.
     *
     * @param array $own key of OWN => [show, section, order, link, the fields of OWN, more: text key => text]
     * @param array $custom list of TEXTS, section, show and order; what is not posted is removed
     * @return int how many tabs have something missing
     */
    public static function save(array $own, array $custom): int {
        $saved = self::saved();
        $sections = self::sections();
        $section = fn(array $row) => is_scalar($row['section'] ?? null) && isset($sections[$row['section']])
            ? (string) $row['section'] : self::MAIN;
        $incomplete = 0;
        $texts = [];
        foreach (self::OWN as $key => $fields) {
            if (!is_array($own[$key] ?? null)) {
                continue; // Not in the form: stays as it is.
            }
            $row = $own[$key];
            $saved['hidden'] = array_diff($saved['hidden'], [$key]);
            if (empty($row['show'])) {
                $saved['hidden'][] = $key;
            }
            $saved['places'][$key] = $section($row);
            $saved['order'][$key] = clean_param($row['order'] ?? 0, PARAM_INT);
            if (isset(self::LINKS[$key])) {
                $link = landing_sections::clean_texts($row, ['link' => self::TEXTS['link']])['link'];
                $valid = landing_sections::url($link) !== null;
                $incomplete += (int) ($link !== '' && !$valid);
                $saved['links'][$key] = $valid && $link !== self::LINKS[$key] ? $link : '';
            }
            foreach ($fields as $field => $textkey) {
                if (isset($row[$field])) {
                    $texts[$textkey] = $row[$field];
                }
            }
            $texts += array_intersect_key((array) ($row['more'] ?? []), array_flip(self::more($key)));
        }
        landing_texts::save($texts);

        $items = [];
        foreach ($custom as $row) {
            $item = is_array($row) ? landing_sections::clean_texts($row, self::TEXTS) : [];
            if (implode('', $item) === '') {
                continue;
            }
            $complete = $item['tab'] !== '' && ($item['heading'] !== '' || $item['text'] !== '');
            $incomplete += (int) (!$complete || !landing_sections::button_complete($item));
            $items[] = $item + [
                'show' => $complete && !empty($row['show']),
                'section' => $section($row),
                'order' => clean_param($row['order'] ?? 0, PARAM_INT),
            ];
        }
        usort($items, fn($a, $b) => $a['order'] <=> $b['order']);
        set_config(self::SETTING, json_encode([
            'hidden' => array_values($saved['hidden']),
            'places' => array_diff($saved['places'], [self::MAIN]),
            'order' => $saved['order'],
            'links' => array_filter($saved['links']),
            'custom' => $items,
        ], JSON_UNESCAPED_UNICODE), 'theme_eadtraining');
        return $incomplete;
    }

    /**
     * The other texts of one of the page's own tabs: its card, its lists, the answers of the quiz.
     *
     * @param string $key key of OWN
     * @return string[] text keys
     */
    protected static function more(string $key): array {
        return array_values(array_diff(array_keys(landing_texts::FIELDS[self::MAIN][$key]), self::OWN[$key]));
    }

    /**
     * The section each of the page's own tabs is in.
     *
     * @return string[] key of OWN => section; MAIN when its section was removed
     */
    protected static function places(): array {
        $places = self::saved()['places'];
        $sections = array_fill_keys(self::SECTIONS, true) + landing_sections::custom_names();
        $all = [];
        foreach (array_keys(self::OWN) as $key) {
            $all[$key] = isset($sections[$places[$key] ?? '']) ? (string) $places[$key] : self::MAIN;
        }
        return $all;
    }

    /**
     * Whether one of the page's own tabs is on the landing page.
     *
     * @param string $key key of OWN
     * @param array $hiddensections landing_sections::hidden()
     * @return bool
     */
    public static function is_shown(string $key, array $hiddensections): bool {
        return !in_array($key, self::saved()['hidden'], true) && !isset($hiddensections[self::places()[$key]]);
    }

    /**
     * The markup of the page's own tabs without those that are not shown (hidden, or in a hidden section), and with the
     * links the admin gave their buttons.
     *
     * @param string $html _editor/model/tipps-pillars/editor.html
     * @param array $hiddensections landing_sections::hidden()
     * @return string
     */
    public static function prepare(string $html, array $hiddensections): string {
        ['hidden' => $hidden, 'links' => $links] = self::saved();
        foreach (self::places() as $key => $section) {
            if (in_array($key, $hidden, true) || isset($hiddensections[$section])) {
                [$html] = self::cut($html, $key);
            } else if (($url = landing_sections::url($links[$key] ?? '')) !== null) {
                // The button, and the card next to it.
                $html = str_replace('href="' . self::LINKS[$key] . '"', 'href="' . s($url) . '"', $html);
            }
        }
        return $html;
    }

    /**
     * Cuts one of the page's own tabs out of the markup.
     *
     * @param string $html
     * @param string $key key of OWN
     * @return string[] the markup without it, and its panel (empty when it is not there)
     */
    protected static function cut(string $html, string $key): array {
        $pattern = "~<!-- tab {$key} -->.*?<!-- /tab {$key} -->\n?~s";
        $panel = preg_match($pattern, $html, $match) ? $match[0] : '';
        return [preg_replace([$pattern, "~<label><input[^>]*id=\"tipps-pillar-{$key}\".*?</label>\n?~s"], '', $html), $panel];
    }

    /**
     * Puts every tab in its section, in order.
     *
     * @param string $html the page's first sections, with the filled in markup of MAIN (prepare())
     * @param array $hiddensections landing_sections::hidden()
     * @param array $text strings of the section models, with the admin's changes
     * @return array [$html with MAIN without its tabs, or without MAIN when it has none; section => context of
     *      theme_eadtraining/landing_tabsblock, MAIN included]
     */
    public static function arrange(string $html, array $hiddensections, array $text): array {
        ['order' => $order, 'custom' => $custom] = self::saved();
        $bysection = [];
        foreach (self::places() as $key => $section) {
            [$html, $panel] = self::cut($html, $key);
            if ($panel !== '') {
                $bysection[$section][] = ['order' => $order[$key], 'inputid' => "tipps-pillar-{$key}",
                    'tab' => $text[self::OWN[$key]['tab']], 'panel' => $panel];
            }
        }
        foreach ($custom as $i => $item) {
            if ($item['show']) {
                $bysection[$item['section']][] = ['order' => $item['order'], 'inputid' => 'tipps-tab-' . ($i + 1),
                    'tabid' => $i + 1, 'tab' => $item['tab'], 'panel' => '', 'kicker' => $item['kicker'],
                    'heading' => $item['heading'], 'text' => nl2br(s($item['text'])),
                    'button' => landing_sections::button($item)];
            }
        }

        $blocks = [];
        $names = landing_sections::custom_names();
        foreach (array_merge(self::SECTIONS, array_keys($names)) as $section) {
            $tabs = isset($hiddensections[$section]) ? [] : $bysection[$section] ?? [];
            if (!$tabs) {
                continue;
            }
            usort($tabs, fn($a, $b) => $a['order'] <=> $b['order']);
            foreach ($tabs as $i => &$tab) {
                // The first tab is open.
                $tab += ['group' => "tipps-tabs-{$section}", 'checked' => $i === 0];
            }
            unset($tab);
            $blocks[$section] = [
                'label' => $names[$section] ?? landing_sections::name($section),
                // For links to the updates on the landing page: the menu opens their own page (layout/login.php).
                'anchor' => in_array('tipps-pillar-updates', array_column($tabs, 'inputid'), true) ? 'tipps-updates' : '',
                'tabs' => $tabs,
            ];
        }

        if (!isset($blocks[self::MAIN])) {
            $html = preg_replace('~<section class="tipps-pillars".*?</section>\n?~s', '', $html);
        } else if ($blocks[self::MAIN]['anchor'] === '') {
            $html = str_replace('<section class="tipps-pillars" id="tipps-updates"', '<section class="tipps-pillars"', $html);
        }
        return [$html, $blocks];
    }

    /**
     * The sections a tab can be in.
     *
     * @return string[] key or id => name
     */
    protected static function sections(): array {
        $names = [];
        foreach (self::SECTIONS as $key) {
            $names[$key] = $key === self::MAIN ? get_string('landingtabs_main', 'theme_eadtraining') : landing_sections::name($key);
        }
        return $names + landing_sections::custom_names();
    }

    /**
     * Context of the admin form (theme_eadtraining/landingfaculty_sections): all tabs in order, the page's own ones too.
     *
     * @return array
     */
    public static function export_form(): array {
        ['hidden' => $hidden, 'order' => $order, 'links' => $links, 'custom' => $custom] = self::saved();
        $sections = self::sections();
        $options = function (string $selected) use ($sections): array {
            $options = [];
            foreach ($sections as $key => $name) {
                $options[] = ['key' => $key, 'section' => $name, 'selected' => (string) $key === $selected];
            }
            return $options;
        };
        $example = fn($key) => get_string($key, 'theme_eadtraining');
        $examples = ['tab' => $example('landingtabs_tab_example'), 'kicker' => $example('landingtabs_kicker_example'),
            'heading' => $example('landingsections_heading_example'), 'text' => $example('landingtabs_text_example'),
            'button' => $example('landingsections_button_example'), 'link' => $example('landingsections_link_example')];
        $added = ['prefix' => 'tabs', 'own' => '', 'hastext' => true, 'hasbutton' => true, 'isquiz' => false, 'hasmore' => false,
            'more' => [], 'examples' => $examples];

        $items = [];
        foreach (self::places() as $key => $section) {
            $names = landing_texts::export_names(self::OWN[$key]);
            $more = landing_texts::export_fields(self::more($key));
            $items[] = array_map(fn($name) => $name['value'], $names) + [
                'prefix' => 'owntabs', 'index' => $key, 'own' => $names['tab']['original'], 'order' => $order[$key],
                'show' => !in_array($key, $hidden, true), 'sections' => $options($section),
                'hastext' => isset($names['text']), 'hasbutton' => isset($names['button']), 'isquiz' => $key === 'quiz',
                'link' => ($links[$key] ?? '') ?: (self::LINKS[$key] ?? ''), 'hasmore' => (bool) $more, 'more' => $more,
                // Emptied, a text goes back to the original.
                'examples' => array_map(fn($name) => $name['original'], $names) + ['link' => self::LINKS[$key] ?? ''],
            ];
        }
        foreach ($custom as $i => $item) {
            // Its section was removed: not on the page until the admin gives it another one and ticks it.
            $lost = !isset($sections[$item['section']]);
            $items[] = ['index' => $i, 'show' => $item['show'] && !$lost,
                'sections' => $options($lost ? self::MAIN : $item['section'])] + $item + $added;
        }
        usort($items, fn($a, $b) => $a['order'] <=> $b['order']);
        foreach ($items as $i => &$item) {
            $item['order'] = $i + 1;
        }
        unset($item);
        return [
            'items' => $items,
            // Copied by the Add sub-section button, which fills in the index.
            'blank' => ['index' => 'INDEX', 'order' => 0, 'show' => true, 'sections' => $options(self::MAIN)]
                + array_fill_keys(array_keys(self::TEXTS), '') + $added,
        ];
    }
}
