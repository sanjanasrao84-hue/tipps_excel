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
 * The headings and other texts of the landing page, which the admin can change in landingfaculty.php.
 *
 * Only changed texts are kept, as JSON in the setting theme_eadtraining/landingtexts (key => text). The originals stay in
 * the code: keys tipps_* in _editor/model/_assets/lang/en.php, keys tealglass_* in the theme's language file. A text set
 * here is shown in every language. The texts the admin hid are a list of keys in theme_eadtraining/landingtextshidden; they
 * keep what they say.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_texts {

    /** @var string Setting of theme_eadtraining that holds the changed texts. */
    const SETTING = 'landingtexts';

    /** @var string Setting of theme_eadtraining that holds the keys of the hidden texts. */
    const SETTING_HIDDEN = 'landingtextshidden';

    /** @var string Stands for a hidden text until remove_hidden(): a character that no text has (private use). */
    const HIDDEN = "\u{E000}";

    /**
     * @var string[] What cannot be hidden: the names of tabs (a tab itself can be, landing_tabs), a quiz needs its question and
     *     options, and the others are not a text of their own on the page.
     */
    const ALWAYS_KINDS = ['tab', 'question', 'option', 'search', 'buttonlink', 'linkaddress', 'emptylist'];

    /** @var string[] Texts that cannot be hidden: nobody could log in without this button. */
    const ALWAYS = ['tipps_hero_login'];

    /** @var int Longest text, in characters. */
    const MAX_LENGTH = 1000;

    /** @var int Originals longer than this get a text box of several lines. */
    const LONG_TEXT = 70;

    /** @var string[] Sections whose texts are in a form of their own: the questions (landing_faq), landingstudents.php. */
    const OWN_FORM = ['faq', 'students'];

    /**
     * @var array Section => group => text key => what it is. The names shown to the admin are the language strings
     *     landingtexts_section_<section>, landingtexts_group_<group> and landingtexts_kind_<kind>.
     */
    const FIELDS = [
        'faculty' => [
            '' => [
                'tipps_faculty_title' => 'heading',
                'tipps_faculty_text' => 'text',
            ],
        ],
        'header' => [
            'menu' => [
                'tipps_hero_nav_updates' => 'menuitem',
                'tipps_hero_nav_video' => 'menuitem',
                'tipps_hero_nav_guidelines' => 'menuitem',
                'tipps_hero_nav_psychotherapy' => 'menuitem',
                'tipps_hero_nav_manuals' => 'menuitem',
                'tipps_hero_nav_ai' => 'menuitem',
                'tipps_hero_nav_new' => 'tag',
            ],
            'buttons' => [
                'tipps_hero_search' => 'search',
                'tipps_hero_login' => 'button',
                'tipps_hero_trial' => 'button',
            ],
        ],
        'banner' => [
            '' => [
                'tipps_hero_badge' => 'smallheading',
                'tipps_hero_title_1' => 'headingpart',
                'tipps_hero_title_2' => 'headingpart',
                'tipps_hero_title_3' => 'headingpart',
                'tipps_hero_title_4' => 'headingpart',
                'tipps_hero_lead' => 'text',
                'tipps_hero_explore' => 'button',
                'tipps_hero_plans' => 'button',
            ],
            'figures' => [
                'tipps_hero_stat_1' => 'figure',
                'tipps_hero_stat_1_text' => 'figuretext',
                'tipps_hero_stat_2' => 'figure',
                'tipps_hero_stat_2_text' => 'figuretext',
                'tipps_hero_stat_3' => 'figure',
                'tipps_hero_stat_3_text' => 'figuretext',
            ],
            'preview' => [
                'tipps_hero_work_title' => 'heading',
                'tipps_hero_work_live' => 'tag',
                'tipps_hero_video_tag' => 'cardtag',
                'tipps_hero_video_time' => 'videolength',
                'tipps_hero_video_title' => 'cardheading',
                'tipps_hero_video_link' => 'link',
                'tipps_hero_guide_label' => 'cardtag',
                'tipps_hero_guide_source' => 'source',
                'tipps_hero_guide_title' => 'cardheading',
                'tipps_hero_guide_text' => 'cardtext',
                'tipps_hero_ai_label' => 'cardheading',
                'tipps_hero_ai_text' => 'cardtext',
            ],
        ],
        'stage' => [
            '' => [
                'tipps_stage_title' => 'heading',
                'tipps_stage_text' => 'text',
                'tipps_stage_none' => 'emptylist',
            ],
            'pg' => [
                'tipps_stage_pg_tag' => 'tag',
                'tipps_stage_pg_title' => 'heading',
                'tipps_stage_pg_text' => 'text',
                'tipps_stage_pg_for' => 'recommended',
                'tipps_stage_pg_1' => 'point',
                'tipps_stage_pg_2' => 'point',
                'tipps_stage_pg_3' => 'point',
                'tipps_stage_pg_go' => 'button',
            ],
            'md' => [
                'tipps_stage_md_tag' => 'tag',
                'tipps_stage_md_title' => 'heading',
                'tipps_stage_md_text' => 'text',
                'tipps_stage_md_for' => 'recommended',
                'tipps_stage_md_1' => 'point',
                'tipps_stage_md_2' => 'point',
                'tipps_stage_md_3' => 'point',
                'tipps_stage_md_go' => 'button',
            ],
            'psy' => [
                'tipps_stage_psy_tag' => 'tag',
                'tipps_stage_psy_title' => 'heading',
                'tipps_stage_psy_text' => 'text',
                'tipps_stage_psy_for' => 'recommended',
                'tipps_stage_psy_1' => 'point',
                'tipps_stage_psy_2' => 'point',
                'tipps_stage_psy_3' => 'point',
                'tipps_stage_psy_go' => 'button',
            ],
        ],
        'pillars' => [
            '' => [
                'tipps_pillars_title' => 'heading',
                'tipps_pillars_text' => 'text',
            ],
            'updates' => [
                'tipps_pillars_updates_tab' => 'tab',
                'tipps_updates_kicker' => 'smallheading',
                'tipps_updates_title' => 'heading',
                'tipps_updates_text' => 'text',
                'tipps_updates_announcements' => 'listheading',
                'tipps_updates_allannouncements' => 'link',
                'tipps_updates_noannouncements' => 'emptylist',
                'tipps_updates_latest' => 'listheading',
                'tipps_updates_allupdates' => 'link',
                'tipps_updates_noupdates' => 'emptylist',
                'tipps_updates_added' => 'tag',
                'tipps_updates_changed' => 'tag',
            ],
            'video' => [
                'tipps_pillars_video_tab' => 'tab',
                'tipps_pillars_video_kicker' => 'smallheading',
                'tipps_pillars_video_title' => 'heading',
                'tipps_pillars_video_text' => 'text',
                'tipps_pillars_video_go' => 'button',
                'tipps_pillars_video_card_tag' => 'cardtag',
                'tipps_pillars_video_card_title' => 'cardheading',
                'tipps_pillars_video_card_text' => 'cardtext',
            ],
            'guide' => [
                'tipps_pillars_guide_tab' => 'tab',
                'tipps_pillars_guide_kicker' => 'smallheading',
                'tipps_pillars_guide_title' => 'heading',
                'tipps_pillars_guide_text' => 'text',
                'tipps_pillars_guide_go' => 'button',
                'tipps_pillars_guide_card_title' => 'cardheading',
                'tipps_pillars_guide_card_tag' => 'source',
                'tipps_pillars_guide_step_1' => 'step',
                'tipps_pillars_guide_step_1_text' => 'steptext',
                'tipps_pillars_guide_step_2' => 'step',
                'tipps_pillars_guide_step_2_text' => 'steptext',
            ],
            'therapy' => [
                'tipps_pillars_therapy_tab' => 'tab',
                'tipps_pillars_therapy_kicker' => 'smallheading',
                'tipps_pillars_therapy_title' => 'heading',
                'tipps_pillars_therapy_text' => 'text',
                'tipps_pillars_therapy_go' => 'button',
                'tipps_pillars_therapy_card_tag' => 'cardtag',
                'tipps_pillars_therapy_card_title' => 'cardheading',
                'tipps_pillars_therapy_card_text' => 'cardtext',
            ],
            'quiz' => [
                'tipps_pillars_quiz_tab' => 'tab',
                'tipps_pillars_quiz_kicker' => 'smallheading',
                'tipps_pillars_quiz_question' => 'question',
                'tipps_pillars_quiz_a' => 'option',
                'tipps_pillars_quiz_b' => 'option',
                'tipps_pillars_quiz_c' => 'option',
                'tipps_pillars_quiz_yes' => 'right',
                'tipps_pillars_quiz_no' => 'wrong',
                'tipps_pillars_quiz_why' => 'explanation',
            ],
        ],
        'videos' => [
            '' => [
                'tipps_videos_kicker' => 'smallheading',
                'tipps_videos_title' => 'heading',
                'tipps_videos_intro' => 'text',
                'tipps_videos_none' => 'emptylist',
            ],
        ],
        'guides' => [
            '' => [
                'tipps_guides_title' => 'heading',
                'tipps_guides_intro' => 'text',
                'tipps_guides_search' => 'search',
                'tipps_guides_nomatch' => 'emptylist',
                'tipps_guides_soon' => 'emptylist',
                'tipps_guides_nocourses' => 'emptylist',
                'tipps_guides_general' => 'listheading',
                'tipps_guides_protocol' => 'cardtag',
                'tipps_guides_pearl_label' => 'cardtag',
            ],
        ],
        'therapyhub' => [
            '' => [
                'tipps_therapyhub_kicker' => 'smallheading',
                'tipps_therapyhub_title' => 'heading',
                'tipps_therapyhub_intro' => 'text',
                'tipps_therapyhub_courses' => 'listheading',
                'tipps_therapyhub_nocourses' => 'emptylist',
                'tipps_therapyhub_role' => 'cardtag',
                'tipps_therapyhub_topicslabel' => 'listheading',
            ],
        ],
        'manuals' => [
            '' => [
                'tipps_manuals_kicker' => 'smallheading',
                'tipps_manuals_title' => 'heading',
                'tipps_manuals_intro' => 'text',
                'tipps_manuals_print' => 'button',
                'tipps_manuals_print_link' => 'buttonlink',
            ],
        ],
        'plans' => [
            '' => [
                'tipps_plans_kicker' => 'smallheading',
                'tipps_plans_title' => 'heading',
                'tipps_plans_text' => 'text',
                'tipps_plans_popular' => 'tag',
                'tipps_plans_choose' => 'button',
                'tipps_plans_saveupto' => 'saving',
            ],
            'planpoints' => [
                'tipps_plans_course' => 'point',
                'tipps_plans_allcourses' => 'point',
                'tipps_plans_newcourses' => 'point',
            ],
        ],
        'courses' => [
            '' => [
                'tealglass_courses_kicker' => 'smallheading',
                'tealglass_courses_title' => 'heading',
                'tealglass_courses_sub' => 'text',
                'tealglass_courses_none' => 'emptylist',
            ],
        ],
        'features' => [
            '' => [
                'tealglass_features_kicker' => 'smallheading',
                'tealglass_features_title' => 'heading',
                'tealglass_features_sub' => 'text',
            ],
            'cards' => [
                'tealglass_feature1_title' => 'cardheading',
                'tealglass_feature1_text' => 'cardtext',
                'tealglass_feature2_title' => 'cardheading',
                'tealglass_feature2_text' => 'cardtext',
                'tealglass_feature3_title' => 'cardheading',
                'tealglass_feature3_text' => 'cardtext',
            ],
        ],
        'how' => [
            '' => [
                'tealglass_how_kicker' => 'smallheading',
                'tealglass_how_title' => 'heading',
            ],
            'steps' => [
                'tealglass_step1_title' => 'step',
                'tealglass_step1_text' => 'steptext',
                'tealglass_step2_title' => 'step',
                'tealglass_step2_text' => 'steptext',
                'tealglass_step3_title' => 'step',
                'tealglass_step3_text' => 'steptext',
            ],
        ],
        'refer' => [
            '' => [
                'tipps_refer_tag' => 'tag',
                'tipps_refer_title' => 'heading',
                'tipps_refer_text' => 'text',
                'tipps_refer_go' => 'button',
                'tipps_refer_link' => 'buttonlink',
            ],
        ],
        'students' => [
            '' => [
                'tipps_students_title' => 'heading',
                'tipps_students_text' => 'text',
            ],
        ],
        'faq' => [
            '' => [
                'tipps_faq_title' => 'heading',
            ],
        ],
        'footer' => [
            '' => [
                'tipps_footer_about' => 'text',
            ],
            'platform' => [
                'tipps_footer_platform' => 'heading',
                'tipps_footer_updates' => 'linkname',
                'tipps_footer_updates_link' => 'linkaddress',
                'tipps_footer_video' => 'linkname',
                'tipps_footer_video_link' => 'linkaddress',
                'tipps_footer_guides' => 'linkname',
                'tipps_footer_guides_link' => 'linkaddress',
                'tipps_footer_therapyhub' => 'linkname',
                'tipps_footer_therapyhub_link' => 'linkaddress',
            ],
            'resources' => [
                'tipps_footer_resources' => 'heading',
                'tipps_footer_manuals' => 'linkname',
                'tipps_footer_manuals_link' => 'linkaddress',
                'tipps_footer_ai' => 'linkname',
                'tipps_footer_ai_link' => 'linkaddress',
                'tipps_verify' => 'linkname',
                'tipps_verify_link' => 'linkaddress',
            ],
        ],
    ];

    /**
     * The texts of the section models, as they are in the code.
     *
     * @return array key => text
     */
    public static function model_texts(): array {
        global $CFG;
        $stringlang = [];
        require($CFG->dirroot . '/theme/eadtraining/_editor/model/_assets/lang/en.php');
        if (self::is_tipps()) {
            return $stringlang;
        }
        // Without the tipps site's samples: its guidelines, manuals, questions and people.
        $samples = '/^tipps_(?:guides|therapyhub|manuals|faq|faculty)_\d+_/';
        $stringlang = array_filter($stringlang, fn($key) => !preg_match($samples, $key), ARRAY_FILTER_USE_KEY);
        return array_merge($stringlang, self::defaults('texts'));
    }

    /** @var string Slug of the tenant the texts and samples in the code were written for (database tipps_<slug>). */
    const SLUG = 'tipps';

    /** @var string[] The sites that are TIPPS (slugs; '' = the main site): built-in texts, samples, logo, trial signup. */
    const SITES = ['', self::SLUG];

    /**
     * Whether this is the site that the texts and samples in the code were written for.
     *
     * @return bool
     */
    public static function is_tipps(): bool {
        global $CFG;
        // config.php sets tenantslug; a config.php without it (older copy) only knows the tenant by its database.
        return isset($CFG->tenantslug) ? in_array($CFG->tenantslug, self::SITES, true) : $CFG->dbname === 'tipps_' . self::SLUG;
    }

    /**
     * What the landing page of every other site starts with, until its admin saves something else.
     *
     * @param string $what texts (key => text), or what is not shown: hiddentexts, sections or tabs (keys)
     * @return array empty on tipps
     */
    public static function defaults(string $what): array {
        global $CFG;
        static $defaults = null;
        if (self::is_tipps()) {
            return [];
        }
        $defaults ??= require($CFG->dirroot . '/theme/eadtraining/_editor/model/tipps-defaults.php');
        return $defaults[$what];
    }

    /**
     * Every text that can be changed, as it is in the code.
     *
     * @return array key => text
     */
    public static function originals(): array {
        $stringlang = self::model_texts();
        $texts = [];
        foreach (self::FIELDS as $groups) {
            foreach (array_merge(...array_values($groups)) as $key => $kind) {
                $texts[$key] = $stringlang[$key] ?? get_string($key, 'theme_eadtraining');
            }
        }
        return $texts;
    }

    /**
     * The texts the admin changed.
     *
     * @return array key => text
     */
    public static function changed(): array {
        $texts = json_decode((string) get_config('theme_eadtraining', self::SETTING), true);
        return is_array($texts) ? $texts : [];
    }

    /**
     * The texts that can be hidden.
     *
     * @return string[] keys
     */
    protected static function hideable(): array {
        $keys = [];
        foreach (array_diff_key(self::FIELDS, array_flip(self::OWN_FORM)) as $groups) {
            foreach (array_merge(...array_values($groups)) as $key => $kind) {
                if (!in_array($kind, self::ALWAYS_KINDS, true) && !in_array($key, self::ALWAYS, true)) {
                    $keys[] = $key;
                }
            }
        }
        return $keys;
    }

    /**
     * The texts the admin hid.
     *
     * @return string[] keys
     */
    public static function hidden(): array {
        $keys = json_decode((string) get_config('theme_eadtraining', self::SETTING_HIDDEN), true);
        $keys = is_array($keys) ? $keys : self::defaults('hiddentexts');
        return array_values(array_intersect(self::hideable(), $keys));
    }

    /**
     * Saves which texts are shown.
     *
     * @param array $shown key => 1; the texts that are not in it are hidden
     */
    public static function save_shown(array $shown): void {
        $hidden = array_filter(self::hideable(), fn($key) => empty($shown[$key]));
        set_config(self::SETTING_HIDDEN, json_encode(array_values($hidden)), 'theme_eadtraining');
    }

    /**
     * The texts for the page: the changed ones, and HIDDEN for those the admin hid. What is made with them has to go through
     * remove_hidden().
     *
     * @return array key => text
     */
    public static function for_page(): array {
        $hidden = array_fill_keys(self::hidden(), self::HIDDEN);
        if (isset($hidden['tipps_hero_nav_ai'])) {
            // The label of that menu item.
            $hidden['tipps_hero_nav_new'] = self::HIDDEN;
        }
        return array_merge(self::changed(), $hidden);
    }

    /**
     * Takes the hidden texts out of a page, with the elements that have nothing else in them but an icon.
     *
     * @param string $html
     * @return string
     */
    public static function remove_hidden(string $html): string {
        if (!str_contains($html, self::HIDDEN)) {
            return $html;
        }
        $mark = self::HIDDEN;
        $svg = '<svg\b[^>]*>(?:(?!</svg>).)*+</svg>';
        $icon = "{$svg}|<i aria-hidden=\"true\">{$svg}</i>|<div class=\"tl-feature-icon\" aria-hidden=\"true\">{$svg}</div>"
            . '|<div class="tl-step-num">\d</div>';
        $rest = "(?:\\s|{$mark}|{$icon})*+";
        do {
            $before = $html;
            // The list "A + B + C" of a role card.
            $html = preg_replace(["~\\s*\\+\\s*{$mark}~u", "~{$mark}\\s*\\+\\s*~u"], ['', $mark], $html) ?? $before;
            // The element becomes the mark, so that its parent goes too when it has nothing else.
            $html = preg_replace_callback("~<([a-z][a-z0-9]*)\\b[^<>]*>({$rest})</\\1>~su",
                fn($match) => str_contains($match[2], $mark) ? $mark : $match[0], $html) ?? $html;
        } while ($html !== $before);
        return str_replace(["{$mark}: ", $mark], '', $html);
    }

    /**
     * Saves the texts. An empty text, or one like the original, goes back to the original. A text that needs a number
     * ({$a}) and lost it is not saved.
     *
     * @param array $posted key => text
     * @return string[] labels of the texts that were not saved
     */
    public static function save(array $posted): array {
        $before = self::changed();
        // Questions and answers were among these texts before landing_faq, which starts from them: keep them.
        $changed = array_filter($before, fn($key) => preg_match('/^tipps_faq_\d/', $key), ARRAY_FILTER_USE_KEY);
        $refused = [];
        $labels = self::labels();
        foreach (self::originals() as $key => $original) {
            if (!isset($posted[$key]) || !is_string($posted[$key])) {
                $text = $before[$key] ?? '';
            } else {
                $text = trim(preg_replace('/\s+/u', ' ', clean_param($posted[$key], PARAM_TEXT)));
                $text = \core_text::substr($text, 0, self::MAX_LENGTH);
                if ($text !== '' && str_contains($original, '{$a}') && !str_contains($text, '{$a}')) {
                    $refused[] = $labels[$key];
                    $text = $before[$key] ?? '';
                }
            }
            if ($text !== '' && $text !== $original) {
                $changed[$key] = $text;
            }
        }
        set_config(self::SETTING, json_encode($changed, JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE), 'theme_eadtraining');

        // The course levels of the role cards have the same texts.
        $originals = self::originals();
        $now = array_merge($originals, $changed);
        course_levels::update_stages(array_diff_assoc(array_intersect_key($now, $originals), array_merge($originals, $before)));
        return $refused;
    }

    /**
     * Some of the texts, for a form that lists what they are the names of.
     *
     * @param string[] $keys name of the field => text key
     * @return array name of the field => [value, original]
     */
    public static function export_names(array $keys): array {
        $originals = self::originals();
        $changed = self::changed();
        return array_map(fn($key) => ['value' => $changed[$key] ?? $originals[$key], 'original' => $originals[$key]], $keys);
    }

    /**
     * Some of the texts as fields of a form.
     *
     * @param string[] $keys text keys
     * @return array list of [key, label, value, original]
     */
    public static function export_fields(array $keys): array {
        $labels = self::labels();
        $fields = [];
        foreach (self::export_names(array_combine($keys, $keys)) as $key => $name) {
            $fields[] = ['key' => $key, 'label' => $labels[$key]] + $name;
        }
        return $fields;
    }

    /**
     * Saves the names of such a form; the other texts stay as they are.
     *
     * @param string[] $keys name of the field => text key
     * @param array $posted name of the field => text
     */
    public static function save_names(array $keys, array $posted): void {
        $texts = [];
        foreach (array_intersect_key($keys, $posted) as $field => $key) {
            $texts[$key] = $posted[$field];
        }
        self::save($texts);
    }

    /**
     * Name of every text, within its group: "Heading", "Button 1", "Button 2".
     *
     * @return array key => label
     */
    protected static function labels(): array {
        $labels = [];
        foreach (self::FIELDS as $groups) {
            foreach ($groups as $fields) {
                $total = array_count_values($fields);
                $number = [];
                foreach ($fields as $key => $kind) {
                    $number[$kind] = ($number[$kind] ?? 0) + 1;
                    $labels[$key] = get_string("landingtexts_kind_{$kind}", 'theme_eadtraining')
                        . ($total[$kind] > 1 ? " {$number[$kind]}" : '');
                }
            }
        }
        return $labels;
    }

    /**
     * Context of the admin form (sections of theme_eadtraining/landingfaculty).
     *
     * @return array
     */
    public static function export_form(): array {
        $originals = self::originals();
        $changed = self::changed();
        $labels = self::labels();
        $hideable = self::hideable();
        $hidden = self::hidden();
        $hiddensections = landing_sections::hidden();
        $sections = [];
        foreach (self::FIELDS as $section => $groups) {
            if (in_array($section, self::OWN_FORM, true)) {
                continue;
            }
            $count = 0;
            $hiddencount = 0;
            $items = [];
            foreach ($groups as $group => $fields) {
                $rows = [];
                foreach (array_keys($fields) as $key) {
                    $ischanged = isset($changed[$key]);
                    $count += (int) $ischanged;
                    $ishidden = in_array($key, $hidden, true);
                    $hiddencount += (int) $ishidden;
                    $rows[] = [
                        'key' => $key,
                        'label' => $labels[$key],
                        'value' => $changed[$key] ?? $originals[$key],
                        'original' => $originals[$key],
                        'changed' => $ischanged,
                        'canhide' => in_array($key, $hideable, true),
                        'show' => !$ishidden,
                        'long' => \core_text::strlen($originals[$key]) > self::LONG_TEXT,
                        'number' => str_contains($originals[$key], '{$a}'),
                    ];
                }
                $items[] = [
                    'name' => $group === '' ? '' : get_string("landingtexts_group_{$group}", 'theme_eadtraining'),
                    'note' => $group === 'quiz' ? get_string('landingtexts_quiznote', 'theme_eadtraining') : '',
                    'fields' => $rows,
                ];
            }
            $sections[] = [
                'section' => $section,
                // The menu, the top banner and the footer always stay.
                'canhidesection' => in_array($section, landing_sections::SECTIONS, true),
                'showsection' => !isset($hiddensections[$section]),
                'name' => get_string("landingtexts_section_{$section}", 'theme_eadtraining'),
                'changedcount' => $count ? get_string('landingtexts_changed', 'theme_eadtraining', $count) : '',
                'hiddencount' => $hiddencount ? get_string('landingtexts_hidden', 'theme_eadtraining', $hiddencount) : '',
                'groups' => $items,
            ];
        }
        return $sections;
    }
}
