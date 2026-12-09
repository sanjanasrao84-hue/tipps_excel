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
use moodle_url;

/**
 * "Overview": everyone's activity in the courses a Manager (or site admin) manages. Counts only.
 *
 * @package    block_activitytracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overview {

    /** @var int Courses in the "Most active courses" list. */
    const TOP = 5;

    /** @var int[]|null Course ids, or null for every course. */
    protected ?array $courseids;

    /** @var period */
    protected period $period;

    /**
     * Constructor.
     *
     * @param int[]|null $courseids
     * @param period $period
     */
    public function __construct(?array $courseids, period $period) {
        $this->courseids = $courseids;
        $this->period = $period;
    }

    /**
     * Everything the "Overview" view shows.
     *
     * @return array
     */
    public function export(): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');

        $guest = (int) $CFG->siteguest;
        $logwhere = function(string $prefix, int $since) use ($guest): array {
            [$sql, $params] = scope::course_condition('l.courseid', $this->courseids, $prefix);
            return ["$sql AND l.timecreated >= :{$prefix}since AND l.userid > 0 AND l.userid <> :{$prefix}guest
                     AND l.realuserid IS NULL",
                $params + [$prefix . 'since' => $since, $prefix . 'guest' => $guest]];
        };

        // Active users per day of this week (and so this week and today), from distinct (user, day) pairs.
        [$where, $params] = $logwhere('w', $this->period->weekstart);
        $rs = $DB->get_recordset_sql(
            "SELECT DISTINCT l.userid, FLOOR((l.timecreated + :offset) / " . DAYSECS . ") AS dayno
               FROM {logstore_standard_log} l
              WHERE $where", $params + ['offset' => $this->period->offset]);
        $perday = array_fill(0, 7, []);
        $weekusers = [];
        $first = $this->period->daynumber($this->period->weekstart);
        foreach ($rs as $record) {
            $index = (int) $record->dayno - $first;
            if ($index >= 0 && $index < 7) {
                $perday[$index][$record->userid] = true;
                $weekusers[$record->userid] = true;
            }
        }
        $rs->close();
        $today = $this->period->weekindex($this->period->today);

        [$coursesql, $courseparams] = scope::course_condition('e.courseid', $this->courseids, 'ec');
        $enrolled = (int) $DB->count_records_sql(
            "SELECT COUNT(DISTINCT ue.userid)
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
               JOIN {user} u ON u.id = ue.userid AND u.deleted = 0 AND u.suspended = 0
              WHERE $coursesql AND ue.status = :active AND e.status = :enabled
                    AND ue.timestart <= :now1 AND (ue.timeend = 0 OR ue.timeend > :now2)",
            $courseparams + ['active' => ENROL_USER_ACTIVE, 'enabled' => ENROL_INSTANCE_ENABLED,
                'now1' => $this->period->now, 'now2' => $this->period->now]);

        [$coursesql, $courseparams] = scope::course_condition('cm.course', $this->courseids, 'cmc');
        [$statesql, $stateparams] = $DB->get_in_or_equal([COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS],
            SQL_PARAMS_NAMED, 'state');
        $completions = (int) $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE $coursesql AND cmc.completionstate $statesql AND cmc.timemodified >= :since",
            $courseparams + $stateparams + ['since' => $this->period->weekstart]);

        [$coursesql, $courseparams] = scope::course_condition('cc.course', $this->courseids, 'cc');
        $coursecompletions = (int) $DB->count_records_sql(
            "SELECT COUNT(1) FROM {course_completions} cc WHERE $coursesql AND cc.timecompleted >= :since",
            $courseparams + ['since' => $this->period->monthstart]);

        $coursecount = $this->courseids === null
            ? $DB->count_records_select('course', 'id <> :siteid', ['siteid' => SITEID])
            : count($this->courseids);

        return [
            'courses' => $coursecount,
            'enrolled' => $enrolled,
            'activeweek' => count($weekusers),
            'activetoday' => $today === null ? 0 : count($perday[$today]),
            'activepercent' => $enrolled ? min(100, (int) round(count($weekusers) / $enrolled * 100)) : 0,
            'completionsweek' => $completions,
            'coursecompletionsmonth' => $coursecompletions,
            'chart' => $this->chart(array_map('count', $perday)),
            'hasactivity' => !empty($weekusers),
            'top' => $this->top_courses($logwhere),
        ];
    }

    /**
     * Active users per day of this week, as a bar chart.
     *
     * @param int[] $counts Monday first.
     * @return string Chart JSON.
     */
    protected function chart(array $counts): string {
        $labels = array_map(fn($start) => userdate($start, '%a'), $this->period->weekdays);
        $chart = new \core\chart_bar();
        $chart->add_series(new \core\chart_series(get_string('activeusers', 'block_activitytracker'), $counts));
        $chart->set_labels($labels);
        $chart->set_legend_options(['display' => false]);
        $yaxis = $chart->get_yaxis(0, true);
        $yaxis->set_min(0);
        $yaxis->set_stepsize(max(1, (int) ceil(max($counts ?: [0]) / 5)));
        return json_encode($chart);
    }

    /**
     * Courses with the most active users this week.
     *
     * @param callable $logwhere
     * @return array
     */
    protected function top_courses(callable $logwhere): array {
        global $DB;

        [$where, $params] = $logwhere('t', $this->period->weekstart);
        $records = $DB->get_records_sql(
            "SELECT l.courseid, COUNT(DISTINCT l.userid) AS users
               FROM {logstore_standard_log} l
              WHERE $where
           GROUP BY l.courseid
           ORDER BY users DESC, l.courseid ASC", $params, 0, self::TOP);
        if (!$records) {
            return [];
        }
        $courses = $DB->get_records_list('course', 'id', array_keys($records), '', 'id, fullname');
        $max = max(array_map(fn($r) => (int) $r->users, $records));
        $items = [];
        foreach ($records as $courseid => $record) {
            if (!isset($courses[$courseid])) {
                continue; // Deleted since.
            }
            $items[] = [
                'rank' => count($items) + 1,
                'name' => format_string($courses[$courseid]->fullname, true,
                    ['context' => context_course::instance($courseid)]),
                'url' => (new moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
                'users' => (int) $record->users,
                'share' => $max ? (int) round($record->users / $max * 100) : 0,
            ];
        }
        return $items;
    }
}
