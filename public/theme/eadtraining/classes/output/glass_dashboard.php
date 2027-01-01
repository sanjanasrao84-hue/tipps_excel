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

    /**
     * @var bool Whether teachers see the "Courses you teach" list (with each course's last viewed content and student
     *     figures). Switched off for the time being: set to true to bring it back.
     */
    const SHOW_TEACH_LIST = false;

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
        global $CFG;
        $data = [
            'firstname' => format_string($this->user->firstname),
            'greeting' => $this->greeting(),
            // All three, so the page can pick by the clock of the user's own device (the template's JS): the Moodle
            // timezone is often the server's (XAMPP: Europe/Berlin), which said "Good morning" in an Indian afternoon.
            'greetings' => [
                'morning' => get_string('gd_morning', 'theme_eadtraining', format_string($this->user->firstname)),
                'afternoon' => get_string('gd_afternoon', 'theme_eadtraining', format_string($this->user->firstname)),
                'evening' => get_string('gd_evening', 'theme_eadtraining', format_string($this->user->firstname)),
            ],
            // Learning tips, one per line; the template's JS shows one at random for the time of day, or any time.
            'tips' => [
                'morning' => get_string('gd_tips_morning', 'theme_eadtraining'),
                'afternoon' => get_string('gd_tips_afternoon', 'theme_eadtraining'),
                'evening' => get_string('gd_tips_evening', 'theme_eadtraining'),
                'anytime' => get_string('gd_tips_anytime', 'theme_eadtraining'),
            ],
        ];
        // Faculty (Course creator) get "Add a new course" on the Dashboard instead of hunting for it in the
        // Courses page's "More" menu. Same link core uses there (course/classes/output/category_action_bar.php).
        if (has_capability('moodle/course:create', \context_system::instance(), $this->user)) {
            $data['createcourseurl'] = (new \moodle_url('/course/edit.php',
                ['category' => $CFG->defaultrequestcategory, 'returnto' => 'topcat']))->out(false);
        }
        // Latest updates first: with the activity tracker it goes inside it, after "Continue where you left off".
        $data += $this->updates($output);
        $data += $this->tracker($output, $data['updateshtml'] ?? '', $data['participantshtml'] ?? '');
        $data['updatesintracker'] = !empty($data['trackerhtml']) && !empty($data['showupdates']);
        // Someone who teaches sees the courses they teach, not a learner overview (see local\teaching).
        if (\theme_eadtraining\local\teaching::is_teacher((int) $this->user->id)) {
            $data['teacher'] = $this->teacher_overview($output);
        } else if (!empty($data['trackerhtml']) && empty($data['createcourseurl'])) {
            // Students: the activity tracker replaces the whole learner overview (greeting, progress, charts,
            // recent completions); only the tracker and the feeds are shown. Faculty and admins keep the overview,
            // with its "Add a new course" button.
            $data['learner'] = ['trackeronly' => true];
        } else {
            $data['learner'] = $this->learner_overview($output);
        }
        $data += $this->announcements($output);
        // The feeds row: Announcements, and Latest updates unless it is in the tracker. Side by side when both are
        // there, else full width.
        $updatesinrow = !empty($data['showupdates']) && !$data['updatesintracker'];
        // Learners (students, faculty, admins): Announcements comes before the activity tracker and every statistic,
        // full width: first card for students (they have no greeting card), right after the greeting for the others.
        // Whatever the role and whether block_activitytracker is installed, so every site shows the same order.
        $data['annfirst'] = !empty($data['learner']) && !empty($data['showannouncements']);
        $annsinrow = !empty($data['showannouncements']) && !$data['annfirst'];
        $data['showfeeds'] = $annsinrow || $updatesinrow;
        $data['feedsfull'] = !($annsinrow && $updatesinrow);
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
        // The section and content the teacher last viewed in each course, from block_activitytracker.
        // And its students' activity this week (the tracker's "My students" figures), where the teacher may see it.
        // Not computed while the list is switched off.
        $tracker = self::SHOW_TEACH_LIST && class_exists('\block_activitytracker\local\lastviewed')
            && get_config('block_activitytracker', 'version');
        $lastviewed = $tracker
            ? \block_activitytracker\local\lastviewed::for_courses((int) $this->user->id, array_keys($records))
            : [];
        $studentstats = $tracker
            ? \block_activitytracker\local\teacher::for_courses((int) $this->user->id, array_keys($records))
            : [];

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
                'lastviewed' => $lastviewed[$course->id] ?? null,
                'studentstats' => $studentstats[$course->id] ?? null,
            ];
        }
        return [
            'coursecount' => count($courses),
            'studentcount' => $totalstudents,
            'courses' => $courses,
            'showteachlist' => self::SHOW_TEACH_LIST,
        ];
    }

    /**
     * The activity tracker of block_activitytracker (it loads the user's stats through its web service, for the
     * courses they are enrolled in, teach or manage). It has its own "Continue where you left off", so the
     * overview's is left out when it is shown. Nothing when that plugin is not installed.
     *
     * @param renderer_base $output
     * @param string $updateshtml The Latest updates widget: the tracker shows it as a card after "Continue where
     *     you left off".
     * @param string $participantshtml The New participants section, under that card.
     * @return array
     */
    protected function tracker(renderer_base $output, string $updateshtml = '', string $participantshtml = ''): array {
        $widget = '\block_activitytracker\output\widget';
        if (!class_exists($widget) || !get_config('block_activitytracker', 'version')) {
            return [];
        }
        $aftercontinue = $updateshtml === '' ? ''
            : $output->render_from_template('theme_eadtraining/gd_updates_card',
                ['updateshtml' => $updateshtml, 'participantshtml' => $participantshtml]);
        return ['trackerhtml' => $widget::render($output, 0, $aftercontinue)];
    }

    /** @var int Announcements shown on the Dashboard; the rest are on the "View all" page. */
    const ANNOUNCEMENTS = 5;

    /**
     * The announcements widget of block_course_announcements (it loads them through its web service, which checks
     * course membership on the server). Nothing when that plugin is not installed, or for someone whose only course is Feeds.
     *
     * @param renderer_base $output
     * @return array
     */
    protected function announcements(renderer_base $output): array {
        $widget = '\block_course_announcements\output\widget';
        if (!class_exists($widget) || !\theme_eadtraining\local\home_feed::sees_updates()) {
            return [];
        }
        return [
            'showannouncements' => true,
            'announcementshtml' => $widget::render($output, self::ANNOUNCEMENTS),
        ];
    }

    /** @var int Updates shown on the Dashboard; the rest are on the "View all" page. */
    const UPDATES = 5;

    /**
     * The latest updates widget of block_courseupdates (it loads them through its web service, which checks what
     * the user may see on the server). Nothing when that plugin is not installed, or for someone whose only course is Feeds.
     *
     * @param renderer_base $output
     * @return array
     */
    protected function updates(renderer_base $output): array {
        $widget = '\block_courseupdates\output\widget';
        if (!class_exists($widget) || !get_config('block_courseupdates', 'version')
                || !\theme_eadtraining\local\home_feed::sees_updates()) {
            return [];
        }
        return [
            'showupdates' => true,
            'updateshtml' => $widget::render($output, self::UPDATES),
            // Who joined their courses, for admins and faculty ('' for the others).
            'participantshtml' => $widget::render_participants($output),
        ];
    }

    /**
     * The user's own progress, activity and course status.
     *
     * @return array
     */
    protected function learner_overview(renderer_base $output): array {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $courses = [];
        $completed = $inprogress = $notstarted = 0;
        $enrolled = enrol_get_my_courses(['enablecompletion'], 'fullname ASC');
        $progress = [];
        $completedids = [];
        foreach ($enrolled as $course) {
            $percent = progress::get_course_progress_percentage($course, $this->user->id);
            $progress[$course->id] = $percent === null ? null : (int) floor($percent);
            if ($percent !== null && $percent >= 100) {
                $completedids[] = (int) $course->id;
            }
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
            'continue' => $this->continue_card($output, $enrolled, $progress),
            'celebrate' => $this->celebrate($enrolled, $completedids),
            'hasenrolments' => !empty($enrolled),
            'browseurl' => (new \moodle_url('/course/index.php'))->out(false),
        ];
    }

    /** @var string User preference: comma-separated ids of the completed courses already celebrated. */
    const PREF_CELEBRATED = 'theme_eadtraining_celebrated';

    /**
     * "Good morning, Sam", by the hour in the user's Moodle timezone. Only shown until the page's JS replaces it with
     * the greeting for the hour on the user's own device (templates/glass_dashboard.mustache).
     *
     * @return string
     */
    protected function greeting(): string {
        $hour = (int) (new \DateTime('now', \core_date::get_user_timezone_object()))->format('G');
        $key = $hour < 12 ? 'gd_morning' : ($hour < 18 ? 'gd_afternoon' : 'gd_evening');
        return get_string($key, 'theme_eadtraining', format_string($this->user->firstname));
    }

    /**
     * One completed course not celebrated yet. It is then remembered, so each completion is celebrated once.
     *
     * @param array $courses Enrolled courses, by id.
     * @param int[] $completed Ids of the completed courses.
     * @return array|null
     */
    protected function celebrate(array $courses, array $completed): ?array {
        if (\core\session\manager::is_loggedinas()) {
            return null;
        }
        $seen = array_map('intval', array_filter(explode(',',
            (string) get_user_preferences(self::PREF_CELEBRATED, '', $this->user))));
        $new = array_values(array_diff($completed, $seen));
        if (!$new) {
            return null;
        }
        $course = $courses[$new[0]];
        $seen[] = (int) $course->id;
        set_user_preference(self::PREF_CELEBRATED, implode(',', array_unique($seen)), $this->user);
        return [
            'text' => get_string('gd_celebrate', 'theme_eadtraining',
                format_string($course->fullname, true, ['context' => \context_course::instance($course->id)])),
            'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
        ];
    }

    /**
     * "Continue where you left off": the last opened activity, else the last opened course, else the first course.
     *
     * @param renderer_base $output
     * @param array $courses Enrolled courses, by id.
     * @param array $progress Progress by course id (null when completion is not tracked).
     * @return array|null
     */
    protected function continue_card(renderer_base $output, array $courses, array $progress): ?array {
        global $CFG, $DB;

        $course = null;
        $activity = null;
        $url = null;

        // The newest rows of block_recentlyaccesseditems' log, read directly: its helper loads every row and the
        // course of each just to return one. The first one the user can still open wins.
        $recentitems = $DB->get_manager()->table_exists('block_recentlyaccesseditems')
            ? $DB->get_records('block_recentlyaccesseditems', ['userid' => $this->user->id], 'timeaccess DESC, id DESC',
                'id, courseid, cmid', 0, 5)
            : [];
        foreach ($recentitems as $item) {
            try {
                $modinfo = get_fast_modinfo($item->courseid, $this->user->id);
                $cm = $modinfo->get_cm($item->cmid);
            } catch (\moodle_exception $e) {
                continue; // The course or activity was deleted since.
            }
            if (!$cm->uservisible || !$cm->url || !can_access_course($modinfo->get_course(), $this->user, '', true)) {
                continue;
            }
            $course = $modinfo->get_course();
            $activity = [
                'name' => $cm->get_formatted_name(),
                'modname' => get_string('modulename', $cm->modname),
                'iconurl' => $cm->get_icon_url()->out(false),
            ];
            $url = $cm->url;
            break;
        }

        $fresh = false;
        if (!$course) {
            require_once($CFG->dirroot . '/course/lib.php');
            $recent = course_get_recent_courses($this->user->id, 1);
            $course = reset($recent) ?: null;
        }
        if (!$course && $courses) {
            // Enrolled but never opened a course: offer the first one as a place to start.
            $course = reset($courses);
            $fresh = true;
        }
        if (!$course) {
            return null;
        }
        $url = $url ?? new \moodle_url('/course/view.php', ['id' => $course->id]);

        $percent = array_key_exists($course->id, $progress)
            ? $progress[$course->id]
            : progress::get_course_progress_percentage($course, $this->user->id);
        $percent = $percent === null ? null : (int) floor($percent);
        $image = \core_course\external\course_summary_exporter::get_course_image($course)
            ?: $output->get_generated_image_for_id($course->id);

        return [
            'url' => $url->out(false),
            'coursename' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
            'activity' => $activity,
            'image' => $image,
            'fresh' => $fresh,
            'hasprogress' => $percent !== null,
            'progress' => $percent ?? 0,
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
