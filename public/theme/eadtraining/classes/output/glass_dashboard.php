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

namespace theme_eadtraining\output;

use core_completion\progress;
use renderable;
use renderer_base;
use templatable;

/**
 * Read-only learning overview shown at the top of the Dashboard.
 *
 * Every figure comes from existing Moodle data; nothing is written.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class glass_dashboard implements renderable, templatable {

    /** @var int Days shown in the activity chart. */
    const ACTIVITY_DAYS = 14;

    /** @var \stdClass The user the overview is for. */
    protected $user;

    /**
     * Constructor.
     *
     * @param \stdClass $user
     */
    public function __construct(\stdClass $user) {
        $this->user = $user;
    }

    /**
     * Export for the theme_eadtraining/glass_dashboard template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $data = ['firstname' => format_string($this->user->firstname)];
        // Someone who teaches sees the courses they teach, not a learner overview (see local\teaching).
        if (\theme_eadtraining\local\teaching::is_teacher((int) $this->user->id)) {
            $data['teacher'] = $this->teacher_overview($output);
        } else {
            $data['learner'] = $this->learner_overview();
        }
        $data += $this->announcements($output);
        return $data;
    }

    /**
     * A teacher's overview: the courses they teach, with their learners and the way in to each course.
     *
     * @param renderer_base $output
     * @return array
     */
    protected function teacher_overview(renderer_base $output): array {
        global $DB;

        $courseids = \theme_eadtraining\local\teaching::course_ids((int) $this->user->id);
        [$insql, $params] = $DB->get_in_or_equal($courseids);
        $records = $DB->get_records_select('course', "id $insql", $params, 'fullname ASC',
            'id, fullname, shortname, visible, summary, summaryformat, category');
        $studentroles = array_keys(get_archetype_roles('student'));
        $rolenames = role_fix_names(get_all_roles(), null, ROLENAME_ALIAS, true);

        $courses = [];
        $totalstudents = 0;
        foreach ($records as $course) {
            $context = \context_course::instance($course->id);
            $students = $studentroles ? count_role_users($studentroles, $context) : 0;
            $totalstudents += $students;
            $myroles = [];
            foreach (get_user_roles($context, $this->user->id, false) as $ra) {
                $myroles[$ra->roleid] = $rolenames[$ra->roleid] ?? '';
            }
            $image = \core_course\external\course_summary_exporter::get_course_image($course);
            $courses[] = [
                'name' => format_string($course->fullname, true, ['context' => $context]),
                'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
                'participantsurl' => (new \moodle_url('/user/index.php', ['id' => $course->id]))->out(false),
                'gradesurl' => (new \moodle_url('/grade/report/grader/index.php', ['id' => $course->id]))->out(false),
                'image' => $image ?: $output->get_generated_image_for_id($course->id),
                'roles' => implode(', ', array_filter($myroles)),
                'students' => $students,
                'hidden' => !$course->visible,
            ];
        }
        return [
            'coursecount' => count($courses),
            'studentcount' => $totalstudents,
            'courses' => $courses,
        ];
    }

    /** @var int Announcements shown on the Dashboard; the rest are on the "View all" page. */
    const ANNOUNCEMENTS = 5;

    /**
     * The announcements widget of block_course_announcements (it loads them through its web service, which checks
     * course membership on the server). Nothing when that plugin is not installed.
     *
     * @param renderer_base $output
     * @return array
     */
    protected function announcements(renderer_base $output): array {
        $widget = '\block_course_announcements\output\widget';
        if (!class_exists($widget)) {
            return [];
        }
        return [
            'showannouncements' => true,
            'announcementshtml' => $widget::render($output, self::ANNOUNCEMENTS),
        ];
    }

    /**
     * The user's own progress, activity and course status.
     *
     * @return array
     */
    protected function learner_overview(): array {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $courses = [];
        $completed = $inprogress = $notstarted = 0;
        foreach (enrol_get_my_courses(['enablecompletion'], 'fullname ASC') as $course) {
            $percent = progress::get_course_progress_percentage($course, $this->user->id);
            if ($percent === null) {
                // Completion tracking is off for this course: there is no progress to show.
                continue;
            }
            $percent = (int) round($percent);
            if ($percent >= 100) {
                $completed++;
            } else if ($percent > 0) {
                $inprogress++;
            } else {
                $notstarted++;
            }
            $courses[] = [
                'name' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
                'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
                'percent' => $percent,
            ];
        }

        $tracked = count($courses);
        $overall = $tracked ? (int) round(array_sum(array_column($courses, 'percent')) / $tracked) : 0;
        $activity = $this->activity_by_day();

        return [
            'overall' => $overall,
            'remaining' => 100 - $overall,
            'hascourses' => $tracked > 0,
            'coursecount' => $tracked,
            'courses' => $courses,
            'status' => $this->status_segments($completed, $inprogress, $notstarted),
            'activity' => $activity,
            'activitytotal' => array_sum(array_column($activity['days'], 'count')),
            'recent' => $this->recent_completions(),
            'completedactivities' => $this->completed_activity_count(),
        ];
    }

    /**
     * Activity-level actions (views, attempts, submissions) per day for the last ACTIVITY_DAYS days.
     *
     * @return array
     */
    protected function activity_by_day(): array {
        global $DB;

        $days = [];
        $today = usergetmidnight(time());
        for ($i = self::ACTIVITY_DAYS - 1; $i >= 0; $i--) {
            $start = $today - $i * DAYSECS;
            $days[userdate($start, '%Y-%m-%d')] = [
                'label' => userdate($start, '%d %b'),
                'short' => userdate($start, '%a'),
                'count' => 0,
            ];
        }

        $since = $today - (self::ACTIVITY_DAYS - 1) * DAYSECS;
        $times = $DB->get_fieldset_sql(
            "SELECT timecreated FROM {logstore_standard_log}
              WHERE userid = :userid AND contextlevel = :level AND timecreated >= :since",
            ['userid' => $this->user->id, 'level' => CONTEXT_MODULE, 'since' => $since]
        );
        foreach ($times as $time) {
            $key = userdate($time, '%Y-%m-%d');
            if (isset($days[$key])) {
                $days[$key]['count']++;
            }
        }

        return $this->columns(array_values($days));
    }

    /**
     * Adds each column's height (as a share of the tallest) for the column chart.
     *
     * @param array $columns Items with a 'count'.
     * @return array
     */
    protected function columns(array $columns): array {
        $max = max(array_merge([0], array_column($columns, 'count')));
        foreach ($columns as $i => $column) {
            $columns[$i]['height'] = $max ? max(2, (int) round($column['count'] / $max * 100)) : 0;
            $columns[$i]['iszero'] = $column['count'] === 0;
        }
        return ['days' => $columns, 'max' => $max, 'hasdata' => $max > 0];
    }

    /**
     * Completed / in progress / not started, as segments of one bar.
     *
     * @param int $completed
     * @param int $inprogress
     * @param int $notstarted
     * @return array
     */
    protected function status_segments(int $completed, int $inprogress, int $notstarted): array {
        $total = $completed + $inprogress + $notstarted;
        $segments = [];
        foreach ([
            ['key' => 'completed', 'count' => $completed, 'label' => get_string('completed', 'completion')],
            ['key' => 'inprogress', 'count' => $inprogress, 'label' => get_string('inprogress', 'completion')],
            ['key' => 'notstarted', 'count' => $notstarted, 'label' => get_string('notyetstarted', 'completion')],
        ] as $segment) {
            $segment['share'] = $total ? round($segment['count'] / $total * 100, 1) : 0;
            $segment['hascount'] = $segment['count'] > 0;
            $segments[] = $segment;
        }
        return ['total' => $total, 'segments' => $segments];
    }

    /**
     * The user's most recently completed activities that they can still see.
     *
     * @return array
     */
    protected function recent_completions(): array {
        global $DB;

        $records = $DB->get_records_sql(
            "SELECT cmc.id, cmc.coursemoduleid, cmc.timemodified, cm.course
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE cmc.userid = :userid AND cmc.completionstate > 0
           ORDER BY cmc.timemodified DESC",
            ['userid' => $this->user->id], 0, 20
        );

        $items = [];
        foreach ($records as $record) {
            try {
                $cm = get_fast_modinfo($record->course, $this->user->id)->get_cm($record->coursemoduleid);
            } catch (\moodle_exception $e) {
                continue;
            }
            if (!$cm->uservisible) {
                continue;
            }
            $items[] = [
                'name' => $cm->get_formatted_name(),
                'url' => $cm->url ? $cm->url->out(false) : null,
                'course' => format_string($cm->get_course()->fullname, true,
                    ['context' => \context_course::instance($cm->course)]),
                'icon' => $cm->get_icon_url()->out(false),
                'modname' => $cm->get_module_type_name(),
                'when' => userdate($record->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
            ];
            if (count($items) === 5) {
                break;
            }
        }
        return $items;
    }

    /**
     * How many activities the user has completed in total.
     *
     * @return int
     */
    protected function completed_activity_count(): int {
        global $DB;
        return $DB->count_records_select('course_modules_completion',
            'userid = :userid AND completionstate > 0', ['userid' => $this->user->id]);
    }
}
