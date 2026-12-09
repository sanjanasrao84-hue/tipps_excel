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

namespace block_activitytracker\local;

use context_course;
use core_completion\progress;
use core_course\external\course_summary_exporter;
use moodle_url;

/**
 * The session user's own activity in their courses (all of them, or the one the block is in).
 *
 * Sources: logstore_standard_log (time spent, weekly chart, streaks, top courses), block_recentlyaccesseditems and
 * user_lastaccess (continue, recently accessed), course_modules_completion and course_completions (completed
 * activities and courses) and the completion API (course progress). Actions done while logged in as someone else
 * are not counted.
 *
 * @package    block_activitytracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner {

    /** @var int Items in "Recently accessed". */
    const RECENT = 8;

    /** @var int Most "Continue where you left off" cards (one per course, most recently opened first). */
    const CONTINUE_MAX = 4;

    /** @var int Items in "Top courses" (or top activities on a course page). */
    const TOP = 5;

    /** @var int Items in the monthly recap's top list. */
    const RECAP_TOP = 3;

    /** @var int Days of history read for the best streak. */
    const STREAK_DAYS = 400;

    /** @var \stdClass */
    protected \stdClass $user;

    /** @var \stdClass[] The courses covered, by id. */
    protected array $courses;

    /** @var int The course the block is in, or 0. */
    protected int $courseid;

    /** @var period */
    protected period $period;

    /** @var \renderer_base */
    protected \renderer_base $output;

    /** @var array Course progress cache: course id => int|null. */
    protected array $progress = [];

    /**
     * Constructor.
     *
     * @param \stdClass $user
     * @param \stdClass[] $courses
     * @param int $courseid
     * @param period $period
     * @param \renderer_base $output
     */
    public function __construct(\stdClass $user, array $courses, int $courseid, period $period, \renderer_base $output) {
        $this->user = $user;
        $this->courses = $courses;
        $this->courseid = $courseid;
        $this->period = $period;
        $this->output = $output;
    }

    /**
     * Everything the "My activity" view shows.
     *
     * @return array
     */
    public function export(): array {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $time = $this->time_spent();
        [$streak, $best, $activetoday] = $this->streaks();
        $completed = $this->completed_activities();
        $recent = $this->recent();
        $top = $this->courseid ? $this->top_activities($time) : $this->top_courses($time);

        $continue = $this->continue_cards();
        return [
            'continues' => $continue,
            'hascontinues' => !empty($continue),
            'recent' => array_values(array_slice($recent, 0, self::RECENT)),
            'hasrecent' => !empty($recent),
            'stats' => [
                'weektime' => sessions::format($time['week']),
                'weekseconds' => $time['week'],
                'completed' => $completed['total'],
                'completedweek' => $completed['week'],
                'streak' => $streak,
                'beststreak' => $best,
                'streakactive' => $activetoday,
            ],
            'week' => $this->week_chart($time['days']),
            'top' => $top,
            'recap' => $this->recap($time, $completed, $streak, $best, $top),
        ];
    }

    /**
     * Time spent from this week's and this month's log entries.
     *
     * @return array week (seconds), days (seconds per day of this week), month (seconds), monthdays (active days),
     *     weekdays (seconds this month per ISO weekday), courses / activities (seconds and actions this month).
     */
    protected function time_spent(): array {
        global $DB;

        [$coursesql, $params] = $DB->get_in_or_equal(array_keys($this->courses), SQL_PARAMS_NAMED, 'crs');
        $params += ['userid' => $this->user->id, 'since' => $this->period->since];
        $rs = $DB->get_recordset_sql(
            "SELECT l.id, l.courseid, l.contextlevel, l.contextinstanceid, l.timecreated
               FROM {logstore_standard_log} l
              WHERE l.userid = :userid AND l.timecreated >= :since AND l.courseid $coursesql AND l.realuserid IS NULL
           ORDER BY l.timecreated ASC, l.id ASC", $params);
        $entries = [];
        foreach ($rs as $entry) {
            $entries[] = [(int) $entry->timecreated, (int) $entry->courseid,
                $entry->contextlevel == CONTEXT_MODULE ? (int) $entry->contextinstanceid : 0];
        }
        $rs->close();

        $result = ['week' => 0, 'days' => array_fill(0, 7, 0), 'month' => 0, 'monthdays' => [],
            'weekdays' => array_fill(1, 7, 0), 'courses' => [], 'activities' => []];
        foreach (sessions::credit(array_column($entries, 0)) as $i => $seconds) {
            [$time, $courseid, $cmid] = $entries[$i];
            $day = $this->period->weekindex($time);
            if ($day !== null) {
                $result['week'] += $seconds;
                $result['days'][$day] += $seconds;
            }
            if ($time < $this->period->monthstart) {
                continue;
            }
            $result['month'] += $seconds;
            $result['monthdays'][$this->period->day($time)] = true;
            $result['weekdays'][$this->period->weekday($time)] += $seconds;
            $result['courses'][$courseid] ??= ['seconds' => 0, 'actions' => 0];
            $result['courses'][$courseid]['seconds'] += $seconds;
            $result['courses'][$courseid]['actions']++;
            if ($cmid) {
                $result['activities'][$cmid] ??= ['seconds' => 0, 'actions' => 0];
                $result['activities'][$cmid]['seconds'] += $seconds;
                $result['activities'][$cmid]['actions']++;
            }
        }
        return $result;
    }

    /**
     * Current and best streak of days with activity in the courses (best over the last STREAK_DAYS days).
     *
     * A streak still counts today until the day is over: with activity yesterday and not yet today, it is the run
     * up to yesterday.
     *
     * @return array [current, best, active today]
     */
    protected function streaks(): array {
        global $DB;

        [$coursesql, $params] = $DB->get_in_or_equal(array_keys($this->courses), SQL_PARAMS_NAMED, 'crs');
        $params += [
            'offset' => $this->period->offset,
            'userid' => $this->user->id,
            'since' => $this->period->today - self::STREAK_DAYS * DAYSECS,
        ];
        $days = $DB->get_fieldset_sql(
            "SELECT DISTINCT FLOOR((l.timecreated + :offset) / " . DAYSECS . ") AS dayno
               FROM {logstore_standard_log} l
              WHERE l.userid = :userid AND l.timecreated >= :since AND l.courseid $coursesql
                    AND l.realuserid IS NULL", $params);
        $days = array_flip(array_map('intval', $days));
        if (!$days) {
            return [0, 0, false];
        }

        $today = $this->period->daynumber($this->period->now);
        $activetoday = isset($days[$today]);
        $current = 0;
        for ($day = $activetoday ? $today : $today - 1; isset($days[$day]); $day--) {
            $current++;
        }

        $best = 0;
        $run = 0;
        $previous = null;
        $sorted = array_keys($days);
        sort($sorted);
        foreach ($sorted as $day) {
            $run = $previous !== null && $day === $previous + 1 ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $day;
        }
        return [$current, max($best, $current), $activetoday];
    }

    /**
     * Completed activities in the courses: in total, this week and this month; and courses completed this month.
     *
     * @return array
     */
    protected function completed_activities(): array {
        global $DB;

        [$coursesql, $params] = $DB->get_in_or_equal(array_keys($this->courses), SQL_PARAMS_NAMED, 'crs');
        [$statesql, $stateparams] = $DB->get_in_or_equal([COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS],
            SQL_PARAMS_NAMED, 'state');
        $params += $stateparams + [
            'userid' => $this->user->id,
            'week' => $this->period->weekstart,
            'month' => $this->period->monthstart,
        ];
        $counts = $DB->get_record_sql(
            "SELECT COUNT(1) AS total,
                    COALESCE(SUM(CASE WHEN cmc.timemodified >= :week THEN 1 ELSE 0 END), 0) AS weekcount,
                    COALESCE(SUM(CASE WHEN cmc.timemodified >= :month THEN 1 ELSE 0 END), 0) AS monthcount
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE cmc.userid = :userid AND cmc.completionstate $statesql AND cm.course $coursesql
                    AND cm.deletioninprogress = 0", $params);

        [$coursesql, $params] = $DB->get_in_or_equal(array_keys($this->courses), SQL_PARAMS_NAMED, 'crs');
        $params += ['userid' => $this->user->id, 'month' => $this->period->monthstart];
        $courses = $DB->count_records_select('course_completions',
            "userid = :userid AND course $coursesql AND timecompleted >= :month", $params);

        return [
            'total' => (int) $counts->total,
            'week' => (int) $counts->weekcount,
            'month' => (int) $counts->monthcount,
            'courses' => $courses,
        ];
    }

    /**
     * Recently opened activities and courses, newest first (on a course page, only that course's activities).
     *
     * @return array
     */
    protected function recent(): array {
        global $DB;

        $items = [];
        $courseids = array_keys($this->courses);
        if ($DB->get_manager()->table_exists('block_recentlyaccesseditems')) {
            [$coursesql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'crs');
            $params['userid'] = $this->user->id;
            $records = $DB->get_records_select('block_recentlyaccesseditems', "userid = :userid AND courseid $coursesql",
                $params, 'timeaccess DESC, id DESC', 'id, courseid, cmid, timeaccess', 0, self::RECENT * 2);
            foreach ($records as $record) {
                try {
                    $cm = get_fast_modinfo($record->courseid, $this->user->id)->get_cm($record->cmid);
                } catch (\moodle_exception $e) {
                    continue; // Deleted since.
                }
                if (!$cm->uservisible || !$cm->url) {
                    continue;
                }
                $items[] = [
                    'isactivity' => true,
                    'courseid' => (int) $record->courseid,
                    'name' => $cm->get_formatted_name(),
                    // A lang_string object (or null): the web service needs plain text.
                    'modname' => (string) ($cm->get_module_type_name() ?? get_string('modulename', $cm->modname)),
                    'iconurl' => $cm->get_icon_url()->out(false),
                    'image' => '',
                    'coursename' => $this->course_name($this->courses[$record->courseid]),
                    'url' => $cm->url->out(false),
                    'time' => (int) $record->timeaccess,
                ] + $this->dates((int) $record->timeaccess);
                if (count($items) === self::RECENT) {
                    break;
                }
            }
        }

        if (!$this->courseid) {
            [$coursesql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'crs');
            $params['userid'] = $this->user->id;
            $records = $DB->get_records_select('user_lastaccess', "userid = :userid AND courseid $coursesql",
                $params, 'timeaccess DESC', 'id, courseid, timeaccess', 0, self::RECENT);
            foreach ($records as $record) {
                $course = $this->courses[$record->courseid];
                $items[] = [
                    'isactivity' => false,
                    'courseid' => (int) $course->id,
                    'name' => $this->course_name($course),
                    'modname' => get_string('course'),
                    'iconurl' => '',
                    'image' => $this->course_image($course),
                    'coursename' => $this->course_name($course),
                    'url' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
                    'time' => (int) $record->timeaccess,
                ] + $this->dates((int) $record->timeaccess);
            }
        }

        usort($items, fn($a, $b) => $b['time'] <=> $a['time']);
        return $items;
    }

    /**
     * "Continue where you left off", one card per course (on a course page, that course only): the activity last
     * opened in it, else the course itself, or "Start learning" for a course not opened yet. Most recently opened
     * courses first, then the ones not opened yet; at most CONTINUE_MAX. Two queries, whatever the number of courses.
     *
     * @return array
     */
    protected function continue_cards(): array {
        global $DB;

        $courseids = array_keys($this->courses);
        if (!$courseids) {
            return [];
        }
        $last = []; // Course id => [time, activity item or null].

        // The latest opened activity of each course (the block's table holds one row per activity).
        if ($DB->get_manager()->table_exists('block_recentlyaccesseditems')) {
            [$coursesql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'crs');
            $params['userid'] = $this->user->id;
            $records = $DB->get_recordset_select('block_recentlyaccesseditems', "userid = :userid AND courseid $coursesql",
                $params, 'timeaccess DESC, id DESC', 'id, courseid, cmid, timeaccess');
            foreach ($records as $record) {
                $courseid = (int) $record->courseid;
                if (isset($last[$courseid])) {
                    continue;
                }
                try {
                    $cm = get_fast_modinfo($courseid, $this->user->id)->get_cm($record->cmid);
                } catch (\moodle_exception $e) {
                    continue; // Deleted since.
                }
                if (!$cm->uservisible || !$cm->url) {
                    continue;
                }
                $last[$courseid] = [(int) $record->timeaccess, [
                    'name' => $cm->get_formatted_name(),
                    // A lang_string object (or null): the web service needs plain text.
                    'modname' => (string) ($cm->get_module_type_name() ?? get_string('modulename', $cm->modname)),
                    'iconurl' => $cm->get_icon_url()->out(false),
                    'url' => $cm->url->out(false),
                ]];
                if (count($last) === count($courseids)) {
                    break;
                }
            }
            $records->close();
        }

        // Courses opened, but none of their activities: the course page.
        [$coursesql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'crs');
        $params['userid'] = $this->user->id;
        foreach ($DB->get_records_select_menu('user_lastaccess', "userid = :userid AND courseid $coursesql", $params,
                '', 'courseid, timeaccess') as $courseid => $time) {
            if (!isset($last[$courseid])) {
                $last[(int) $courseid] = [(int) $time, null];
            }
        }

        // Most recently opened first, then the courses not opened yet in their usual order.
        $order = array_keys($last);
        usort($order, fn($a, $b) => $last[$b][0] <=> $last[$a][0]);
        $order = array_merge($order, array_values(array_diff($courseids, $order)));

        $cards = [];
        foreach (array_slice($order, 0, self::CONTINUE_MAX) as $courseid) {
            $course = $this->courses[$courseid];
            [$time, $activity] = $last[$courseid] ?? [0, null];
            $progress = $this->progress($course);
            $cards[] = [
                'fresh' => !$time,
                'isactivity' => $activity !== null,
                'courseid' => (int) $courseid,
                'name' => $activity ? $activity['name'] : $this->course_name($course),
                'modname' => $activity ? $activity['modname'] : get_string('course'),
                'iconurl' => $activity ? $activity['iconurl'] : '',
                'coursename' => $this->course_name($course),
                'image' => $this->course_image($course),
                'url' => $activity ? $activity['url'] : (new moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
                'hasprogress' => $progress !== null,
                'progress' => $progress ?? 0,
            ] + ($time ? $this->dates($time) : ['isodate' => '', 'date' => '']);
        }
        return $cards;
    }

    /**
     * The Monday to Sunday chart: minutes per day.
     *
     * @param int[] $days Seconds per day of this week.
     * @return array
     */
    protected function week_chart(array $days): array {
        $labels = [];
        $minutes = [];
        $list = [];
        foreach ($this->period->weekdays as $i => $start) {
            $labels[] = userdate($start, '%a');
            $minutes[] = (int) round($days[$i] / MINSECS);
            $list[] = [
                'label' => userdate($start, '%A'),
                'text' => sessions::format($days[$i]),
                'istoday' => $start === $this->period->today,
            ];
        }
        $series = new \core\chart_series(get_string('minutes', 'block_activitytracker'), $minutes);
        $chart = new \core\chart_bar();
        $chart->add_series($series);
        $chart->set_labels($labels);
        $chart->set_legend_options(['display' => false]);
        $yaxis = $chart->get_yaxis(0, true);
        $yaxis->set_min(0);
        $yaxis->set_label(get_string('minutes', 'block_activitytracker'));
        return [
            'chart' => json_encode($chart),
            'total' => sessions::format(array_sum($days)),
            'hasdata' => array_sum($days) > 0,
            'days' => $list,
        ];
    }

    /**
     * Courses ranked by time spent this month, and by number of actions.
     *
     * @param array $time From time_spent().
     * @return array
     */
    protected function top_courses(array $time): array {
        $items = [];
        foreach ($time['courses'] as $courseid => $figures) {
            $course = $this->courses[$courseid];
            $progress = $this->progress($course);
            $items[] = [
                'name' => $this->course_name($course),
                'url' => (new moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
                'seconds' => $figures['seconds'],
                'timetext' => sessions::format($figures['seconds']),
                'actions' => $figures['actions'],
                'hasprogress' => $progress !== null,
                'progress' => $progress ?? 0,
                'done' => false,
                'iconurl' => '',
            ];
        }
        return $this->ranked($items, false);
    }

    /**
     * On a course page: the course's activities ranked by time spent this month, and by number of actions.
     *
     * @param array $time From time_spent().
     * @return array
     */
    protected function top_activities(array $time): array {
        global $DB;

        $modinfo = get_fast_modinfo($this->courseid, $this->user->id);
        $done = [];
        if ($time['activities']) {
            [$cmsql, $params] = $DB->get_in_or_equal(array_keys($time['activities']), SQL_PARAMS_NAMED, 'cm');
            [$statesql, $stateparams] = $DB->get_in_or_equal([COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS],
                SQL_PARAMS_NAMED, 'state');
            $params += $stateparams + ['userid' => $this->user->id];
            $done = array_flip($DB->get_fieldset_select('course_modules_completion', 'coursemoduleid',
                "userid = :userid AND coursemoduleid $cmsql AND completionstate $statesql", $params));
        }
        $items = [];
        foreach ($time['activities'] as $cmid => $figures) {
            try {
                $cm = $modinfo->get_cm($cmid);
            } catch (\moodle_exception $e) {
                continue;
            }
            if (!$cm->uservisible) {
                continue;
            }
            $items[] = [
                'name' => $cm->get_formatted_name(),
                'url' => $cm->url ? $cm->url->out(false) : '',
                'seconds' => $figures['seconds'],
                'timetext' => sessions::format($figures['seconds']),
                'actions' => $figures['actions'],
                'hasprogress' => false,
                'progress' => 0,
                'done' => isset($done[$cmid]),
                'iconurl' => $cm->get_icon_url()->out(false),
            ];
        }
        return $this->ranked($items, true);
    }

    /**
     * The top items by time and by actions.
     *
     * @param array $items
     * @param bool $activities Whether they are activities (course page) or courses.
     * @return array
     */
    protected function ranked(array $items, bool $activities): array {
        $rank = function(array $items, string $key): array {
            usort($items, fn($a, $b) => [$b[$key], $b['seconds']] <=> [$a[$key], $a['seconds']]);
            $items = array_slice($items, 0, self::TOP);
            foreach ($items as $i => $item) {
                $items[$i]['rank'] = $i + 1;
            }
            return $items;
        };
        return [
            'isactivities' => $activities,
            'bytime' => $rank($items, 'seconds'),
            'byactions' => $rank($items, 'actions'),
            'hastop' => !empty($items),
        ];
    }

    /**
     * The monthly recap.
     *
     * @param array $time
     * @param array $completed
     * @param int $streak
     * @param int $best
     * @param array $top
     * @return array
     */
    protected function recap(array $time, array $completed, int $streak, int $best, array $top): array {
        $busiest = null;
        if ($time['month'] > 0) {
            $weekday = array_search(max($time['weekdays']), $time['weekdays'], true);
            // Name of that weekday: Monday of this week plus (weekday - 1) days.
            $busiest = userdate($this->period->weekdays[$weekday - 1], '%A');
        }
        $first = $top['bytime'][0] ?? null;
        return [
            'month' => userdate($this->period->monthstart, get_string('strftimemonthyear', 'langconfig')),
            'timetext' => sessions::format($time['month']),
            'hours' => format_float($time['month'] / HOURSECS, 1),
            'activedays' => count($time['monthdays']),
            'completed' => $completed['month'],
            'coursescompleted' => $completed['courses'],
            'hastop' => $first !== null,
            'topname' => $first ? $first['name'] : '',
            'toptime' => $first ? $first['timetext'] : '',
            'isactivities' => $top['isactivities'],
            'top' => array_map(fn($item) => ['rank' => $item['rank'], 'name' => $item['name'],
                'timetext' => $item['timetext']], array_slice($top['bytime'], 0, self::RECAP_TOP)),
            'streak' => $streak,
            'beststreak' => $best,
            'hasbusiest' => $busiest !== null,
            'busiestday' => $busiest ?? '',
            'hasactivity' => $time['month'] > 0 || $completed['month'] > 0,
        ];
    }

    /**
     * Course progress in percent, or null when completion is not tracked.
     *
     * @param \stdClass $course
     * @return int|null
     */
    protected function progress(\stdClass $course): ?int {
        if (!array_key_exists($course->id, $this->progress)) {
            $percent = progress::get_course_progress_percentage($course, $this->user->id);
            $this->progress[$course->id] = $percent === null ? null : (int) floor($percent);
        }
        return $this->progress[$course->id];
    }

    /**
     * Course name, formatted.
     *
     * @param \stdClass $course
     * @return string
     */
    protected function course_name(\stdClass $course): string {
        return format_string($course->fullname, true, ['context' => context_course::instance($course->id)]);
    }

    /**
     * Course image, or the generated pattern.
     *
     * @param \stdClass $course
     * @return string
     */
    protected function course_image(\stdClass $course): string {
        return course_summary_exporter::get_course_image($course) ?: $this->output->get_generated_image_for_id($course->id);
    }

    /**
     * A time as ISO 8601 (shown as "2 hours ago" by the JS) and in the user's format.
     *
     * @param int $time
     * @return array
     */
    protected function dates(int $time): array {
        return [
            'isodate' => date('c', $time),
            'date' => userdate($time, get_string('strftimedatetimeshort', 'langconfig')),
        ];
    }
}
