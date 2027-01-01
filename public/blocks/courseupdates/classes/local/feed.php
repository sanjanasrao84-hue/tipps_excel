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

use block_courseupdates\local\source\calendar;
use block_courseupdates\local\source\logstore;
use context_course;
use core_text;
use moodle_url;
use stdClass;

/**
 * The latest updates of the current user's courses, newest first.
 *
 * Courses: the ones the user is actively enrolled in, plus the ones they may edit without being enrolled
 * (managers and admins, through a category or site role), up to block_courseupdates/maxcourses. On a course page,
 * only that course, if the user is enrolled in it or may edit it.
 *
 * New participants are not in this list: they have a section of their own (participants).
 *
 * Sources: the log store (activities added or changed, forum posts, grades, submissions, quiz attempts, course
 * changes) and the calendar (deadlines, quizzes opening). Every item is checked for this user
 * by its source: activity visibility from the course cache (hidden activities and sections, restricted access,
 * moodle/course:viewhiddenactivities), capabilities, separate groups, hidden grades. Updates the user made are
 * left out, except grades they received.
 *
 * The user is always the session user ($USER). The result is cached for a few minutes (cache definition "feed").
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feed {

    /** @var int Items kept per user and filter. */
    const MAX_ITEMS = 200;

    /** @var int Default number of days to look back. */
    const DEFAULT_DAYS = 14;

    /** @var int Default number of courses, at most. */
    const DEFAULT_MAXCOURSES = 100;

    /** @var int Items younger than this (seconds) are flagged as new. */
    const NEW_PERIOD = DAYSECS;

    /** @var int Length of descriptions, in characters. */
    const EXCERPT_LENGTH = 160;

    /**
     * A page of updates.
     *
     * @param int $courseid One course, or 0 for all the user's courses.
     * @param int $limit
     * @param int $offset
     * @param bool $mixed First page only: the newest update of each kind first (as many kinds as fit), so a short
     *     list shows different kinds rather than, say, five forum posts. Still shown newest first.
     * @param int|null $seen Updates after this time are unread; null: after the user's last visit to each course.
     * @param string $place dashboard, course (the course page) or all (the View all page): updates and announcements
     *     whose author unticked that place (display) are left out.
     * @return array ['items' => template data, 'total' => int, 'courses' => [['id', 'name'], ...] with updates]
     */
    public static function fetch(int $courseid = 0, int $limit = 10, int $offset = 0, bool $mixed = false,
            ?int $seen = null, string $place = 'dashboard'): array {
        if (!isloggedin() || isguestuser()) {
            return ['items' => [], 'total' => 0, 'courses' => []];
        }
        $all = self::all($courseid, $place);

        $courses = [];
        foreach ($all as $item) {
            $courses[$item['courseid']] = ['id' => $item['courseid'], 'name' => $item['coursename']];
        }
        uasort($courses, fn($a, $b) => strcasecmp($a['name'], $b['name']));

        $page = $mixed && $offset <= 0 ? self::mixed($all, max(1, $limit))
            : array_slice($all, max(0, $offset), max(1, $limit));
        return [
            'items' => array_map(fn($item) => self::export($item, $seen), $page),
            'total' => count($all),
            'courses' => array_values($courses),
        ];
    }

    /**
     * Every update the user may see (cached for a few minutes), newest first.
     *
     * @param int $courseid One course, or 0 for all the user's courses.
     * @param string $place As in fetch().
     * @return array
     */
    protected static function all(int $courseid, string $place): array {
        global $USER;
        $cache = \cache::make('block_courseupdates', 'feed');
        $key = 'u' . $USER->id . '_c' . $courseid . '_' . $place . '_' . preg_replace('/[^a-zA-Z0-9_]/', '_', current_language());
        $all = $cache->get($key);
        if ($all === false) {
            $all = self::build($courseid, $place);
            $cache->set($key, $all);
        }
        return $all;
    }

    /** @var string User preference prefix: when the user last opened a course page (one per course). */
    const SEEN_PREFERENCE = 'block_courseupdates_seen_';

    /**
     * When the user last opened the course's page (0: never): later updates are unread.
     *
     * @param int $courseid
     * @return int
     */
    public static function seen(int $courseid): int {
        return (int) get_user_preferences(self::SEEN_PREFERENCE . $courseid, 0);
    }

    /**
     * Records that the user opened the course's page now, and returns when they had opened it before.
     *
     * @param int $courseid
     * @return int The previous time (0: never).
     */
    public static function mark_seen(int $courseid): int {
        $previous = self::seen($courseid);
        if (isloggedin() && !isguestuser()) {
            set_user_preference(self::SEEN_PREFERENCE . $courseid, time());
        }
        return $previous;
    }

    /**
     * How many of the course's updates are unread: happened after $seen (and are not in the future).
     *
     * @param int $courseid
     * @param int $seen
     * @return int
     */
    public static function count_unread(int $courseid, int $seen): int {
        if (!isloggedin() || isguestuser()) {
            return 0;
        }
        $now = time();
        return count(array_filter(self::all($courseid, 'course'),
            fn($item) => $item['sorttime'] > $seen && $item['sorttime'] <= $now));
    }

    /**
     * A short list with as many kinds of update as fit: the newest of each kind, then the newest of the rest.
     *
     * @param array $all Items, newest first.
     * @param int $limit
     * @return array Items, newest first.
     */
    protected static function mixed(array $all, int $limit): array {
        $picked = [];
        $kinds = [];
        foreach ($all as $i => $item) {
            if (count($picked) >= $limit) {
                break;
            }
            if (!isset($kinds[$item['type']])) {
                $kinds[$item['type']] = true;
                $picked[$i] = $item;
            }
        }
        foreach ($all as $i => $item) {
            if (count($picked) >= $limit) {
                break;
            }
            $picked[$i] = $picked[$i] ?? $item;
        }
        ksort($picked);
        return array_values($picked);
    }

    /**
     * Whether the user may see a course's updates: enrolled (active) or allowed to edit it.
     *
     * @param stdClass $course
     * @return bool
     */
    public static function can_view_course(stdClass $course): bool {
        global $USER;
        if ($course->id == SITEID || !isloggedin() || isguestuser()) {
            return false;
        }
        $context = context_course::instance($course->id);
        if (has_capability('moodle/course:update', $context)) {
            return true;
        }
        if (!$course->visible && !has_capability('moodle/course:viewhiddencourses', $context)) {
            return false;
        }
        return is_enrolled($context, $USER, '', true);
    }

    /**
     * The courses whose updates the user sees.
     *
     * @param int $courseid One course, or 0 for all.
     * @return stdClass[] By id.
     */
    public static function courses(int $courseid = 0): array {
        global $DB, $USER;

        // format: get_section_name() (section names in the descriptions) needs it.
        $fields = 'id, fullname, shortname, visible, category, format, groupmode, groupmodeforce, cacherev';
        if ($courseid) {
            $course = $DB->get_record('course', ['id' => $courseid], $fields);
            return $course && self::can_view_course($course) ? [$course->id => $course] : [];
        }

        $max = (int) get_config('block_courseupdates', 'maxcourses') ?: self::DEFAULT_MAXCOURSES;
        // Active enrolments; hidden courses only with moodle/course:viewhiddencourses (enrol_get_my_courses()).
        $courses = enrol_get_my_courses(['fullname', 'shortname', 'visible', 'category', 'format', 'groupmode', 'groupmodeforce',
            'cacherev'], 'visible DESC, sortorder ASC', $max);
        // Courses the user manages without being enrolled (category or site managers, admins).
        if (count($courses) < $max) {
            $managed = get_user_capability_course('moodle/course:update', $USER->id, true,
                'fullname,shortname,visible,category,format,groupmode,groupmodeforce,cacherev', 'timemodified DESC', $max) ?: [];
            foreach ($managed as $course) {
                if (count($courses) >= $max) {
                    break;
                }
                $courses[$course->id] = $courses[$course->id] ?? $course;
            }
        }
        unset($courses[SITEID]);
        // Feeds (the channel subscription, local_editorial) is no course to its subscribers: not among their course updates.
        if (class_exists('\local_editorial\system_updates') && !is_siteadmin()) {
            unset($courses[\local_editorial\system_updates::feeds_id()]);
        }
        return $courses;
    }

    /**
     * Builds the user's updates (before paging).
     *
     * @param int $courseid One course, or 0 for all.
     * @param string $place As in fetch().
     * @return array Items, newest first.
     */
    protected static function build(int $courseid, string $place): array {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/course/lib.php');

        $courses = self::courses($courseid);
        if (!$courses) {
            return [];
        }
        $viewers = [];
        foreach ($courses as $course) {
            $viewers[$course->id] = new viewer($course, (int) $USER->id);
        }
        $days = (int) get_config('block_courseupdates', 'days') ?: self::DEFAULT_DAYS;
        $since = time() - $days * DAYSECS;

        $items = array_merge(
            logstore::collect($viewers, $since, $place, $courseid > 0),
            calendar::collect($viewers, $since)
        );
        usort($items, fn($a, $b) => [$b['sorttime'], $b['key']] <=> [$a['sorttime'], $a['key']]);

        // One item per key (the newest), then the names.
        $unique = [];
        foreach ($items as $item) {
            if (!isset($unique[$item['key']])) {
                $unique[$item['key']] = $item;
            }
            if (count($unique) >= self::MAX_ITEMS) {
                break;
            }
        }
        return self::add_names(array_values($unique), $viewers);
    }

    /**
     * Adds the course and actor names to items.
     *
     * @param array $items
     * @param viewer[] $viewers
     * @return array
     */
    protected static function add_names(array $items, array $viewers): array {
        global $DB;

        $userids = array_unique(array_filter(array_column($items, 'actorid')));
        $users = [];
        if ($userids) {
            $fields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;
            $users = $DB->get_records_list('user', 'id', $userids, '', 'id, deleted, ' . $fields);
        }
        foreach ($items as &$item) {
            $viewer = $viewers[$item['courseid']];
            $item['coursename'] = format_string($viewer->course->fullname, true, ['context' => $viewer->context]);
            $user = $users[$item['actorid']] ?? null;
            $item['actorname'] = $user && !$user->deleted
                ? fullname($user, has_capability('moodle/site:viewfullnames', $viewer->context)) : '';
        }
        return $items;
    }

    /**
     * Template data of an item: adds what depends on the moment (relative time, "new") and the type's label.
     *
     * @param array $item
     * @param int|null $seen Unread when it happened after this; null: after the user's last visit to its course.
     * @return array
     */
    public static function export(array $item, ?int $seen = null): array {
        $time = (int) $item['time'];
        $item['icon'] = types::ICONS[$item['type']] ?? 'fa-circle-info';
        $item['typelabel'] = get_string('type_' . $item['type'], 'block_courseupdates');
        $item['courseurl'] = (new moodle_url('/course/view.php', ['id' => $item['courseid']]))->out(false);
        $item['date'] = userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
        $item['isodate'] = date('c', $time);
        $item['relative'] = self::relative($time);
        $item['isnew'] = $item['sorttime'] > time() - self::NEW_PERIOD && $item['sorttime'] <= time();
        $item['unread'] = $item['sorttime'] > ($seen ?? self::seen((int) $item['courseid'])) && $item['sorttime'] <= time();
        $item['hasactor'] = $item['actorname'] !== '';
        return $item;
    }

    /**
     * "2 hours ago" / "in 3 days" (the widget's JS refines it in the browser).
     *
     * @param int $time
     * @return string
     */
    public static function relative(int $time): string {
        $diff = time() - $time;
        $abs = abs($diff);
        if ($abs < MINSECS) {
            return get_string('justnow', 'block_courseupdates');
        }
        foreach ([YEARSECS, WEEKSECS, DAYSECS, HOURSECS, MINSECS] as $unit) {
            if ($abs >= $unit) {
                $abs = (int) round($abs / $unit) * $unit;
                break;
            }
        }
        return get_string($diff >= 0 ? 'ago' : 'infuture', 'block_courseupdates', format_time($abs));
    }

    /**
     * Plain text preview of formatted text.
     *
     * @param string $text
     * @param int $format
     * @param \context $context
     * @return string
     */
    public static function excerpt(string $text, int $format, \context $context): string {
        $html = format_text($text, $format, ['context' => $context, 'overflowdiv' => false]);
        $plain = trim(preg_replace('/\s+/', ' ', html_to_text($html, 0, false)));
        return core_text::strlen($plain) > self::EXCERPT_LENGTH
            ? rtrim(core_text::substr($plain, 0, self::EXCERPT_LENGTH - 1)) . '…' : $plain;
    }

    /**
     * An item.
     *
     * @param string $key Unique per thing (the newest item of a key is kept).
     * @param string $type A key of types::ICONS.
     * @param viewer $viewer
     * @param int $sorttime When it happened (sort order).
     * @param string $title HTML: formatted (format_string()) or escaped text.
     * @param string $description HTML: escaped text.
     * @param moodle_url|null $url
     * @param int $actorid Who did it, 0 for nobody.
     * @param int|null $time The time shown, when not $sorttime (a due date).
     * @return array
     */
    public static function item(string $key, string $type, viewer $viewer, int $sorttime, string $title,
            string $description, ?moodle_url $url, int $actorid = 0, ?int $time = null): array {
        return [
            'key' => $key,
            'type' => $type,
            'courseid' => (int) $viewer->course->id,
            'sorttime' => $sorttime,
            'time' => $time ?? $sorttime,
            'title' => $title,
            'description' => $description,
            'url' => ($url ?? new moodle_url('/course/view.php', ['id' => $viewer->course->id]))->out(false),
            'actorid' => $actorid,
        ];
    }
}
