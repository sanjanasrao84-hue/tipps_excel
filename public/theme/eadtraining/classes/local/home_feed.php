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

use moodle_url;
use renderer_base;

// Loaded here: until caches are purged, Moodle's list of classes does not know these yet.
require_once(__DIR__ . '/update_cover.php');
require_once(__DIR__ . '/important.php');

/**
 * Home for a logged-in user (layout/frontpage.php, template theme_eadtraining/home_feed): article cards in three
 * separate parts (SECTIONS), with filters (type, topic, course).
 * - feed: the editorial feed (local_editorial), news of the field, written by administrators and who they allow; for
 *   everybody, or once a subscription plan includes it for that plan's subscribers only (local_editorial\post::can_read());
 * - course: announcements and latest updates of the user's own courses;
 * - system: news about the site (the site announcements). Both for everyone logged in, except people whose
 *   only course is Feeds (local_editorial\system_updates).
 *
 * Read only, from what other plugins already offer, each checking what the user may see: the announcements from
 * block_course_announcements, the updates from block_courseupdates, the courses on sale and their prices from
 * local_lmssub (plan_manager). Nothing is shown of a plugin that is not installed. amd/src/home_feed.js filters the
 * cards and shows more of them while scrolling.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class home_feed {

    /** @var int Cards shown at first; as many more each time the user scrolls to the end. */
    const PAGE = 12;

    /** @var int Items read from each source; Home shows at most twice that. */
    const PER_SOURCE = 40;

    /** @var int Courses under an update opened from Home (related()). */
    const RELATED = 4;

    /** @var string[] Words left out when matching an update's text with courses. */
    const STOPWORDS = ['about', 'after', 'again', 'also', 'been', 'before', 'being', 'between', 'both', 'could', 'does',
        'each', 'every', 'from', 'have', 'here', 'into', 'just', 'like', 'more', 'most', 'much', 'must', 'next', 'only',
        'other', 'over', 'please', 'same', 'should', 'some', 'such', 'than', 'that', 'their', 'them', 'then', 'there',
        'these', 'they', 'this', 'those', 'through', 'today', 'under', 'very', 'week', 'were', 'what', 'when', 'where',
        'which', 'while', 'will', 'with', 'would', 'your', 'course', 'courses', 'added', 'update', 'updated', 'new'];

    /** @var string Where the updates are shown, for block_courseupdates (authors can leave an update out of it). */
    const PLACE = 'dashboard';

    /** @var array Update kind (block_courseupdates) => filter group on Home. */
    const GROUPS = [
        'courseupdate' => 'update',
        'newactivity' => 'content',
        'newresource' => 'content',
        'contentupdated' => 'content',
        'coursechanged' => 'content',
        'deadline' => 'deadline',
        'quizopened' => 'deadline',
        'gradeposted' => 'grade',
        'forumpost' => 'discussion',
        'submission' => 'activity',
        'quizattempt' => 'activity',
    ];

    /** @var string[] The parts of Home, in the order of their tabs. */
    const SECTIONS = ['feed', 'course', 'system'];

    /** @var string[] Filter groups, in the order of their buttons; the first ones are the kinds of the editorial feed. */
    const GROUP_ORDER = ['blog', 'video', 'image', 'link', 'casestudy', 'text', 'news', 'announcement', 'update', 'content', 'deadline',
        'grade', 'discussion', 'activity'];

    /**
     * Whether Home shows this feed: one of its sources is installed, and the user gets something from it.
     *
     * @return bool
     */
    public static function available(): bool {
        return self::reads_feed() || (self::sees_updates() && (self::has_updates() || self::has_announcements()));
    }

    /**
     * Whether local_editorial (the editorial feed and the rules of the system updates) is installed.
     *
     * @return bool
     */
    protected static function has_feed(): bool {
        return class_exists('\local_editorial\post') && \local_editorial\post::available();
    }

    /**
     * Whether the user reads the editorial feed (Home, starred posts): local_editorial decides, by the subscription plans.
     *
     * @return bool
     */
    public static function reads_feed(): bool {
        return self::has_feed() && \local_editorial\post::can_read();
    }

    /**
     * Whether the user gets course updates and system updates anywhere (Home, Dashboard, starred updates): everyone
     * logged in, except people whose only course is Feeds.
     *
     * @return bool
     */
    public static function sees_updates(): bool {
        $system = '\local_editorial\system_updates';
        if (class_exists($system)) {
            return $system::can_see();
        }
        return isloggedin() && !isguestuser();
    }

    /**
     * The parts of Home the user has: the feed as reads_feed() says, the others as sees_updates() says.
     *
     * @return string[]
     */
    protected static function sections(): array {
        return array_values(array_filter(self::SECTIONS,
            fn($section) => $section === 'feed' ? self::reads_feed() : self::sees_updates()));
    }

    /**
     * Whether block_courseupdates (the course updates) is installed.
     *
     * @return bool
     */
    protected static function has_updates(): bool {
        return class_exists('\block_courseupdates\local\feed') && get_config('block_courseupdates', 'version');
    }

    /**
     * Whether block_course_announcements (site and course announcements) is installed.
     *
     * @return bool
     */
    protected static function has_announcements(): bool {
        return class_exists('\block_course_announcements\local\announcements')
            && get_config('block_course_announcements', 'version');
    }

    /**
     * Every update the user sees on Home, the newest first, each with its picture and the address of its page.
     *
     * @param string $sitename
     * @return array
     */
    protected static function items(string $sitename): array {
        $sections = self::sections();
        $items = self::editorial($sitename);
        if (in_array('course', $sections)) {
            $items = array_merge($items, self::announcements($sitename), self::updates());
        }
        usort($items, fn($a, $b) => $b['sorttime'] <=> $a['sorttime']);
        foreach ($items as &$item) {
            // Without a picture of its own: an illustration of its subject, another one for each update (update_cover).
            $item['image'] = $item['image'] ?: update_cover::url($item['key'], $item['title'], $item['group'],
                array_column($item['topics'], 'key'));
            $item['readurl'] = self::read_url($item['url']);
            if (isset($item['social'])) {
                $item['social']['url'] = $item['readurl'];
            }
        }
        return $items;
    }

    /**
     * One update of the user's Home, to keep it (important).
     *
     * @param string $key
     * @return array|null Not on their Home: null.
     */
    public static function item(string $key): ?array {
        foreach (self::items(self::site_name()) as $item) {
            if ($item['key'] === $key) {
                return $item;
            }
        }
        return null;
    }

    /**
     * The site's short name.
     *
     * @return string
     */
    protected static function site_name(): string {
        global $SITE;
        return format_string($SITE->shortname, true, ['context' => \context_system::instance()]);
    }

    /**
     * Template data.
     *
     * @return array
     */
    public static function export(): array {
        $sitename = self::site_name();
        $items = self::items($sitename);
        $canmark = important::available();
        $marked = $canmark ? important::keys() : [];
        $sections = self::sections();
        $current = optional_param('tab', '', PARAM_ALPHA);
        $current = in_array($current, $sections) ? $current : $sections[0];
        $groups = $courses = $topics = $topicsections = [];
        $counts = $unread = array_fill_keys($sections, 0);
        foreach ($items as &$item) {
            $section = $item['section'];
            $unread[$section] += $item['unread'] ? 1 : 0;
            $item['canmark'] = $canmark;
            $item['important'] = isset($marked[$item['key']]);
            $item['hidden'] = $section !== $current || $counts[$section] >= self::PAGE;
            $counts[$section]++;
            $item['topicsattr'] = implode('|', array_map(fn($t) => $t['key'], $item['topics']));
            $groups[$item['group']] = $section;
            if ($item['courseid']) {
                $courses[$item['courseid']] = $item['coursename'];
            }
            foreach ($item['topics'] as $topic) {
                $topics[$topic['key']] = $topic['name'];
                $topicsections[$topic['key']][$section] = true;
            }
        }
        unset($item);
        // The buttons of the other parts wait, hidden (amd/src/home_feed.js).
        $perpart = array_count_values($groups);
        \core_collator::asort($courses);
        \core_collator::asort($topics);

        return [
            'sitename' => $sitename,
            'items' => $items,
            'hasitems' => (bool) $items,
            'hasmore' => $counts[$current] > self::PAGE,
            'nocards' => !$counts[$current],
            'page' => self::PAGE,
            'section' => $current,
            'tabs' => array_map(fn($section) => [
                'key' => $section,
                'label' => get_string('hf_tab_' . $section, 'theme_eadtraining'),
                'url' => (new moodle_url('/', ['redirect' => 0, 'tab' => $section]))->out(false),
                'current' => $section === $current,
                'unread' => $unread[$section],
            ], $sections),
            'hastabs' => count($sections) > 1,
            'heads' => array_map(fn($section) => [
                'key' => $section,
                'label' => get_string('hf_tab_' . $section, 'theme_eadtraining'),
                'intro' => get_string('hf_intro_' . $section, 'theme_eadtraining'),
                'viewallurl' => self::all_url($section),
                'hidden' => $section !== $current,
            ] + self::add_link($section), $sections),
            'types' => array_values(array_map(fn($group) => [
                'key' => $group,
                'label' => $groups[$group] === 'feed' ? get_string('kind_' . $group, 'local_editorial')
                    : get_string('hf_group_' . $group, 'theme_eadtraining'),
                'sections' => $groups[$group],
                'hidden' => $groups[$group] !== $current,
                // One kind only in its part: nothing to choose.
            ], array_filter(self::GROUP_ORDER, fn($group) => isset($groups[$group]) && $perpart[$groups[$group]] > 1))),
            'hastypes' => (bool) array_filter($perpart, fn($count) => $count > 1),
            'topics' => array_map(fn($key, $name) => [
                'key' => $key,
                'name' => $name,
                'sections' => implode(' ', array_keys($topicsections[$key])),
                'hidden' => !isset($topicsections[$key][$current]),
            ], array_keys($topics), $topics),
            'hastopics' => (bool) $topics,
            'courses' => array_map(fn($id, $name) => ['id' => $id, 'name' => $name], array_keys($courses), $courses),
            'hascourses' => count($courses) > 1,
            'coursehidden' => $current !== 'course',
        ];
    }

    /**
     * The posts of the editorial feed.
     *
     * @param string $sitename
     * @return array
     */
    protected static function editorial(string $sitename): array {
        if (!self::has_feed()) {
            return [];
        }
        $items = [];
        foreach (\local_editorial\post::cards(\local_editorial\post::published(self::PER_SOURCE)) as $card) {
            $items[] = [
                'key' => $card['key'],
                'section' => 'feed',
                'group' => $card['kind'],
                'typelabel' => $card['kindlabel'],
                'title' => $card['title'],
                'description' => s($card['summary']),
                'url' => $card['url'],
                'courseid' => 0,
                'coursename' => '',
                'source' => $sitename,
                'author' => '',
                'sorttime' => $card['time'],
                'date' => $card['date'],
                'isodate' => $card['isodate'],
                'relative' => self::relative($card['time']),
                'unread' => false,
                'image' => $card['preview'],
                // Shown as in a social media feed, not as a card (home_post.mustache).
                'social' => ['when' => self::relative($card['time'])] + $card,
                'topics' => $card['topics'],
                'hastopics' => $card['hastopics'],
            ];
        }
        return $items;
    }

    /**
     * Site announcements (the system updates) and the announcements of the user's courses, from
     * block_course_announcements (which checks what the user may read), with their picture and topics (tags).
     *
     * @param string $sitename
     * @return array
     */
    protected static function announcements(string $sitename): array {
        global $DB;

        if (!self::has_announcements()) {
            return [];
        }
        $rows = \block_course_announcements\local\announcements::fetch(self::PER_SOURCE)['items'];
        if (!$rows) {
            return [];
        }
        // Their first posts and forums, for the attachments and the tags.
        [$in, $params] = $DB->get_in_or_equal(array_column($rows, 'id'), SQL_PARAMS_NAMED);
        $params['forum'] = $DB->get_field('modules', 'id', ['name' => 'forum'], MUST_EXIST);
        $posts = $DB->get_records_sql(
            "SELECT d.id, d.firstpost, cm.id AS cmid
               FROM {forum_discussions} d
               JOIN {course_modules} cm ON cm.instance = d.forum AND cm.module = :forum
              WHERE d.id $in", $params);
        $tags = \core_tag_tag::get_items_tags('mod_forum', 'forum_posts', array_column($posts, 'firstpost'));
        $fs = get_file_storage();

        $items = [];
        foreach ($rows as $row) {
            $post = $posts[$row['id']] ?? null;
            $image = self::first_image($row['message']);
            if (!$image && $post) {
                $context = \context_module::instance($post->cmid);
                foreach ($fs->get_area_files($context->id, 'mod_forum', 'attachment', $post->firstpost, 'filename', false)
                        as $file) {
                    // The seed scripts' stock pictures repeat: update_cover draws one instead.
                    if ($file->is_valid_image() && !update_cover::is_stock($file)) {
                        $image = moodle_url::make_pluginfile_url($context->id, 'mod_forum', 'attachment',
                            $post->firstpost, $file->get_filepath(), $file->get_filename())->out(false);
                        break;
                    }
                }
            }
            $topics = [];
            foreach (($post ? $tags[$post->firstpost] ?? [] : []) as $tag) {
                $topics[] = ['key' => $tag->name, 'name' => $tag->get_display_name()];
            }
            $time = (int) $row['timecreated'];
            $items[] = [
                'key' => 'ann' . $row['id'],
                'section' => $row['issite'] ? 'system' : 'course',
                'group' => $row['issite'] ? 'news' : 'announcement',
                'typelabel' => get_string($row['issite'] ? 'hf_kind_news' : 'hf_kind_announcement', 'theme_eadtraining'),
                'title' => $row['title'],
                'description' => s($row['excerpt']),
                'url' => $row['url'],
                'courseid' => $row['issite'] ? 0 : $row['courseid'],
                'coursename' => $row['issite'] ? '' : $row['coursename'],
                'source' => $row['issite'] ? $sitename : $row['coursename'],
                'author' => $row['author'],
                'sorttime' => $time,
                'date' => $row['date'],
                'isodate' => $row['isodate'],
                'relative' => self::relative($time),
                'unread' => $row['unread'],
                'image' => $image,
                'topics' => $topics,
                'hastopics' => (bool) $topics,
            ];
        }
        return $items;
    }

    /**
     * The latest updates of the user's courses, from block_courseupdates (which checks what the user may see), without
     * the announcements (they come from block_course_announcements).
     *
     * @return array
     */
    protected static function updates(): array {
        if (!self::has_updates()) {
            return [];
        }
        $feed = \block_courseupdates\local\feed::fetch(0, self::PER_SOURCE, 0, false, null, self::PLACE);
        $items = [];
        foreach ($feed['items'] as $item) {
            if ($item['type'] === 'announcement') {
                continue;
            }
            $items[] = [
                // The block's keys are unique within a course.
                'key' => $item['key'] . '-' . (int) $item['courseid'],
                'section' => 'course',
                'group' => self::GROUPS[$item['type']] ?? 'content',
                'typelabel' => $item['typelabel'],
                'title' => $item['title'],
                'description' => $item['description'],
                'url' => $item['url'],
                'courseid' => (int) $item['courseid'],
                'coursename' => $item['coursename'],
                'source' => $item['coursename'],
                'author' => $item['actorname'],
                'sorttime' => (int) $item['sorttime'],
                'date' => $item['date'],
                'isodate' => $item['isodate'],
                'relative' => $item['relative'],
                'unread' => $item['unread'],
                'image' => '',
                'topics' => [],
                'hastopics' => false,
            ];
        }
        return $items;
    }

    /**
     * The first picture of a post's text, if any.
     *
     * @param string $html
     * @return string
     */
    protected static function first_image(string $html): string {
        return preg_match('/<img\b[^>]*\bsrc="([^"]+)"/i', $html, $match) ? html_entity_decode($match[1]) : '';
    }

    /**
     * "2 hours ago".
     *
     * @param int $time
     * @return string
     */
    public static function relative(int $time): string {
        if (class_exists('\block_courseupdates\local\feed')) {
            return \block_courseupdates\local\feed::relative($time);
        }
        return userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
    }

    /**
     * Where a part of Home is listed in full.
     *
     * @param string $section
     * @return string
     */
    protected static function all_url(string $section): string {
        if ($section === 'feed') {
            return (new moodle_url('/local/editorial/index.php'))->out(false);
        }
        if ($section === 'course') {
            return self::has_updates() ? (new moodle_url('/blocks/courseupdates/all.php'))->out(false) : '';
        }
        $forum = self::has_feed() ? \local_editorial\system_updates::forum() : null;
        return $forum ? (new moodle_url('/mod/forum/view.php', ['f' => $forum->id]))->out(false) : '';
    }

    /**
     * The button to write in a part of Home: in the feed for administrators and the people they let write, in the system
     * updates for administrators only. Course updates are written on the course page.
     *
     * @param string $section
     * @return array addurl (empty: no button) and addlabel
     */
    protected static function add_link(string $section): array {
        $url = '';
        if (self::has_feed() && $section === 'feed' && \local_editorial\post::can_write()) {
            $url = (new moodle_url('/local/editorial/edit.php'))->out(false);
        } else if (self::has_feed() && $section === 'system') {
            $url = \local_editorial\system_updates::write_url();
        }
        return ['addurl' => $url, 'addlabel' => $url ? get_string('hf_add_' . $section, 'theme_eadtraining') : ''];
    }

    /**
     * The link of an update on Home: its page on its own (layout/drawers.php, hfread), without the course around it.
     *
     * @param string $url
     * @return string
     */
    public static function read_url(string $url): string {
        return (new moodle_url($url, ['hfread' => 1]))->out(false);
    }

    /**
     * Each course's image (its course image, else Moodle's pattern in the course's colour).
     *
     * @param renderer_base $output
     * @param array $courseids
     * @return array courseid => URL
     */
    public static function images(renderer_base $output, array $courseids): array {
        global $DB;

        $images = [];
        if (!$courseids) {
            return $images;
        }
        foreach ($DB->get_records_list('course', 'id', $courseids) as $course) {
            $image = \core_course\external\course_summary_exporter::get_course_image($course);
            $images[$course->id] = $image ?: $output->get_generated_image_for_id($course->id);
        }
        return $images;
    }

    /**
     * PG courses: those of the PG level of Course levels (ROLE_LEVELS: PG Resident / Exam Aspirant) and those a
     * subscription plan sells with the PG role (short name pg), each with the plans that sell it (PG plans first).
     *
     * @return array course id => plans selling it (local_lmssub plan records with ->prices), maybe none.
     */
    public static function pg_courses(): array {
        $courses = [];
        if (class_exists(course_levels::class)) {
            $shown = array_column(array_filter(course_levels::levels(), fn($level) => !empty($level['show'])), 'id');
            if (in_array(self::ROLE_LEVELS['pg'], $shown)) {
                foreach (course_levels::courses() as $courseid => $levelid) {
                    if ((int) $levelid === self::ROLE_LEVELS['pg']) {
                        $courses[(int) $courseid] = [];
                    }
                }
            }
        }
        if (class_exists('\local_lmssub\plan_manager') && get_config('local_lmssub', 'version')) {
            global $DB;
            $pg = (int) $DB->get_field('role', 'id', ['shortname' => 'pg']);
            $others = [];
            foreach (\local_lmssub\plan_manager::get_purchasable_plans() as $plan) {
                $forpg = $pg && in_array($pg, \local_lmssub\access_engine::roles_for_plan($plan));
                foreach ($plan->courseids as $courseid => $unused) {
                    if ($forpg) {
                        $courses[(int) $courseid][] = $plan;
                    } else {
                        $others[(int) $courseid][] = $plan;
                    }
                }
            }
            // A PG level course sold only by other plans: those give its price.
            foreach ($courses as $courseid => $plans) {
                if (!$plans && isset($others[$courseid])) {
                    $courses[$courseid] = $others[$courseid];
                }
            }
        }
        unset($courses[SITEID]);
        return $courses;
    }

    /**
     * The lowest price of some plans, as "From 999 for 3 months".
     *
     * @param array $plans
     * @return string Empty when none has a price.
     */
    protected static function lowest_price(array $plans): string {
        $cheapest = null;
        foreach ($plans as $plan) {
            foreach ($plan->prices as $price) {
                if (!$cheapest || $price->amount < $cheapest->amount) {
                    $cheapest = $price;
                }
            }
        }
        if ($cheapest && \local_lmssub\plan_manager::prices_hidden()) {
            return get_string('pricehidden', 'local_lmssub');
        }
        return $cheapest ? get_string('hf_price', 'theme_eadtraining', (object) [
            'price' => \local_lmssub\plan_manager::format_amount((int) $cheapest->amount, $cheapest->currency),
            'duration' => \local_lmssub\plan_manager::duration_label((int) $cheapest->durationdays),
        ]) : '';
    }

    /**
     * Recommended courses under an update opened from Home (layout/drawers.php, hfread): only those related to the
     * update (shared tags, the same category, words of its title and text in their name and summary) and the PG
     * courses (pg_courses()). The related ones first, those the user is not in before those they are in. Each card has
     * the course's level, its lowest price and Subscribe when it is on sale (local_lmssub), else View course
     * (courseinfo.php).
     *
     * @param \moodle_page $page The update's page.
     * @param renderer_base $output
     * @return string HTML; empty when the site has no other course the user may see.
     */
    public static function related(\moodle_page $page, renderer_base $output): string {
        global $DB, $USER;

        $terms = self::terms($page);
        $courses = $DB->get_records_select('course', 'id <> :site AND id <> :own', ['site' => SITEID, 'own' => $terms['courseid']],
            'sortorder', 'id, category, fullname, shortname, summary, summaryformat, visible, sortorder');
        $courses = array_filter($courses, fn($course) => $course->visible
            || has_capability('moodle/course:viewhiddencourses', \context_course::instance($course->id)));
        if (!$courses) {
            return '';
        }
        $enrolled = enrol_get_all_users_courses($USER->id, false, 'id');
        $onsale = class_exists('\local_lmssub\plan_manager') && get_config('local_lmssub', 'version')
            ? \local_lmssub\plan_manager::get_course_options() : [];

        // Levels: the course's level name on its card.
        $levelnames = [];
        $levelof = [];
        if (class_exists(course_levels::class)) {
            foreach (course_levels::levels() as $level) {
                if (!empty($level['show'])) {
                    $levelnames[$level['id']] = $level['name'];
                }
            }
            $levelof = course_levels::courses();
        }
        $pg = self::pg_courses();

        $coursetags = \core_tag_tag::get_items_tags('core', 'course', array_keys($courses));
        $ranked = [];
        $order = 0;
        foreach ($courses as $course) {
            $score = self::score($course, $coursetags[$course->id] ?? [], $terms);
            if ($score <= 0 && !isset($pg[$course->id])) {
                continue;
            }
            // Related first, then PG courses; not in it yet before in it; the site's course order within each.
            $ranked[$course->id] = [$score > 0 ? 0 : 1, isset($enrolled[$course->id]) ? 1 : 0, -$score, $order++];
            $course->hfscore = $score;
        }
        if (!$ranked) {
            return '';
        }
        uksort($ranked, fn($a, $b) => $ranked[$a] <=> $ranked[$b]);
        $pick = array_slice(array_keys($ranked), 0, self::RELATED);

        $images = self::images($output, $pick);
        $cards = [];
        foreach ($pick as $courseid) {
            $course = $courses[$courseid];
            $context = \context_course::instance($courseid);
            $name = format_string($course->fullname, true, ['context' => $context]);
            $summary = format_text($course->summary, $course->summaryformat, ['context' => $context]);
            $plans = isset($enrolled[$courseid]) ? [] : (($pg[$courseid] ?? []) ?: (isset($onsale[$courseid]) ? [$onsale[$courseid]] : []));
            $plan = (bool) $plans;
            $price = $plans ? self::lowest_price($plans) : '';
            $levelid = (int) ($levelof[$courseid] ?? 0);
            $cards[] = [
                'name' => $name,
                'summary' => shorten_text(trim(html_to_text($summary, 0, false)), 110),
                'image' => $images[$courseid] ?? '',
                'price' => $price,
                'related' => $course->hfscore > 0,
                'level' => $levelnames[$levelid] ?? '',
                'infourl' => (new moodle_url('/theme/eadtraining/courseinfo.php', ['id' => $courseid]))->out(false),
                // View course: the course's details (courseinfo.php: description, plans, roles).
                'url' => $plan ? (new moodle_url('/local/lmssub/index.php', ['courseid' => $courseid]))->out(false)
                    : (new moodle_url('/theme/eadtraining/courseinfo.php', ['id' => $courseid]))->out(false),
                'action' => get_string($plan ? 'hf_subscribe' : 'hf_viewcourse', 'theme_eadtraining'),
                'actionlabel' => get_string($plan ? 'hf_subscribeto' : 'hf_viewcourseof', 'theme_eadtraining', strip_tags($name)),
                'primary' => (bool) $plan,
            ];
        }
        $related = (bool) array_filter(array_column($cards, 'related'));
        return $output->render_from_template('theme_eadtraining/home_related', [
            'title' => get_string($related ? 'hf_related' : 'hf_pgcourses', 'theme_eadtraining'),
            'courses' => $cards,
            'plansurl' => $onsale ? (new moodle_url('/local/lmssub/index.php'))->out(false) : '',
        ]);
    }

    /** @var int Courses recommended on My courses (for_role()). */
    const FOR_ROLE = 8;

    /** @var array Role short name => its Course level (course_levels::STAGES: 1 PG / exam aspirant, 2 practising, 3 psychologist). */
    const ROLE_LEVELS = ['pg' => 1, 'student' => 1, 'practitioner' => 2, 'psychiatrist' => 2, 'psychologist' => 3];

    /**
     * Recommended courses on My courses (layout/drawers.php), for the user's role, among the courses they are not in:
     * first the courses of their role's Course level (ROLE_LEVELS: a Practitioner gets the "Practising" level's
     * courses), then those a subscription plan sells for their role (a plan giving the Practitioner role). Their roles:
     * those they hold in their courses and their "I am signing up as" choice (local_rolerequest). Single course and
     * bundle plans decide; an All access plan only when no other plan sells the course. Users without such a role
     * (admins, managers) get the courses on sale. Subscribe with the lowest price when on sale, else View course.
     *
     * @param renderer_base $output
     * @return string HTML; empty when there is nothing to recommend.
     */
    public static function for_role(renderer_base $output): string {
        global $DB, $USER;

        $userroles = self::user_roles((int) $USER->id);
        $shortnames = $userroles ? $DB->get_records_list('role', 'id', array_keys($userroles), '', 'id, shortname') : [];
        $levels = [];
        foreach ($shortnames as $role) {
            if (isset(self::ROLE_LEVELS[$role->shortname])) {
                $levels[self::ROLE_LEVELS[$role->shortname]] = true;
            }
        }
        $levelnames = [];
        $levelof = [];
        if (class_exists(course_levels::class)) {
            foreach (course_levels::levels() as $level) {
                if (!empty($level['show'])) {
                    $levelnames[$level['id']] = $level['name'];
                }
            }
            $levelof = course_levels::courses();
        }
        $levels = array_intersect_key($levels, $levelnames);

        // Plans: the roles each gives; the courses they sell for the user's roles (all, when no role of theirs is given).
        $plans = class_exists('\\local_lmssub\\plan_manager') && get_config('local_lmssub', 'version')
            ? \local_lmssub\plan_manager::get_purchasable_plans() : [];
        $planroles = [];
        $given = [];
        foreach ($plans as $plan) {
            $planroles[$plan->id] = \local_lmssub\access_engine::roles_for_plan($plan);
            $given += array_fill_keys($planroles[$plan->id], true);
        }
        $sellroles = array_intersect_key($userroles, $given);
        $selling = [];
        $forrole = [];
        foreach ($plans as $plan) {
            $match = !$sellroles || array_intersect($planroles[$plan->id], array_keys($sellroles));
            foreach ($plan->courseids as $courseid => $unused) {
                $selling[$courseid][] = $plan;
                if ($match) {
                    $forrole[$courseid][] = $plan;
                }
            }
        }
        $allaccess = \class_exists('\\local_lmssub\\plan_manager') ? \local_lmssub\plan_manager::TYPE_ALLACCESS : 'allaccess';
        foreach ([&$selling, &$forrole] as &$list) {
            foreach ($list as $courseid => $courseplans) {
                $own = array_filter($courseplans, fn($plan) => $plan->type !== $allaccess);
                $list[$courseid] = $own ?: $courseplans;
            }
        }
        unset($list);

        // Courses of the role's level, and courses sold for the role; not those the user is in.
        $inlevel = array_keys(array_filter($levelof, fn($levelid) => isset($levels[(int) $levelid])));
        $candidates = array_unique(array_merge($inlevel, $levels && !$sellroles ? [] : array_keys($forrole)));
        $enrolled = enrol_get_all_users_courses($USER->id, false, 'id');
        $candidates = array_values(array_diff($candidates, array_keys($enrolled), [SITEID]));
        if (!$candidates) {
            return '';
        }
        $courses = $DB->get_records_list('course', 'id', $candidates, 'sortorder',
            'id, category, fullname, shortname, summary, summaryformat, visible, sortorder');
        $courses = array_filter($courses, fn($course) => $course->visible
            || has_capability('moodle/course:viewhiddencourses', \context_course::instance($course->id)));
        $inlevel = array_flip($inlevel);
        // Their level's courses first, then those sold on their own or in a bundle, then All access only; the site's
        // course order within each.
        $rank = fn($course) => [isset($inlevel[$course->id]) ? 0 : 1,
            isset($forrole[$course->id]) ? (self::only_allaccess($forrole[$course->id]) ? 1 : 0) : 2, $course->sortorder];
        uasort($courses, fn($a, $b) => $rank($a) <=> $rank($b));
        $courses = array_slice($courses, 0, self::FOR_ROLE, true);
        if (!$courses) {
            return '';
        }

        $images = self::images($output, array_keys($courses));
        $cards = [];
        foreach ($courses as $courseid => $course) {
            $context = \context_course::instance($courseid);
            $name = format_string($course->fullname, true, ['context' => $context]);
            $summary = format_text($course->summary, $course->summaryformat, ['context' => $context]);
            $cheapest = null;
            foreach ($forrole[$courseid] ?? $selling[$courseid] ?? [] as $plan) {
                foreach ($plan->prices as $price) {
                    if (!$cheapest || $price->amount < $cheapest->amount) {
                        $cheapest = $price;
                    }
                }
            }
            $infourl = (new moodle_url('/theme/eadtraining/courseinfo.php', ['id' => $courseid]))->out(false);
            $cards[] = [
                'name' => $name,
                'summary' => shorten_text(trim(html_to_text($summary, 0, false)), 110),
                'image' => $images[$courseid] ?? '',
                'price' => self::lowest_price($forrole[$courseid] ?? $selling[$courseid] ?? []),
                'related' => false,
                'level' => $levelnames[(int) ($levelof[$courseid] ?? 0)] ?? '',
                'infourl' => $infourl,
                'url' => $cheapest ? (new moodle_url('/local/lmssub/index.php', ['courseid' => $courseid]))->out(false) : $infourl,
                'action' => get_string($cheapest ? 'hf_subscribe' : 'hf_viewcourse', 'theme_eadtraining'),
                'actionlabel' => get_string($cheapest ? 'hf_subscribeto' : 'hf_viewcourseof', 'theme_eadtraining',
                    strip_tags($name)),
                'primary' => (bool) $cheapest,
            ];
        }
        // "Recommended for Practitioner": the roles that decided (a level, or a plan giving them).
        $deciding = array_filter($shortnames, fn($role) => (isset(self::ROLE_LEVELS[$role->shortname])
            && isset($levels[self::ROLE_LEVELS[$role->shortname]])) || isset($sellroles[$role->id]));
        $names = $deciding ? role_fix_names($DB->get_records_list('role', 'id', array_keys($deciding)),
            \context_system::instance(), ROLENAME_ALIAS, true) : [];
        return $output->render_from_template('theme_eadtraining/home_related', [
            'title' => $names ? get_string('mc_recommendedfor', 'theme_eadtraining', implode(', ', $names))
                : get_string('hf_recommendedcourses', 'theme_eadtraining'),
            'courses' => $cards,
            'plansurl' => $plans ? (new moodle_url('/local/lmssub/index.php'))->out(false) : '',
            'modifier' => 'hf-related--mycourses',
        ]);
    }

    /**
     * Whether a course is sold only by All access plans.
     *
     * @param \stdClass[] $plans
     * @return bool
     */
    protected static function only_allaccess(array $plans): bool {
        foreach ($plans as $plan) {
            if ($plan->type !== \local_lmssub\plan_manager::TYPE_ALLACCESS) {
                return false;
            }
        }
        return true;
    }

    /**
     * A user's roles: those they hold in any course, and the role named by their "I am signing up as" choice
     * (local_rolerequest: Student, Practitioner, Psychologist, Other = Student; matched by role short name).
     *
     * @param int $userid
     * @return array role id => true
     */
    protected static function user_roles(int $userid): array {
        global $DB;

        $roles = array_fill_keys(array_map('intval', $DB->get_fieldset_sql(
            "SELECT DISTINCT ra.roleid
               FROM {role_assignments} ra
               JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
              WHERE ra.userid = :userid", ['level' => CONTEXT_COURSE, 'userid' => $userid])), true);
        $signup = $DB->get_field_sql(
            "SELECT d.data FROM {user_info_data} d JOIN {user_info_field} f ON f.id = d.fieldid
              WHERE f.shortname = :field AND d.userid = :userid", ['field' => 'signupas', 'userid' => $userid]);
        $signup = \core_text::strtolower(trim((string) $signup));
        // Other is a student account (local_rolerequest\manager::STUDENT_CHOICES).
        $signup = $signup === 'other' ? 'student' : $signup;
        if ($signup !== '' && ($roleid = $DB->get_field('role', 'id', ['shortname' => $signup]))) {
            $roles[(int) $roleid] = true;
        }
        return $roles;
    }

    /**
     * What an update is about: its tags (the post's, the activity's, the course's), the words of its title and text,
     * and its course and category.
     *
     * @param \moodle_page $page
     * @return array
     */
    protected static function terms(\moodle_page $page): array {
        global $DB;

        $tags = [];
        $text = [];
        $add = function (array $items) use (&$tags) {
            foreach ($items as $tag) {
                $tags[\core_text::strtolower($tag->name)] = true;
            }
        };
        $course = $page->course;
        if ($course->id != SITEID) {
            $add(\core_tag_tag::get_item_tags('core', 'course', $course->id));
            $text[] = $course->fullname;
        }
        if ($page->cm) {
            $add(\core_tag_tag::get_item_tags('core', 'course_modules', $page->cm->id));
            $text[] = $page->cm->name;
        }
        // A forum discussion (announcements, site news): its title, text and the tags of its first post.
        $discussionid = $page->pagetype === 'mod-forum-discuss' ? optional_param('d', 0, PARAM_INT) : 0;
        if ($discussionid && ($discussion = $DB->get_record('forum_discussions', ['id' => $discussionid], 'id, name, firstpost'))) {
            $post = $DB->get_record('forum_posts', ['id' => $discussion->firstpost], 'id, message');
            $add(\core_tag_tag::get_item_tags('mod_forum', 'forum_posts', $discussion->firstpost));
            $text[] = $discussion->name;
            $text[] = $post ? \core_text::substr(html_to_text($post->message, 0, false), 0, 1500) : '';
        } else if ($page->has_set_url()) {
            $text[] = $page->title;
        }
        return [
            'tags' => array_keys($tags),
            'words' => self::words(implode(' ', $text)),
            'courseid' => (int) $course->id,
            'category' => $course->id != SITEID ? (int) $course->category : 0,
        ];
    }

    /**
     * The words of a text worth matching: four letters or more, not common words.
     *
     * @param string $text
     * @return string[]
     */
    protected static function words(string $text): array {
        preg_match_all('/[\p{L}\p{N}]{4,}/u', \core_text::strtolower(strip_tags($text)), $match);
        return array_values(array_diff(array_unique($match[0]), self::STOPWORDS));
    }

    /**
     * How close a course is to an update: tags in common, the same category, words of the update in the course's
     * name and summary. 0: not related.
     *
     * @param \stdClass $course
     * @param \core_tag_tag[] $tags The course's tags.
     * @param array $terms terms()
     * @return int
     */
    protected static function score(\stdClass $course, array $tags, array $terms): int {
        $words = array_flip($terms['words']);
        $updatetags = array_flip($terms['tags']);
        $score = 0;
        foreach ($tags as $tag) {
            $name = \core_text::strtolower($tag->name);
            $score += isset($updatetags[$name]) ? 5 : 0;
            $score += isset($words[$name]) ? 2 : 0;
        }
        foreach (self::words($course->fullname . ' ' . $course->shortname) as $word) {
            $score += isset($words[$word]) || isset($updatetags[$word]) ? 3 : 0;
        }
        foreach (self::words(\core_text::substr($course->summary, 0, 2000)) as $word) {
            $score += isset($words[$word]) || isset($updatetags[$word]) ? 1 : 0;
        }
        // The same category only counts with something else in common: it is where most courses are.
        if ($score && $terms['category'] && (int) $course->category === $terms['category']) {
            $score += 2;
        }
        return $score;
    }
}
