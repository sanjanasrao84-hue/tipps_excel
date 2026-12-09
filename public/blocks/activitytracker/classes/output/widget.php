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

namespace block_activitytracker\output;

use renderer_base;

/**
 * The tracker widget: used by the block, and by theme_eadtraining on its Dashboard. It renders a loading state;
 * its JS (block_activitytracker/tracker) loads the stats through the web service and renders them.
 *
 * @package    block_activitytracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class widget {

    /**
     * Widget HTML.
     *
     * @param renderer_base $output
     * @param int $courseid One course (the block on a course page), or 0 for all the user's courses.
     * @param string $aftercontinue HTML shown in "My activity" right after "Continue where you left off" (a card:
     *     theme_eadtraining hands its Latest updates card here). Rendered with the page, then moved into place by
     *     the JS once the stats are shown, so its own JS keeps working.
     * @return string
     */
    public static function render(renderer_base $output, int $courseid = 0, string $aftercontinue = ''): string {
        global $PAGE;

        $uniqid = \html_writer::random_id('bat');
        $PAGE->requires->js_call_amd('block_activitytracker/tracker', 'init', ['#' . $uniqid]);
        return $output->render_from_template('block_activitytracker/widget', [
            'uniqid' => $uniqid,
            'courseid' => $courseid,
            'incourse' => $courseid > 0,
            'aftercontinue' => $aftercontinue,
        ]);
    }
}
