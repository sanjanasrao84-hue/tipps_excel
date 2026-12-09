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
 * "My students": the activity of the students in the courses a teacher teaches.
 *
 * Students are the users with a Student-archetype role in the course and an active enrolment. Counts only: no
 * student is named, so the summary shows nothing the teacher cannot already see on the participants page.
 *
 * @package    block_activitytracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teacher {

    /** @var int Days without activity after which a student counts as inactive. */
    const INACTIVE_DAYS = 7;

    /** @var \stdClass[] Courses taught, by id. */
    protected array $courses;

    /** @var period */
    protected period $period;

    /**
     * Constructor.
     *
     * @param \stdClass[] $courses
     * @param period $period
     */
    public function __construct(array $courses, period $period) {
        $this->courses = $courses;
        $this->period = $period;
    }

    /**
     * Each course's student figures, for theme_eadtraining's "Courses you teach" on the Dashboard: only the courses
     * the user may see them for (scope::taught_course_ids()). Cached for a few minutes, like the tracker.
     *
     * @param int $userid
     * @param int[] $courseids The courses listed.
     * @return array Course id => the course's row (see course_row()).
     */
    public static function for_courses(int $userid, array $courseids): array {
        $cache = \cache::make('block_activitytracker', 'stats');
        $key = 'teach_u' . $userid . '_' . preg_replace('/[^a-zA-Z0-9]/', '', current_language());
        $rows = $cache->get($key);
        if ($rows === false) {
            $enrolled = array_intersect_key(scope::learner_courses(), array_flip($courseids));
            $taught = scope::taught_course_ids($userid, $enrolled);
            $teacher = new self(array_intersect_key($enrolled, array_flip($taught)),
                new period(\core_date::get_user_timezone_object()));
            $rows = $teacher->rows();
            $cache->set($key, $rows);
        }
        return array_intersect_key($rows, array_flip($courseids));
    }

    /**
     * Everything the "My students" view shows.
     *
     * @return array
     */
    public function export(): array {
        $rows = $this->rows();
        $totals = ['students' => 0, 'active' => 0, 'inactive' => 0, 'completions' => 0];
        foreach ($rows as $row) {
            foreach (array_keys($totals) as $key) {
                $totals[$key] += $row[$key];
            }
        }
        $totals['activepercent'] = $totals['students'] ? (int) round($totals['active'] / $totals['students'] * 100) : 0;
        return [
            'courses' => array_values($rows),
            'hascourses' => !empty($rows),
            'totals' => $totals,
            'inactivedays' => self::INACTIVE_DAYS,
        ];
    }

    /**
     * Each course's figures.
     *
     * @return array Course id => row.
     */
    protected function rows(): array {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $studentroles = array_keys(get_archetype_roles('student'));
        $rows = [];
        foreach ($this->courses as $course) {
            $rows[(int) $course->id] = $this->course_row($course, $studentroles);
        }
        return $rows;
    }

    /**
     * One course's figures.
     *
     * @param \stdClass $course
     * @param int[] $studentroles
     * @return array
     */
    protected function course_row(\stdClass $course, array $studentroles): array {
        global $DB;

        $context = context_course::instance($course->id);
        $row = [
            'name' => format_string($course->fullname, true, ['context' => $context]),
            'url' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
            'participantsurl' => (new moodle_url('/user/index.php', ['id' => $course->id]))->out(false),
            'progressurl' => '',
            'hasprogressurl' => false,
            'students' => 0, 'active' => 0, 'inactive' => 0, 'completions' => 0, 'coursecompleted' => 0,
            'activepercent' => 0,
            'inactivedays' => self::INACTIVE_DAYS,
        ];
        if (!empty($course->enablecompletion) && has_capability('report/progress:view', $context)) {
            $row['progressurl'] = (new moodle_url('/report/progress/index.php', ['course' => $course->id]))->out(false);
            $row['hasprogressurl'] = true;
        }
        if (!$studentroles) {
            return $row;
        }

        // The course's students: a Student-archetype role here and an active enrolment.
        [$enrolledsql, $enrolledparams] = get_enrolled_sql($context, '', 0, true);
        [$rolesql, $roleparams] = $DB->get_in_or_equal($studentroles, SQL_PARAMS_NAMED, 'srole');
        $students = "SELECT ra.userid
                       FROM {role_assignments} ra
                       JOIN ($enrolledsql) je ON je.id = ra.userid
                      WHERE ra.contextid = :ctxid AND ra.roleid $rolesql";
        $studentparams = $enrolledparams + $roleparams + ['ctxid' => $context->id];

        $row['students'] = (int) $DB->count_records_sql(
            "SELECT COUNT(DISTINCT s.userid) FROM ($students) s", $studentparams);
        if (!$row['students']) {
            return $row;
        }

        $active = fn(int $since) => (int) $DB->count_records_sql(
            "SELECT COUNT(DISTINCT l.userid)
               FROM {logstore_standard_log} l
              WHERE l.courseid = :courseid AND l.timecreated >= :since AND l.realuserid IS NULL
                    AND l.userid IN ($students)",
            $studentparams + ['courseid' => $course->id, 'since' => $since]);
        $row['active'] = $active($this->period->weekstart);
        $row['inactive'] = $row['students'] - $active($this->period->now - self::INACTIVE_DAYS * DAYSECS);
        $row['activepercent'] = (int) round($row['active'] / $row['students'] * 100);

        [$statesql, $stateparams] = $DB->get_in_or_equal([COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS],
            SQL_PARAMS_NAMED, 'state');
        $row['completions'] = (int) $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE cm.course = :courseid AND cmc.completionstate $statesql AND cmc.timemodified >= :since
                    AND cmc.userid IN ($students)",
            $studentparams + $stateparams + ['courseid' => $course->id, 'since' => $this->period->weekstart]);
        $row['coursecompleted'] = (int) $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {course_completions} cc
              WHERE cc.course = :courseid AND cc.timecompleted IS NOT NULL AND cc.userid IN ($students)",
            $studentparams + ['courseid' => $course->id]);
        return $row;
    }
}
