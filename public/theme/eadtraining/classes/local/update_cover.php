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
 * The picture of an update that has none of its own (Home's news feed, the opened article): an illustration of its
 * subject, drawn as SVG by updatecover.php. The subject comes from the update's title and topics; the colours, background
 * and small details from its key, so each update has its own picture and keeps it. The demo articles of the seed scripts,
 * which share six stock pictures, get one as well.
 *
 * svg() needs no Moodle: updatecover.php loads this file without the database.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_cover {

    /** @var int Goes up when the drawings change, so browsers fetch them again. */
    const VERSION = 1;

    /** @var string Pictures the seed scripts attach to their articles (below the theme's folder). */
    const STOCK = '/_editor/model/psy-featured-courses/img/course-*.webp';

    /** @var array Subject => words of a title or topic (their beginning) that call for it. The first match wins. */
    const WORDS = [
        'moon' => ['sleep', 'insomnia', 'night'],
        'pills' => ['ketamine', 'esketamine', 'medic', 'pharmac', 'psychopharm', 'drug', 'dose', 'lithium', 'antidepress',
            'antipsychotic', 'prescri'],
        'scales' => ['law', 'legal', 'act', 'ethic', 'confidential', 'consent', 'directive', 'rights'],
        'lifebuoy' => ['suicid', 'safety', 'crisis', 'emergency', 'risk'],
        'family' => ['famil', 'child', 'adolesc', 'parent', 'teen', 'school'],
        'lotus' => ['mindful', 'wellbeing', 'burnout', 'stress', 'breath', 'relax', 'yoga', 'meditat'],
        'sun' => ['depress', 'mood', 'hope', 'recover', 'bipolar', 'mania'],
        'play' => ['video', 'record', 'lecture', 'webinar', 'live', 'watch'],
        'check' => ['quiz', 'test', 'exam', 'mcq', 'checklist', 'osce', 'question', 'attempt'],
        'chart' => ['assess', 'report', 'score', 'result', 'grade', 'trial', 'research', 'statistic', 'data', 'study', 'studies'],
        'talk' => ['listen', 'counsel', 'talk', 'interview', 'discuss', 'forum', 'convers', 'communicat', 'group', 'round',
            'therap', 'supervis'],
        'calendar' => ['deadline', 'due', 'schedule', 'date', 'event', 'orientation', 'timetable', 'class', 'session'],
        'pencil' => ['assignment', 'write', 'essay', 'submi', 'outline', 'template', 'worksheet', 'log'],
        'mind' => ['psychosis', 'psychot', 'schizo', 'catatonia', 'cbt', 'cognit', 'thought', 'brain', 'memory', 'neuro',
            'anxiety', 'psych', 'mental', 'mind'],
        'book' => ['read', 'book', 'chapter', 'guide', 'notes', 'module', 'case', 'primer', 'handout'],
    ];

    /** @var array Filter group (home_feed::GROUPS) => subjects for a title without any of those words. */
    const DEFAULTS = [
        'news' => ['mind', 'sun', 'book', 'bulb'],
        'blog' => ['mind', 'sun', 'book', 'bulb'],
        'video' => ['play'],
        'image' => ['bulb', 'mind', 'sun'],
        'link' => ['book', 'bulb', 'mind'],
        'casestudy' => ['talk', 'mind', 'pencil'],
        'text' => ['bulb', 'mind', 'horn'],
        'announcement' => ['horn', 'bulb', 'talk'],
        'update' => ['horn', 'bulb', 'book'],
        'content' => ['book', 'bulb', 'pencil'],
        'deadline' => ['calendar', 'check'],
        'grade' => ['chart', 'check'],
        'discussion' => ['talk'],
        'activity' => ['pencil', 'chart', 'check'],
    ];

    /** @var array Colours: background from / to, main, accent, dark. */
    const PALETTES = [
        ['#d9f3ef', '#a9dcd6', '#1f8a84', '#f6a45c', '#134e52'],
        ['#e4e3ff', '#bdb9f5', '#5b55c9', '#ffb86b', '#2d2a75'],
        ['#ffe6dc', '#ffc2ab', '#e0694a', '#3f8f9b', '#6b2a1d'],
        ['#dcecff', '#aacff7', '#2f73c4', '#ffc857', '#173f73'],
        ['#fde3ee', '#f6b7d0', '#c94b82', '#5aa9a0', '#6a1f42'],
        ['#fff1cf', '#ffd98a', '#d98a14', '#4a7fb5', '#6b4308'],
        ['#e2f4dc', '#b5deaa', '#4b9444', '#f08a5d', '#234f20'],
        ['#f1e1fa', '#d6b3ee', '#8f4bb8', '#f2b134', '#46205e'],
        ['#dff4fa', '#a3dcec', '#1c87a6', '#ef7f8c', '#0f4a5e'],
        ['#ecebe6', '#cdc8bb', '#6d6a5b', '#e08e45', '#35332a'],
        ['#ffe0e0', '#f9b3b5', '#cc4a55', '#4d8fac', '#661c24'],
        ['#dde6f0', '#aebfd4', '#41618a', '#f0a04b', '#1e3148'],
    ];

    /**
     * The address of an update's picture.
     *
     * @param string $key What it is, always the same for one update.
     * @param string $title
     * @param string $group Its filter group on Home.
     * @param string[] $topics
     * @return string
     */
    public static function url(string $key, string $title, string $group, array $topics = []): string {
        $seed = crc32($key . '|' . $title);
        return (new \moodle_url('/theme/eadtraining/updatecover.php', [
            'm' => self::motif($title, $topics, $group, $seed),
            's' => $seed,
            'v' => self::VERSION,
        ]))->out(false);
    }

    /**
     * The picture of a site article or announcement, by its discussion: the same on its card and on its own page.
     *
     * @param int $discussionid
     * @param string $title
     * @param bool $issite
     * @param string[] $topics
     * @return string
     */
    public static function discussion_url(int $discussionid, string $title, bool $issite, array $topics): string {
        return self::url('ann' . $discussionid, $title, $issite ? 'news' : 'announcement', $topics);
    }

    /**
     * Whether an attached picture is one of the stock pictures of the seed scripts.
     *
     * @param \stored_file $file
     * @return bool
     */
    public static function is_stock(\stored_file $file): bool {
        static $hashes = null;
        $hashes ??= array_map('sha1_file', glob(dirname(__DIR__, 2) . self::STOCK) ?: []);
        return in_array($file->get_contenthash(), $hashes, true);
    }

    /**
     * On the page of an article with a stock picture: a style that shows the article's own picture in its place.
     *
     * @param \moodle_page $page
     * @return string HTML for the head, usually empty
     */
    public static function discussion_style(\moodle_page $page): string {
        global $DB;
        if ($page->pagetype !== 'mod-forum-discuss' || !$page->cm) {
            return '';
        }
        $discussion = $DB->get_record('forum_discussions', ['id' => optional_param('d', 0, PARAM_INT),
            'forum' => $page->cm->instance], 'id, name, firstpost, course');
        if (!$discussion) {
            return '';
        }
        $files = get_file_storage()->get_area_files($page->cm->context->id, 'mod_forum', 'attachment',
            $discussion->firstpost, 'filename', false);
        $files = array_filter($files, [self::class, 'is_stock']);
        if (!$files) {
            return '';
        }
        $topics = array_map(fn($tag) => $tag->name,
            \core_tag_tag::get_item_tags('mod_forum', 'forum_posts', $discussion->firstpost));
        $url = self::discussion_url((int) $discussion->id, format_string($discussion->name), $discussion->course == SITEID,
            $topics);
        // The address is ours: a subject, two numbers, nothing to escape.
        return \html_writer::tag('style', '.attachedimages img[src*="/mod_forum/attachment/' . (int) $discussion->firstpost .
            '/"]{content:url("' . $url . '");width:640px;border-radius:12px}');
    }

    /**
     * The subject of an update.
     *
     * @param string $title
     * @param string[] $topics
     * @param string $group
     * @param int $seed
     * @return string
     */
    public static function motif(string $title, array $topics, string $group, int $seed): string {
        // The title says more than the topics, which many updates share.
        foreach ([$title, implode(' ', $topics)] as $text) {
            $words = preg_split('/[^\p{L}]+/u', \core_text::strtolower(strip_tags($text)), -1, PREG_SPLIT_NO_EMPTY);
            foreach (self::WORDS as $motif => $starts) {
                foreach ($words as $word) {
                    foreach ($starts as $start) {
                        // Short ones only as a whole word: "act" is not "activity".
                        if (strlen($start) <= 4 ? in_array($word, [$start, $start . 's'], true) : str_starts_with($word, $start)) {
                            return $motif;
                        }
                    }
                }
            }
        }
        $defaults = self::DEFAULTS[$group] ?? self::DEFAULTS['content'];
        return $defaults[$seed % count($defaults)];
    }

    /**
     * The drawing.
     *
     * @param string $motif
     * @param int $seed
     * @return string SVG
     */
    public static function svg(string $motif, int $seed): string {
        $motifs = self::motifs();
        $motif = isset($motifs[$motif]) ? $motif : 'mind';
        // Own numbers, so the picture is the same on every machine: the n-th value below $max.
        $n = 0;
        $rand = function (int $max) use ($seed, &$n): int {
            return hexdec(substr(md5($seed . ':' . $n++), 0, 7)) % $max;
        };
        [$from, $to, $main, $accent, $dark] = self::PALETTES[$rand(count(self::PALETTES))];
        $background = self::background($rand(6), $rand);

        $x = 230 + $rand(181);
        $scale = 1.15 + $rand(25) / 100;
        $tilt = $rand(9) - 4;
        // Two small companions, on the side with more room and in the opposite corner.
        $others = array_values(array_diff(array_keys($motifs), [$motif]));
        $first = $rand(count($others));
        $second = ($first + 1 + $rand(count($others) - 1)) % count($others);
        $side = $x < 320 ? 1 : -1;
        $small = '';
        foreach ([[$others[$first], $x + $side * (205 + $rand(25)), 95 + $rand(35)],
                [$others[$second], $x + $side * (190 + $rand(35)), 245 + $rand(30)]] as [$other, $sx, $sy]) {
            $small .= "<g transform=\"translate($sx $sy)\"><circle r=\"44\" class=\"w\" opacity=\".75\"/>" .
                "<g transform=\"scale(.3)\">$motifs[$other]</g></g>";
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 360" width="640" height="360">' .
            "<defs><linearGradient id=\"g\" x1=\"0\" y1=\"0\" x2=\"1\" y2=\"1\"><stop stop-color=\"$from\"/>" .
            "<stop offset=\"1\" stop-color=\"$to\"/></linearGradient></defs>" .
            "<style>.a{fill:$main}.b{fill:$accent}.c{fill:$from}.k{fill:$dark}.w{fill:#fff}" .
            '.l{fill:none;stroke-width:8;stroke-linecap:round;stroke-linejoin:round}' .
            ".sa{stroke:$main}.sb{stroke:$accent}.sk{stroke:$dark}.sw{stroke:#fff}</style>" .
            '<rect width="640" height="360" fill="url(#g)"/>' . $background . $small .
            "<ellipse cx=\"$x\" cy=\"318\" rx=\"120\" ry=\"10\" class=\"k\" opacity=\".12\"/>" .
            "<g transform=\"translate($x 178) rotate($tilt) scale($scale)\">$motifs[$motif]</g></svg>";
    }

    /**
     * The shapes behind the subject.
     *
     * @param int $kind
     * @param callable $rand
     * @return string
     */
    protected static function background(int $kind, callable $rand): string {
        $out = '';
        switch ($kind) {
            case 0: // Soft bubbles.
                for ($i = 0; $i < 7; $i++) {
                    $out .= '<circle cx="' . $rand(640) . '" cy="' . $rand(360) . '" r="' . (25 + $rand(70)) .
                        '" class="' . ['w', 'a', 'b'][$i % 3] . '" opacity="' . ['.35', '.12', '.18'][$i % 3] . '"/>';
                }
                return $out;
            case 1: // Hills.
                $a = 180 + $rand(70);
                $b = 230 + $rand(60);
                return '<circle cx="' . (60 + $rand(520)) . '" cy="' . (60 + $rand(50)) . '" r="42" class="b" opacity=".45"/>' .
                    "<path d=\"M0 $a Q160 " . ($a - 90) . " 330 $a T640 " . ($a - 30) . 'V360H0Z" class="a" opacity=".18"/>' .
                    "<path d=\"M0 $b Q200 " . ($b + 70) . " 380 $b T640 $b" . 'V360H0Z" class="a" opacity=".25"/>';
            case 2: // Rings.
                $cx = $rand(640);
                $cy = $rand(2) * 360;
                foreach ([90, 160, 230, 300, 370] as $r) {
                    $out .= "<circle cx=\"$cx\" cy=\"$cy\" r=\"$r\" class=\"l sw\" style=\"stroke-width:22\" opacity=\".3\"/>";
                }
                return $out;
            case 3: // Dots.
                $step = 34 + $rand(14);
                for ($y = 20; $y < 360; $y += $step) {
                    for ($x = 20; $x < 640; $x += $step) {
                        $out .= "<circle cx=\"$x\" cy=\"$y\" r=\"3\"/>";
                    }
                }
                return "<g class=\"a\" opacity=\".22\">$out</g>";
            case 4: // Slanted bands.
                $x = $rand(300) - 60;
                return "<path d=\"M$x 360L" . ($x + 200) . ' 0h120L' . ($x + 120) . ' 360Z" class="w" opacity=".4"/>' .
                    '<path d="M' . ($x + 230) . ' 360L' . ($x + 430) . ' 0h60L' . ($x + 290) . ' 360Z" class="b" opacity=".22"/>';
            default: // Leaves in the corners.
                $leaf = '<path d="M0 0C50 -30 60 -110 0 -170C-60 -110 -50 -30 0 0Z"/>';
                foreach ([[40, 380, $rand(30)], [110, 390, 25 + $rand(25)], [600, 380, -$rand(30)], [530, 395, -25 - $rand(25)],
                        [620, -20, 200 + $rand(40)]] as $i => [$x, $y, $angle]) {
                    $out .= "<g transform=\"translate($x $y) rotate($angle)\" class=\"" . ($i % 2 ? 'b' : 'a') .
                        "\" opacity=\".28\">$leaf</g>";
                }
                return $out;
        }
    }

    /**
     * The subjects, each drawn around 0,0 within 200 x 200. Classes: fills a main, b accent, c light, k dark, w white;
     * l a line, with its colour sa, sb, sk, sw.
     *
     * @return string[]
     */
    protected static function motifs(): array {
        $person = fn($x, $y, $s, $class) => "<g transform=\"translate($x $y) scale($s)\" class=\"$class\">" .
            '<circle cy="-52" r="26"/><path d="M-42 50V20Q-42 -18 0 -18T42 20V50Z"/></g>';
        $rays = '';
        for ($i = 0; $i < 12; $i++) {
            // The lowest one would show under the cloud.
            $rays .= $i === 6 ? '' : '<path d="M0 -70V-92" transform="rotate(' . $i * 30 . ')" class="l sb"/>';
        }
        $petals = '';
        foreach ([[-68, 'b'], [68, 'b'], [-36, 'a'], [36, 'a'], [0, 'w']] as [$angle, $class]) {
            $petals .= "<path d=\"M0 60C44 24 38 -36 0 -76C-38 -36 -44 24 0 60Z\" transform=\"rotate($angle 0 60)\" class=\"$class\"/>";
        }
        $star = '<path d="M0 -16L4 -4L16 0L4 4L0 16L-4 4L-16 0L-4 -4Z" class="b"/>';
        return [
            'mind' => '<path d="M-58 92V52Q-88 24 -84 -16Q-76 -90 0 -92Q74 -90 78 -20L94 14Q96 24 78 26V50Q78 66 58 66H36V92Z" class="a"/>' .
                '<g class="w"><circle cx="-34" cy="-30" r="24"/><circle cx="-4" cy="-50" r="26"/><circle cx="30" cy="-34" r="24"/>' .
                '<circle cx="-22" cy="-4" r="22"/><circle cx="18" cy="-6" r="24"/></g>' .
                '<path d="M-36 -30Q-18 -42 -14 -20T10 -24T32 -34M-2 -66V-46M-22 0Q-6 -10 2 4T26 -2" class="l sb" style="stroke-width:6"/>',
            'moon' => '<path d="M28 -88A90 90 0 1 0 84 48A74 74 0 0 1 28 -88Z" class="a"/><circle cx="-34" cy="4" r="9" class="w" opacity=".5"/>' .
                '<circle cx="-8" cy="48" r="13" class="w" opacity=".4"/><g transform="translate(56 -44) scale(1.5)">' . $star .
                '</g><g transform="translate(88 -4)">' . $star . '</g><g transform="translate(34 4)">' . $star . '</g>',
            'pills' => '<g transform="rotate(-35)"><rect x="-88" y="-32" width="176" height="64" rx="32" class="w"/>' .
                '<path d="M0 -32H-56A32 32 0 0 0 -56 32H0Z" class="a"/><path d="M18 -16H54" class="l sb" opacity=".6"/></g>' .
                '<circle cx="54" cy="58" r="30" class="b"/><path d="M36 58H72" class="l sw"/>' .
                '<circle cx="-58" cy="-60" r="22" class="k"/><path d="M-70 -60H-46" class="l sw" style="stroke-width:6"/>',
            'scales' => '<path d="M0 -70V78M-72 -52H72" class="l sk"/><circle cy="-76" r="14" class="b"/><rect x="-46" y="74" width="92" height="16" rx="8" class="k"/>' .
                '<path d="M-72 -52L-100 20M-72 -52L-44 20M72 -52L44 20M72 -52L100 20" class="l sk" style="stroke-width:4"/>' .
                '<path d="M-106 20H-38Q-42 54 -72 54T-106 20ZM38 20H106Q102 54 72 54T38 20Z" class="a"/>',
            'lifebuoy' => '<circle r="66" class="l sw" style="stroke-width:46"/><g class="l sa" style="stroke-width:46;stroke-linecap:butt">' .
                '<path d="M-25 -61A66 66 0 0 1 25 -61M61 -25A66 66 0 0 1 61 25M25 61A66 66 0 0 1 -25 61M-61 25A66 66 0 0 1 -61 -25"/></g>' .
                '<path d="M0 26C-44 -4 -22 -36 0 -14C22 -36 44 -4 0 26Z" class="b"/>',
            'family' => $person(-54, 34, 1.05, 'a') . $person(54, 34, 1.05, 'k') . $person(0, 56, .72, 'b') .
                '<path d="M0 -46C-34 -70 -16 -94 0 -78C16 -94 34 -70 0 -46Z" class="b"/>',
            'lotus' => '<ellipse cy="74" rx="96" ry="14" class="k" opacity=".25"/>' . $petals . '<circle cy="-88" r="9" class="b"/>',
            'sun' => $rays . '<circle r="54" class="b"/><path d="M-92 84Q-92 46 -56 48Q-44 16 -8 28Q26 10 40 44Q82 40 84 84Z" class="w"/>' .
                '<path d="M-18 -16Q0 2 18 -16" class="l sk" style="stroke-width:5"/>',
            'play' => '<rect x="-98" y="-70" width="196" height="124" rx="14" class="k"/><rect x="-86" y="-58" width="172" height="100" rx="6" class="w"/>' .
                '<circle cy="-8" r="34" class="a"/><path d="M-11 -26L21 -8L-11 10Z" class="w"/><path d="M-40 82H40M0 54V80" class="l sk"/>' .
                '<path d="M-72 32H-10" class="l sb" style="stroke-width:6"/>',
            'check' => '<rect x="-66" y="-84" width="132" height="172" rx="14" class="a"/><rect x="-52" y="-66" width="104" height="140" rx="6" class="w"/>' .
                '<rect x="-28" y="-96" width="56" height="26" rx="10" class="k"/><path d="M-38 -32L-28 -22L-12 -42M-38 10L-28 20L-12 0" class="l sb"/>' .
                '<path d="M6 -30H36M6 12H36M-36 50H36" class="l sa" style="stroke-width:6" opacity=".5"/>',
            'chart' => '<rect x="-92" y="-80" width="184" height="160" rx="16" class="w"/><rect x="-66" y="10" width="26" height="46" rx="5" class="a" opacity=".55"/>' .
                '<rect x="-28" y="-14" width="26" height="70" rx="5" class="b"/><rect x="10" y="-2" width="26" height="58" rx="5" class="a" opacity=".55"/>' .
                '<rect x="48" y="-36" width="26" height="92" rx="5" class="a"/><path d="M-60 -20L-16 -46L22 -34L64 -62" class="l sk" style="stroke-width:6"/>',
            'talk' => '<path d="M-6 -20H74Q98 -20 98 4V44Q98 68 74 68H70V98L38 68H-6Q-30 68 -30 44V4Q-30 -20 -6 -20Z" class="b"/>' .
                '<path d="M4 44H66" class="l sw"/>' .
                '<path d="M-76 -84H34Q58 -84 58 -60V-12Q58 12 34 12H-34L-66 42V12H-76Q-100 12 -100 -12V-60Q-100 -84 -76 -84Z" class="a"/>' .
                '<path d="M-70 -50H26M-70 -22H-4" class="l sw"/>',
            'calendar' => '<rect x="-84" y="-70" width="168" height="154" rx="16" class="w"/><path d="M-84 -28V-54Q-84 -70 -68 -70H68Q84 -70 84 -54V-28Z" class="a"/>' .
                '<path d="M-44 -86V-58M44 -86V-58" class="l sk"/><g class="a" opacity=".3"><rect x="-62" y="-10" width="26" height="22" rx="5"/>' .
                '<rect x="-24" y="-10" width="26" height="22" rx="5"/><rect x="-62" y="30" width="26" height="22" rx="5"/></g>' .
                '<circle cx="42" cy="40" r="32" class="b"/><path d="M42 22V42L54 50" class="l sw" style="stroke-width:6"/>',
            'pencil' => '<rect x="-80" y="-84" width="128" height="168" rx="12" class="w"/><path d="M-56 -52H22M-56 -22H22M-56 8H-10" class="l sa" style="stroke-width:6" opacity=".45"/>' .
                '<g transform="translate(34 26) rotate(40)"><rect x="-14" y="-88" width="28" height="112" class="b"/><path d="M-14 24H14L0 54Z" class="c"/><path d="M-6 42H6L0 54Z" class="k"/>' .
                '<path d="M-14 -88V-98Q-14 -108 0 -108T14 -98V-88Z" class="a"/></g>',
            'book' => '<path d="M0 -44Q-46 -74 -98 -58V56Q-46 42 0 72Q46 42 98 56V-58Q46 -74 0 -44Z" class="k"/>' .
                '<path d="M0 -50Q-42 -78 -88 -66V44Q-42 32 0 58Z" class="w"/><path d="M0 -50Q42 -78 88 -66V44Q42 32 0 58Z" class="c"/>' .
                '<path d="M-70 -38Q-42 -44 -18 -28M-70 -12Q-42 -18 -18 -2M18 -28Q42 -44 70 -38" class="l sa" style="stroke-width:5"/>' .
                '<path d="M36 -68V8L50 -4L64 8V-68Z" class="b"/>',
            'bulb' => '<path d="M-26 44Q-28 24 -46 8Q-66 -12 -62 -40Q-54 -90 0 -92Q54 -90 62 -40Q66 -12 46 8Q28 24 26 44Z" class="b"/>' .
                '<path d="M-14 40V-6L-28 -24M14 40V-6L28 -24M-14 -6H14" class="l sw" style="stroke-width:6"/><rect x="-26" y="50" width="52" height="14" rx="7" class="k"/>' .
                '<rect x="-20" y="70" width="40" height="14" rx="7" class="k"/><path d="M-84 -60L-98 -68M84 -60L98 -68M-86 -10L-100 -6M86 -10L100 -6" class="l sa"/>',
            'horn' => '<path d="M-50 -34L56 -80V64L-50 22Z" class="a"/><rect x="-84" y="-34" width="46" height="56" rx="14" class="k"/>' .
                '<path d="M-60 22H-28L-16 78H-46Z" class="b"/><ellipse cx="56" cy="-8" rx="16" ry="72" class="w"/>' .
                '<path d="M84 -34Q98 -8 84 18" class="l sb"/>',
        ];
    }
}
