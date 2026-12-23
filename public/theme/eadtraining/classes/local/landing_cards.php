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
 * The landing page sections made of cards: clinical guidelines, psychotherapy hub and exam manuals. The admin manages the
 * cards in landingfaculty.php; the headings of the sections are landing_texts.
 *
 * Kept as JSON in the setting theme_eadtraining/landingcards: section => list of cards, in order,
 * separate, the sections
 * that are a page of their own instead of a part of the landing page, levels, section => level whose courses it goes by, and starters,
 * whether the guidelines were saved since the ones for each course were added. A section that was never saved has the cards of the code:
 * keys tipps_<section>_<number>_<field> in _editor/model/_assets/lang/en.php.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_cards {

    /** @var string Setting of theme_eadtraining that holds the cards. */
    const SETTING = 'landingcards';

    /** @var array Section => text of a card => longest, in characters. The template is theme_eadtraining/landing_<section>. */
    const SECTIONS = [
        'videos' => ['heading' => 200, 'tag' => 100, 'text' => 2000, 'length' => 20, 'link' => 500],
        'guides' => ['heading' => 200, 'tag' => 100, 'text' => 2000, 'pearl' => 1000, 'button' => 60, 'link' => 500],
        'therapyhub' => ['heading' => 200, 'tag' => 100, 'text' => 2000, 'points' => 1000, 'note' => 200, 'button' => 60,
            'link' => 500, 'button2' => 60, 'link2' => 500],
        'manuals' => ['heading' => 200, 'tag' => 100, 'text' => 2000, 'button' => 60, 'link' => 500],
    ];

    /** @var string[] Section => an option of its cards, a tick box. */
    const OPTIONS = ['guides' => 'plain', 'therapyhub' => 'dark', 'manuals' => 'locked'];

    /** @var string[] The sections that are a page of their own until the admin says otherwise. */
    const SEPARATE = ['videos', 'guides', 'therapyhub', 'manuals'];

    /** @var int[] Sections that go by the courses of a level (course_levels) => the level until the admin chooses another one. */
    const LEVELS = ['guides' => 2, 'therapyhub' => 3];

    /** @var string[] Those of LEVELS that list the courses themselves. The guidelines only show the cards of these courses. */
    const LISTS_COURSES = ['therapyhub'];

    /** @var string[] Sections whose cards belong to a course: course, its id, or 0 for all courses. */
    const OF_COURSE = ['guides'];

    /** @var string[] Texts with a box of several lines. */
    const LONG = ['text', 'pearl', 'points'];

    /**
     * What was saved.
     *
     * @return array section => cards, separate and levels
     */
    protected static function saved(): array {
        $saved = json_decode((string) get_config('theme_eadtraining', self::SETTING), true);
        return (is_array($saved) ? $saved : []) + ['separate' => self::SEPARATE, 'levels' => []];
    }

    /**
     * Whether a section is a page of its own.
     *
     * @param string $section
     * @return bool
     */
    public static function is_separate(string $section): bool {
        $saved = self::saved();
        // A section that was never saved is as in the code, whatever was saved for the others.
        return in_array($section, isset($saved[$section]) ? $saved['separate'] : self::SEPARATE, true);
    }

    /**
     * The level whose courses a section lists.
     *
     * @param string $section
     * @return int id of the level, 0 for none
     */
    public static function level(string $section): int {
        return (int) (self::saved()['levels'][$section] ?? self::LEVELS[$section] ?? 0);
    }

    /**
     * Address of the page of a section: the landing page (layout/login.php) with this section only.
     *
     * @param string $section
     * @return string
     */
    public static function page_url(string $section): string {
        global $CFG;
        return "{$CFG->wwwroot}/login/index.php?tlpage={$section}";
    }

    /**
     * All cards of a section in order, also the ones not shown.
     *
     * @param string $section key of SECTIONS
     * @return array list of [show, the texts of SECTIONS, the option of OPTIONS]
     */
    protected static function cards(string $section): array {
        $saved = self::saved();
        $cards = is_array($saved[$section] ?? null) ? $saved[$section] : null;
        $ofcourse = in_array($section, self::OF_COURSE, true);
        if (!$ofcourse && !in_array($section, self::LISTS_COURSES, true)) {
            return $cards ?? self::examples($section);
        }
        // These go by real courses: the examples that are for none are left out, also when they were saved unchanged with
        // the form.
        $examples = self::examples($section);
        $starters = array_filter($examples, fn($card) => !empty($card['course']));
        $texts = fn($card) => array_intersect_key($card, self::SECTIONS[$section]);
        $removed = array_map($texts, array_diff_key($examples, $starters));
        if ($cards === null || ($ofcourse && empty($saved['starters']))) {
            // Never saved, or before there were cards for each course.
            $cards = array_merge($cards ?? [], $starters);
        }
        return array_values(array_filter($cards, fn($card) => !empty($card['course']) || !in_array($texts($card), $removed)));
    }

    /**
     * The cards in the code.
     *
     * @param string $section key of SECTIONS
     * @return array as cards()
     */
    protected static function examples(string $section): array {
        $text = landing_texts::model_texts();
        $cards = [];
        for ($i = 1; isset($text["tipps_{$section}_{$i}_heading"]); $i++) {
            $card = ['show' => true];
            if (in_array($section, self::OF_COURSE, true)) {
                $card['course'] = 0;
                // The beginning of the short name of the course it is for, or its name. Not on a site without that course.
                if ($for = $text["tipps_{$section}_{$i}_course"] ?? '') {
                    [$code, $name] = explode('|', $for);
                    foreach (self::courses() as $course) {
                        if (preg_match("/^{$code}\\b/i", $course->shortname) || strcasecmp(trim($course->fullname), $name) === 0) {
                            $card['course'] = (int) $course->id;
                            break;
                        }
                    }
                    if (!$card['course']) {
                        continue;
                    }
                }
            }
            foreach (array_keys(self::SECTIONS[$section]) as $key) {
                $card[$key] = $text["tipps_{$section}_{$i}_{$key}"] ?? '';
            }
            if ($option = self::OPTIONS[$section] ?? '') {
                $card[$option] = !empty($text["tipps_{$section}_{$i}_{$option}"]);
            }
            $cards[] = $card;
        }
        return $cards;
    }

    /**
     * How a video is played on the page. Only public ones: VdoCipher videos are for course activities (filter_vdocipher).
     *
     * @param string $link address of a YouTube or Vimeo video, of a video file, or of any other page
     * @return array|null url; embed, the address of a player, or file, true for a video file; null when it is not an address
     */
    public static function video(string $link): ?array {
        $url = landing_sections::url($link);
        if ($url === null || $url[0] === '#') {
            return null;
        }
        $embed = '';
        if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})(?![\w-])~i',
                $url, $match)) {
            $embed = "https://www.youtube-nocookie.com/embed/{$match[1]}?autoplay=1&rel=0";
        } else if (preg_match('~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)(?:/(\w+)|\?(?:.*&)?h=(\w+))?~i', $url, $match)) {
            $hash = ($match[2] ?? '') ?: ($match[3] ?? '');
            $embed = "https://player.vimeo.com/video/{$match[1]}?autoplay=1" . ($hash !== '' ? "&h={$hash}" : '');
        }
        return ['url' => $url, 'embed' => $embed, 'file' => (bool) preg_match('~\.(?:mp4|m4v|webm|ogv)(?:[?#]|$)~i', $url)];
    }

    /**
     * The courses of the site.
     *
     * @return \stdClass[] id => [id, shortname, fullname]
     */
    protected static function courses(): array {
        global $DB;
        static $courses = null;
        return $courses ??= $DB->get_records_select('course', 'id <> ?', [SITEID], 'sortorder', 'id, shortname, fullname');
    }

    /**
     * The cards of a section by course: those of the given courses, then those for all courses.
     *
     * @param array $context export()
     * @param array $courses course_card::export() of each course
     * @return array the context, with groups (list of [name, url, cards]) and hasgroups
     */
    public static function by_course(array $context, array $courses): array {
        $cards = [];
        foreach ($context['cards'] as $card) {
            $cards[$card['course'] ?? 0][] = $card;
        }
        $groups = [];
        foreach ($courses as $course) {
            if (isset($cards[$course['id']])) {
                $groups[] = ['name' => $course['fullname'], 'url' => $course['viewurl'], 'cards' => $cards[$course['id']]];
            }
        }
        if (isset($cards[0])) {
            // Without a course above it, it needs no heading.
            $groups[] = ['name' => $groups ? s($context['general']) : '', 'url' => '', 'cards' => $cards[0]];
        }
        return ['groups' => $groups, 'hasgroups' => (bool) $groups] + $context;
    }

    /**
     * Saves the cards of one section: what is not posted is removed. A card needs a heading to be shown. A button without a
     * link is kept but not shown.
     *
     * @param string $section
     * @param array $posted list of [show, order, the texts of SECTIONS, the option of OPTIONS]
     * @param bool $separate whether the section is a page of its own
     * @param int|null $level the level whose courses it lists, 0 for none; null to leave it as it is
     * @return int how many cards have no heading or a link that is not valid
     */
    public static function save(string $section, array $posted, bool $separate, ?int $level = null): int {
        if (!isset(self::SECTIONS[$section])) {
            return 0;
        }
        $cards = [];
        $incomplete = 0;
        foreach ($posted as $row) {
            $card = is_array($row) ? landing_sections::clean_texts($row, self::SECTIONS[$section]) : [];
            if (implode('', $card) === '') {
                continue;
            }
            $badlinks = array_filter(array_intersect_key($card, ['link' => 1, 'link2' => 1]),
                fn($link) => $link !== '' && landing_sections::url($link) === null);
            $incomplete += (int) ($card['heading'] === '' || $badlinks || ($section === 'videos' && !self::video($card['link'])));
            $card['show'] = $card['heading'] !== '' && !empty($row['show']);
            if ($option = self::OPTIONS[$section] ?? '') {
                $card[$option] = !empty($row[$option]);
            }
            if (in_array($section, self::OF_COURSE, true)) {
                $course = clean_param($row['course'] ?? 0, PARAM_INT);
                $card['course'] = isset(self::courses()[$course]) ? $course : 0;
            }
            $cards[] = $card + ['order' => clean_param($row['order'] ?? 0, PARAM_INT)];
        }
        usort($cards, fn($a, $b) => $a['order'] <=> $b['order']);
        $saved = self::saved();
        $saved['separate'] = array_merge(array_diff($saved['separate'], [$section]), $separate ? [$section] : []);
        if ($level !== null && isset(self::LEVELS[$section])) {
            $saved['levels'][$section] = in_array($level, array_column(course_levels::levels(), 'id')) ? $level : 0;
        }
        if (in_array($section, self::OF_COURSE, true)) {
            $saved['starters'] = true;
        }
        $saved[$section] = array_map(fn($card) => array_diff_key($card, ['order' => 0]), $cards);
        set_config(self::SETTING, json_encode($saved, JSON_UNESCAPED_UNICODE), 'theme_eadtraining');
        return $incomplete;
    }

    /**
     * Context of theme_eadtraining/landing_<section>; null when no card is shown and it lists no courses.
     *
     * @param string $section
     * @param array $text strings of the section models, with the admin's changes
     * @return array|null cards, and the texts of the section without their tipps_<section>_
     */
    public static function export(string $section, array $text): ?array {
        $cards = [];
        foreach (self::cards($section) as $card) {
            if (!$card['show']) {
                continue;
            }
            $card += ['button' => ''];
            $video = $section === 'videos' ? self::video($card['link']) : [];
            if ($video === null) {
                continue;
            }
            $points = array_map('trim', explode("\n", $card['points'] ?? ''));
            $cards[] = [
                'text' => nl2br(s($card['text'])),
                'pearl' => nl2br(s($card['pearl'] ?? '')),
                'points' => array_values(array_filter($points, fn($point) => $point !== '')),
                // Set on every card: a missing one would show the text of the section with the same name.
                'note' => $card['note'] ?? '',
                'button' => landing_sections::button($card),
                'button2' => landing_sections::button(['button' => $card['button2'] ?? '', 'link' => $card['link2'] ?? '']),
            ] + $video + $card;
        }
        // Without videos the section says so.
        if (!$cards && $section !== 'videos' && !(in_array($section, self::LISTS_COURSES, true) && self::level($section))) {
            return null;
        }
        return self::context($section, $cards, $text);
    }

    /**
     * Context of a section that has nothing to show yet: its page says that it is coming soon.
     *
     * @param string $section
     * @param array $text strings of the section models, with the admin's changes
     * @return array as export()
     */
    public static function coming_soon(string $section, array $text): array {
        return self::context($section, [], $text);
    }

    /**
     * The cards and the texts of a section.
     *
     * @param string $section
     * @param array $cards
     * @param array $text strings of the section models, with the admin's changes
     * @return array as export()
     */
    protected static function context(string $section, array $cards, array $text): array {
        $context = ['cards' => $cards, 'hascards' => (bool) $cards];
        foreach ($text as $key => $value) {
            if (preg_match("/^tipps_{$section}_([a-z_]+)$/", $key, $match)) {
                $context[$match[1]] = $value;
            }
        }
        if (isset($context['print'])) {
            $context['print'] = landing_sections::button(['button' => $context['print'], 'link' => $context['print_link']]);
        }
        return $context;
    }

    /**
     * Context of the admin forms (theme_eadtraining/landingfaculty_cards), one for each section.
     *
     * @return array
     */
    public static function export_form(): array {
        $forms = [];
        foreach (array_keys(self::SECTIONS) as $section) {
            $items = [];
            foreach (self::cards($section) as $i => $card) {
                $items[] = self::row($section, $card, (string) $i, $i + 1);
            }
            $forms[] = [
                'section' => $section,
                'name' => landing_sections::name($section),
                'help' => $section === 'videos' ? get_string('landingcards_help_videos', 'theme_eadtraining') : '',
                'separate' => self::is_separate($section),
                'pageurl' => self::page_url($section),
                'haslevel' => isset(self::LEVELS[$section]),
                'levellabel' => self::level_text('level', $section),
                'levelnone' => self::level_text('level_none', $section),
                'levelhelp' => self::level_text('level_help', $section),
                'levels' => array_map(fn($level) => ['id' => $level['id'], 'level' => $level['name'],
                    'selected' => $level['id'] === self::level($section)], course_levels::levels()),
                'items' => $items,
                // Copied by the Add card button, which fills in the index.
                'blank' => self::row($section, ['show' => true], 'INDEX', 0),
            ];
        }
        return $forms;
    }

    /**
     * A text of the choice of the level.
     *
     * @param string $key
     * @param string $section
     * @return string
     */
    protected static function level_text(string $key, string $section): string {
        return get_string("landingcards_{$key}" . ($section === 'guides' ? '_guides' : ''), 'theme_eadtraining');
    }

    /**
     * One card in the form.
     *
     * @param string $section
     * @param array $card
     * @param string $index
     * @param int $order
     * @return array
     */
    protected static function row(string $section, array $card, string $index, int $order): array {
        $fields = [];
        foreach (self::SECTIONS[$section] as $key => $max) {
            $fields[] = ['key' => $key, 'label' => self::label($section, $key), 'value' => $card[$key] ?? '', 'max' => $max,
                'long' => in_array($key, self::LONG, true)];
        }
        $option = self::OPTIONS[$section] ?? '';
        $courses = [];
        foreach (in_array($section, self::OF_COURSE, true) ? self::courses() : [] as $course) {
            $courses[] = ['id' => $course->id, 'selected' => (int) $course->id === ($card['course'] ?? 0),
                'course' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id), 'escape' => false])];
        }
        return [
            'hascourses' => (bool) $courses,
            'courses' => $courses,
            'section' => $section,
            'index' => $index,
            'order' => $order,
            'show' => $card['show'],
            'fields' => $fields,
            'option' => $option === '' ? null
                : ['key' => $option, 'label' => self::label($section, $option), 'ticked' => !empty($card[$option])],
        ];
    }

    /**
     * Name of a field in the form.
     *
     * @param string $section
     * @param string $key
     * @return string
     */
    protected static function label(string $section, string $key): string {
        $labels = [
            'heading' => 'landingtexts_kind_heading',
            'text' => $section === 'guides' ? 'landingcards_protocol' : 'landingtexts_kind_text',
            'tag' => "landingcards_tag_{$section}",
            'button' => 'landingsections_button',
            'link' => $section === 'videos' ? 'landingcards_video' : 'landingsections_link',
        ];
        return get_string($labels[$key] ?? "landingcards_{$key}", 'theme_eadtraining');
    }
}
