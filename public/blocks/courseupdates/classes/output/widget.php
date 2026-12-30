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

namespace block_courseupdates\output;

use block_courseupdates\local\feed;
use block_courseupdates\local\participants;
use moodle_url;
use renderer_base;

/**
 * The updates widget: used by the block, and by theme_eadtraining on the Dashboard and at the top of course
 * pages. It renders a loading state; its JS (block_courseupdates/updates) loads the updates through the web
 * service.
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class widget {

    /**
     * Widget HTML.
     *
     * @param renderer_base $output
     * @param int $limit How many updates per page.
     * @param int $courseid One course (the course page variant), or 0 for all the user's courses.
     * @param bool $full The "View all" page: course filter for one course too, "Load more" instead of "View all".
     * @return string
     */
    public static function render(renderer_base $output, int $limit = 10, int $courseid = 0, bool $full = false,
            ?int $seen = null): string {
        global $PAGE;

        $uniqid = \html_writer::random_id('bcu');
        $PAGE->requires->js_call_amd('block_courseupdates/updates', 'init', ['#' . $uniqid]);
        $params = $courseid ? ['courseid' => $courseid] : [];
        // The View all page fills the course filter itself (all the user's courses with updates, one preselected);
        // the Dashboard widget's JS fills it on its first load.
        $options = [];
        if ($full) {
            foreach (feed::fetch(0, 1, 0, false, null, 'all')['courses'] as $course) {
                $options[] = $course + ['selected' => $course['id'] == $courseid];
            }
        }
        return $output->render_from_template('block_courseupdates/widget', [
            'uniqid' => $uniqid,
            'limit' => $limit,
            'seen' => $seen ?? -1,
            'courseid' => $full ? 0 : $courseid,
            'incourse' => $courseid > 0 && !$full,
            'place' => $full ? 'all' : ($courseid ? 'course' : 'dashboard'),
            'full' => $full,
            'filter' => !$courseid || $full,
            'options' => $options,
            'filled' => $full,
            'showfilter' => count($options) > 1,
            'placeholders' => array_fill(0, min(3, $limit), true),
            'viewallurl' => (new moodle_url('/blocks/courseupdates/all.php', $params))->out(false),
        ]);
    }

    /** @var int Courses in the New participants section; the View all page has the rest. */
    const PARTICIPANT_COURSES = 5;

    /**
     * The New participants section, shown under the updates: the courses people joined lately, each with a View button
     * that opens their names and details. '' for anyone who is not an admin or faculty of a course.
     *
     * @param renderer_base $output
     * @param int $courseid One course, or 0 for all the user's courses.
     * @param int $max Courses listed, at most (0: all).
     * @param bool $showempty Say so when nobody joined, instead of showing nothing.
     * @return string
     */
    public static function render_participants(renderer_base $output, int $courseid = 0,
            int $max = self::PARTICIPANT_COURSES, bool $showempty = true): string {
        $data = participants::export($output, $courseid, $max);
        if (!$data || (!$data['hascourses'] && !$showempty)) {
            return '';
        }
        return $output->render_from_template('block_courseupdates/participants', $data);
    }

    /**
     * The section at the top of a course page, or '' when the user may not see the course's updates or the site
     * turned it off (block_courseupdates/coursepagetop).
     *
     * @param renderer_base $output
     * @param \stdClass $course
     * @return string
     */
    public static function render_course_section(renderer_base $output, \stdClass $course): string {
        if (!get_config('block_courseupdates', 'coursepagetop') || !feed::can_view_course($course)) {
            return '';
        }
        $limit = (int) get_config('block_courseupdates', 'courseitems') ?: 5;
        // What happened since the user's previous visit is unread on this visit (marked, counted on the icon).
        $seen = feed::mark_seen((int) $course->id);
        $unread = feed::count_unread((int) $course->id, $seen);
        return $output->render_from_template('block_courseupdates/course_section', [
            'widget' => self::render($output, $limit, (int) $course->id, false, $seen),
            'unreadcount' => $unread,
            'unreadlabel' => $unread ? get_string('unreadcount', 'block_courseupdates', $unread) : '',
        ]) . self::render_participants($output, (int) $course->id, 0, false);
    }
}
