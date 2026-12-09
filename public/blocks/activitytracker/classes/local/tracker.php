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

use moodle_url;

/**
 * The tracker's data for the session user: the views they may see, each with its stats, cached for a few minutes.
 *
 * Views, in tab order:
 *  - learner: their own activity, in the courses they are enrolled in;
 *  - teacher: their students' activity, in the course they teach (course pages only: on the Dashboard,
 *    theme_eadtraining shows it in "Courses you teach");
 *  - overview: everyone's activity, in the courses they manage.
 * A teacher's tracker opens on "My students", everyone else's on the first view they have.
 *
 * To add a stat: compute it in the view's class (learner, teacher or overview), add it to its export(), to the
 * return structure in external\get_stats and to the view's template.
 *
 * @package    block_activitytracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tracker {

    /** @var string[] Views, in tab order. */
    const VIEWS = ['learner', 'teacher', 'overview'];

    /**
     * The data, from the cache when it is fresh.
     *
     * @param int $courseid The course the block is in, or 0 for all the user's courses.
     * @return array
     */
    public static function get(int $courseid = 0): array {
        global $USER;

        $cache = \cache::make('block_activitytracker', 'stats');
        $key = 'u' . (int) $USER->id . '_c' . $courseid . '_' . preg_replace('/[^a-zA-Z0-9]/', '', current_language());
        $data = $cache->get($key);
        if ($data === false) {
            $data = self::build($courseid);
            $cache->set($key, $data);
        }
        return $data;
    }

    /**
     * Computes the data.
     *
     * @param int $courseid
     * @return array
     */
    public static function build(int $courseid = 0): array {
        global $PAGE, $USER;

        $userid = (int) $USER->id;
        $period = new period(\core_date::get_user_timezone_object());
        $enrolled = scope::learner_courses();
        $learnercourses = $courseid ? array_intersect_key($enrolled, [$courseid => true]) : $enrolled;

        $views = [];
        if ($learnercourses) {
            $views['learner'] = (new learner($USER, $learnercourses, $courseid, $period, $PAGE->get_renderer('core')))
                ->export();
        }
        // "My students" only on a course page: on the Dashboard each course's student figures are in "Courses you
        // teach" (theme_eadtraining, through teacher::for_courses()).
        $taught = $courseid ? scope::taught_course_ids($userid, $learnercourses) : [];
        if ($taught) {
            $views['teacher'] = (new teacher(array_intersect_key($learnercourses, array_flip($taught)), $period))
                ->export();
        }
        $managed = scope::overview_course_ids($userid, $courseid);
        if ($managed === null || $managed) {
            $views['overview'] = (new overview($managed, $period))->export();
        }

        $default = isset($views['teacher']) ? 'teacher' : (array_key_first($views) ?? '');
        $tabs = [];
        foreach (self::VIEWS as $view) {
            if (isset($views[$view])) {
                $views[$view]['active'] = $view === $default;
                $tabs[] = [
                    'key' => $view,
                    'label' => get_string('tab_' . $view, 'block_activitytracker'),
                    'active' => $view === $default,
                ];
            }
        }

        return $views + [
            'courseid' => $courseid,
            'incourse' => $courseid > 0,
            'hasany' => !empty($views),
            'tabs' => $tabs,
            'showtabs' => count($tabs) > 1,
            'generated' => $period->now,
            'browseurl' => (new moodle_url('/course/index.php'))->out(false),
            'canbrowse' => !$courseid,
        ];
    }
}
