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

use cm_info;
use completion_info;
use context_course;
use moodle_page;
use renderer_base;
use stdClass;

/**
 * Progress bar and "Continue" button at the top of a course page (course/view.php), for learners.
 *
 * Read only: it looks at activity completion and the user's recently opened activities, and changes nothing.
 * Shown by core_renderer::course_content_header().
 *
 * @package   theme_eadtraining
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_progress {

    /**
     * HTML of the bar, or '' where it does not belong (not a course page, editing, not enrolled, nothing to show).
     *
     * @param moodle_page $page
     * @param renderer_base $output
     * @return string
     */
    public static function render(moodle_page $page, renderer_base $output): string {
        global $USER;

        $course = $page->course;
        if (empty($course->id) || $course->id == SITEID || strpos((string) $page->pagetype, 'course-view-') !== 0
                || $page->user_is_editing() || !isloggedin() || isguestuser()) {
            return '';
        }
        $context = context_course::instance($course->id);
        // Learners only: teachers and managers (who can edit the course) have nothing to complete here.
        if (!is_enrolled($context, $USER, '', true) || has_capability('moodle/course:update', $context)) {
            return '';
        }

        try {
            $data = self::export($course, (int) $USER->id);
        } catch (\Throwable $e) {
            // Never break the course page for a progress bar.
            debugging('theme_eadtraining course progress: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return '';
        }
        return $data ? $output->render_from_template('theme_eadtraining/course_progress', $data) : '';
    }

    /**
     * Template context: progress (when completion is tracked) and the activity to continue with.
     *
     * @param stdClass $course
     * @param int $userid
     * @return array|null Null when there is nothing to show.
     */
    public static function export(stdClass $course, int $userid): ?array {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $modinfo = get_fast_modinfo($course, $userid);
        $completion = new completion_info($course);
        $tracked = $completion->is_enabled();

        // Activities the learner can open, in course order.
        $cms = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            if (!$section->uservisible) {
                continue;
            }
            foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
                $cm = $modinfo->get_cm($cmid);
                if ($cm->uservisible && !$cm->deletioninprogress) {
                    $cms[] = $cm;
                }
            }
        }

        $total = $done = 0;
        $next = null;
        if ($tracked) {
            foreach ($cms as $cm) {
                if ($completion->is_enabled($cm) == COMPLETION_TRACKING_NONE) {
                    continue;
                }
                $total++;
                $state = $completion->get_data($cm, true, $userid)->completionstate;
                if (in_array($state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true)) {
                    $done++;
                } else if (!$next && $cm->url) {
                    $next = $cm; // The first activity still to do.
                }
            }
        }

        // Without completion to go by: the activity of this course the learner opened last.
        $resumed = false;
        if (!$next) {
            $next = self::last_opened($course, $modinfo, $userid);
            $resumed = (bool) $next;
        }

        if (!$total && !$next) {
            return null;
        }
        $percent = $total ? (int) floor($done * 100 / $total) : 0;
        $complete = $total && $done === $total;

        return [
            'hasprogress' => $total > 0,
            'percent' => $percent,
            'done' => $done,
            'total' => $total,
            'complete' => $complete,
            'next' => $next ? self::export_cm($next) : null,
            'resumed' => $resumed,
            'started' => $done > 0 || $resumed,
        ];
    }

    /**
     * The activity of this course the user opened most recently (block_recentlyaccesseditems' log), if still open to them.
     *
     * @param stdClass $course
     * @param \course_modinfo $modinfo
     * @param int $userid
     * @return cm_info|null
     */
    protected static function last_opened(stdClass $course, \course_modinfo $modinfo, int $userid): ?cm_info {
        global $DB;
        if (!$DB->get_manager()->table_exists('block_recentlyaccesseditems')) {
            return null;
        }
        $items = $DB->get_records('block_recentlyaccesseditems', ['userid' => $userid, 'courseid' => $course->id],
            'timeaccess DESC, id DESC', 'id, cmid', 0, 5);
        foreach ($items as $item) {
            $cms = $modinfo->get_cms();
            if (isset($cms[$item->cmid]) && $cms[$item->cmid]->uservisible && $cms[$item->cmid]->url) {
                return $cms[$item->cmid];
            }
        }
        return null;
    }

    /**
     * Name, type, icon and link of an activity.
     *
     * @param cm_info $cm
     * @return array
     */
    protected static function export_cm(cm_info $cm): array {
        return [
            'name' => $cm->get_formatted_name(),
            'modname' => get_string('modulename', $cm->modname),
            'iconurl' => $cm->get_icon_url()->out(false),
            'url' => $cm->url->out(false),
        ];
    }
}
