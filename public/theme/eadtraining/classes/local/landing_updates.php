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

use cm_info;
use context_module;
use moodle_url;
use section_info;

/**
 * Announcements and latest updates of the site's courses for the landing page (template
 * theme_eadtraining/landing_updates).
 *
 * The page is public, so this lists only what may be known to anyone: titles, never the text of an announcement, from
 * activities that are visible to everybody in the course (not hidden, no access restrictions) and, for announcements,
 * meant for all participants. What block_courseupdates also shows its users (grades, submissions, quiz attempts,
 * enrolments) is personal and left out on purpose. Opening an item asks for a login.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_updates {

    /** @var int Items per list. */
    const LIMIT = 4;

    /** @var int Items of the same course per list, as long as other courses can fill it. */
    const PER_COURSE = 2;

    /** @var int Items per list on the page of the updates (layout/login.php, ?tlpage=updates), whatever their course. */
    const PAGE_LIMIT = 30;

    /** @var int Candidates read per list, before the visibility checks. */
    const CANDIDATES = 200;

    /** @var int How far back changes to existing activities are looked up in the log. */
    const CHANGED_PERIOD = 30 * DAYSECS;

    /** @var int A change this soon after adding an activity is still part of adding it. */
    const SETUP_PERIOD = HOURSECS;

    /** @var int Seconds the lists are kept in the cache. */
    const CACHE_TTL = 5 * MINSECS;

    /**
     * Template context.
     *
     * @param int[] $courseids the courses the landing page lists (visible to visitors)
     * @param array $text strings of the section models (_editor/model/_assets/lang)
     * @param bool $page for the page of the updates, with more of them than the tab
     * @return array
     */
    public static function export(array $courseids, array $text, bool $page = false): array {
        $courseids = array_values(array_diff(array_map('intval', $courseids), [SITEID]));
        sort($courseids);

        $cache = \cache::make_from_params(\cache_store::MODE_APPLICATION, 'theme_eadtraining', 'landingupdates');
        $key = sha1(implode(',', $courseids) . current_language() . ($page ? 'page' : ''));
        $lists = $cache->get($key);
        if (!is_array($lists) || $lists['time'] < time() - self::CACHE_TTL) {
            $lists = [
                'time' => time(),
                'announcements' => $courseids ? self::announcements($courseids, $page) : [],
                'updates' => $courseids ? self::updates($courseids, $page) : [],
            ];
            $cache->set($key, $lists);
        }

        foreach ($lists['updates'] as &$item) {
            $item['tag'] ??= $text[$item['changed'] ? 'tipps_updates_changed' : 'tipps_updates_added'];
        }
        unset($item);
        return [
            'kicker' => $text['tipps_updates_kicker'],
            'title' => $text['tipps_updates_title'],
            'text' => $text['tipps_updates_text'],
            'lists' => [
                [
                    'heading' => $text['tipps_updates_announcements'],
                    'items' => $lists['announcements'],
                    'empty' => $lists['announcements'] ? '' : $text['tipps_updates_noannouncements'],
                    'allurl' => self::page('/blocks/course_announcements/all.php'),
                    'all' => $text['tipps_updates_allannouncements'],
                ],
                [
                    'heading' => $text['tipps_updates_latest'],
                    'items' => $lists['updates'],
                    'empty' => $lists['updates'] ? '' : $text['tipps_updates_noupdates'],
                    'allurl' => self::page('/blocks/courseupdates/all.php'),
                    'all' => $text['tipps_updates_allupdates'],
                ],
            ],
        ];
    }

    /**
     * The same public items, titles only, for Home of a logged-in user: from courses they are not in (home_feed).
     *
     * @param int[] $courseids
     * @return array ['announcements' => items, 'updates' => items], each item with courseid and time
     */
    public static function for_home(array $courseids): array {
        $courseids = array_values(array_diff(array_map('intval', $courseids), [SITEID]));
        if (!$courseids) {
            return ['announcements' => [], 'updates' => []];
        }
        sort($courseids);
        $cache = \cache::make_from_params(\cache_store::MODE_APPLICATION, 'theme_eadtraining', 'landingupdates');
        $key = sha1('home' . implode(',', $courseids) . current_language());
        $lists = $cache->get($key);
        if (!is_array($lists) || $lists['time'] < time() - self::CACHE_TTL) {
            $lists = ['time' => time(), 'announcements' => self::announcements($courseids, true),
                'updates' => self::updates($courseids, true)];
            $cache->set($key, $lists);
        }
        return $lists;
    }

    /**
     * The newest course announcements for all participants.
     *
     * @param int[] $courseids
     * @param bool $page
     * @return array
     */
    protected static function announcements(array $courseids, bool $page): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'course');
        $now = time();
        // Not the ones whose author unticked Landing page (block_courseupdates, "Where should this show?").
        $display = '\block_courseupdates\local\display';
        $shown = class_exists($display) ? $display::sql_not_hidden('d.id', 'landing') : '1 = 1';
        $params += ['news' => 'news', 'forum' => 'forum', 'now1' => $now, 'now2' => $now];
        $rows = $DB->get_records_sql(
            "SELECT d.id, d.name, f.course AS courseid, cm.id AS cmid,
                    CASE WHEN d.timestart > p.created THEN d.timestart ELSE p.created END AS sorttime
               FROM {forum_discussions} d
               JOIN {forum} f ON f.id = d.forum
               JOIN {forum_posts} p ON p.id = d.firstpost
               JOIN {course_modules} cm ON cm.instance = f.id
               JOIN {modules} m ON m.id = cm.module AND m.name = :forum
              WHERE f.type = :news AND f.course $insql AND cm.visible = 1 AND d.groupid = -1 AND p.deleted = 0
                    AND d.timestart <= :now1 AND (d.timeend = 0 OR d.timeend > :now2) AND $shown
           ORDER BY sorttime DESC, d.id DESC", $params, 0, self::CANDIDATES);

        $items = [];
        foreach (self::pick($rows, $page) as [$row, $cm]) {
            $items[] = self::item($cm, (int) $row->sorttime) + [
                'title' => format_string($row->name, true, ['context' => context_module::instance($cm->id)]),
                'url' => self::page('/mod/forum/discuss.php', ['d' => $row->id]),
            ];
        }
        return $items;
    }

    /**
     * The activities and resources added or changed last, and the written updates with Landing page ticked.
     *
     * @param int[] $courseids
     * @param bool $page
     * @return array
     */
    protected static function updates(array $courseids, bool $page): array {
        global $DB;

        // Announcement forums are in the other list, and every course gets one by itself. Nor the Updates forum, which
        // "Add update" creates (block_courseupdates\local\poster::IDNUMBER).
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'course');
        $notnews = "NOT EXISTS (SELECT 1
                                  FROM {forum} f
                                  JOIN {modules} m ON m.name = :forum
                                 WHERE m.id = cm.module AND f.id = cm.instance AND f.type = :news)
                    AND (cm.idnumber IS NULL OR cm.idnumber <> :updatesforum)";
        $params += ['forum' => 'forum', 'news' => 'news', 'updatesforum' => 'courseupdates'];
        $rows = $DB->get_records_sql(
            "SELECT cm.id AS cmid, cm.course AS courseid, cm.added, cm.added AS sorttime
               FROM {course_modules} cm
              WHERE cm.course $insql AND cm.visible = 1 AND $notnews
           ORDER BY cm.added DESC, cm.id DESC", $params, 0, self::CANDIDATES);

        $changed = $DB->get_records_sql(
            "SELECT cm.id AS cmid, cm.course AS courseid, cm.added, MAX(l.timecreated) AS sorttime
               FROM {logstore_standard_log} l
               JOIN {course_modules} cm ON cm.id = l.contextinstanceid
              WHERE l.courseid $insql AND l.timecreated > :since AND l.eventname = :event AND cm.visible = 1 AND $notnews
           GROUP BY cm.id, cm.course, cm.added
           ORDER BY sorttime DESC, cm.id DESC",
            $params + ['since' => time() - self::CHANGED_PERIOD, 'event' => '\core\event\course_module_updated'],
            0, self::CANDIDATES);
        foreach ($changed as $cmid => $row) {
            if ($row->sorttime > $row->added + self::SETUP_PERIOD) {
                $row->changed = true;
                $rows[$cmid] = $row;
            }
        }
        foreach (self::written($courseids) as $row) {
            $rows['d' . $row->discussionid] = $row;
        }
        uasort($rows, fn($a, $b) => [(int) $b->sorttime, (int) $b->cmid] <=> [(int) $a->sorttime, (int) $a->cmid]);

        $items = [];
        foreach (self::pick($rows, $page) as [$row, $cm]) {
            if (isset($row->discussionid)) {
                $items[] = self::item($cm, (int) $row->sorttime) + [
                    'title' => format_string($row->name, true, ['context' => context_module::instance($cm->id)]),
                    'url' => self::page('/mod/forum/discuss.php', ['d' => $row->discussionid]),
                    'tag' => get_string('type_courseupdate', 'block_courseupdates'),
                    'kind' => '',
                    'changed' => false,
                ];
                continue;
            }
            $items[] = self::item($cm, (int) $row->sorttime) + [
                'title' => $cm->get_formatted_name(),
                'url' => $cm->url->out(false),
                'kind' => $cm->modfullname,
                'changed' => !empty($row->changed),
            ];
        }
        return $items;
    }

    /**
     * Updates written with "Add update" whose author ticked Landing page (block_courseupdates), for all participants.
     *
     * @param int[] $courseids
     * @return \stdClass[]
     */
    protected static function written(array $courseids): array {
        global $DB;

        $display = '\block_courseupdates\local\display';
        if (!class_exists($display) || !$display::is_ready()) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'course');
        $now = time();
        return $DB->get_records_sql(
            "SELECT d.id AS discussionid, d.name, f.course AS courseid, cm.id AS cmid,
                    CASE WHEN d.timestart > p.created THEN d.timestart ELSE p.created END AS sorttime
               FROM {block_courseupdates_display} bcud
               JOIN {forum_discussions} d ON d.id = bcud.discussionid
               JOIN {forum} f ON f.id = d.forum
               JOIN {forum_posts} p ON p.id = d.firstpost
               JOIN {modules} m ON m.name = :forum
               JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = f.id
              WHERE bcud.onlanding = 1 AND cm.idnumber = :updatesforum AND f.course $insql AND cm.visible = 1
                    AND d.groupid = -1 AND p.deleted = 0
                    AND d.timestart <= :now1 AND (d.timeend = 0 OR d.timeend > :now2)
           ORDER BY sorttime DESC, d.id DESC",
            $params + ['forum' => 'forum', 'updatesforum' => 'courseupdates', 'now1' => $now, 'now2' => $now],
            0, self::CANDIDATES);
    }

    /**
     * The first rows anyone may know about, at most PER_COURSE of a course unless the list would stay short.
     *
     * @param \stdClass[] $rows newest first, with cmid, courseid and sorttime
     * @param bool $page for the page of the updates
     * @return array list of [row, cm_info], newest first
     */
    protected static function pick(array $rows, bool $page): array {
        $limit = $page ? self::PAGE_LIMIT : self::LIMIT;
        $most = $page ? self::PAGE_LIMIT : self::PER_COURSE;
        $picked = [];
        $spare = [];
        $percourse = [];
        foreach (array_values($rows) as $i => $row) {
            if (count($picked) >= $limit) {
                break;
            }
            $full = ($percourse[$row->courseid] ?? 0) >= $most;
            if ($full && count($spare) >= $limit) {
                continue;
            }
            $cm = get_fast_modinfo($row->courseid)->cms[$row->cmid] ?? null;
            if (!$cm || !self::is_public($cm)) {
                continue;
            }
            if ($full) {
                $spare[$i] = [$row, $cm];
            } else {
                $picked[$i] = [$row, $cm];
                $percourse[$row->courseid] = ($percourse[$row->courseid] ?? 0) + 1;
            }
        }
        $picked += array_slice($spare, 0, $limit - count($picked), true);
        ksort($picked);
        return array_values($picked);
    }

    /**
     * Whether everybody in the course sees the activity: no hiding and no restriction, on it, its section or its course.
     *
     * @param cm_info $cm
     * @return bool
     */
    protected static function is_public(cm_info $cm): bool {
        // An admin who opens the landing page also gets the hidden courses in its list.
        return $cm->get_course()->visible && $cm->visible && $cm->visibleoncoursepage && !$cm->deletioninprogress && empty($cm->availability)
            && $cm->url && self::is_section_public($cm->get_section_info());
    }

    /**
     * Same for a section and, for a subsection, the section it is in.
     *
     * @param section_info $section
     * @return bool
     */
    protected static function is_section_public(section_info $section): bool {
        if (!$section->visible || !empty($section->availability)) {
            return false;
        }
        $parent = $section->get_component_instance()?->get_parent_section();
        return !$parent || self::is_section_public($parent);
    }

    /**
     * What the items of both lists have in common.
     *
     * @param cm_info $cm
     * @param int $time
     * @return array
     */
    protected static function item(cm_info $cm, int $time): array {
        $course = $cm->get_course();
        return [
            'courseid' => (int) $course->id,
            'time' => $time,
            'course' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
            'date' => userdate($time, get_string('strftimedate', 'langconfig')),
        ];
    }

    /**
     * Address of a page of this site; empty for a page of a plugin that is not installed.
     *
     * @param string $path
     * @param array $params
     * @return string
     */
    protected static function page(string $path, array $params = []): string {
        global $CFG;
        return is_file($CFG->dirroot . $path) ? (new moodle_url($path, $params))->out(false) : '';
    }
}
