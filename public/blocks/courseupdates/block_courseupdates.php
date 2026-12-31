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

/**
 * Latest course updates block.
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_courseupdates\local\feed;
use block_courseupdates\output\widget;

/**
 * The latest updates of the user's courses (on the Dashboard), or of the course it is in (on a course page).
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_courseupdates extends block_base {

    /** @var int Updates shown when the block is not configured. */
    const DEFAULT_ITEMS = 5;

    /**
     * Init.
     */
    public function init() {
        $this->title = get_string('latestupdates', 'block_courseupdates');
    }

    /**
     * Where the block can be added.
     *
     * @return array
     */
    public function applicable_formats() {
        return ['my' => true, 'course-view' => true, 'all' => false];
    }

    /**
     * Site settings.
     *
     * @return bool
     */
    public function has_config() {
        return true;
    }

    /**
     * Instance settings (number of updates).
     *
     * @return bool
     */
    public function instance_allow_config() {
        return true;
    }

    /**
     * Content.
     *
     * @return stdClass
     */
    public function get_content() {
        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = (object) ['text' => '', 'footer' => ''];
        if (!isloggedin() || isguestuser()) {
            return $this->content;
        }
        $limit = (int) ($this->config->items ?? self::DEFAULT_ITEMS) ?: self::DEFAULT_ITEMS;
        $course = $this->page->course;
        $incourse = $course && $course->id != SITEID && $this->page->context->contextlevel != CONTEXT_USER;
        if ($incourse && !feed::can_view_course($course)) {
            return $this->content;
        }
        // Only for people who are in a course, and administrators (local_editorial, when installed).
        $system = '\\local_editorial\\system_updates';
        if (!$incourse && class_exists($system) && !$system::can_see()) {
            return $this->content;
        }
        $output = $this->page->get_renderer('core');
        $courseid = $incourse ? (int) $course->id : 0;
        $this->content->text = widget::render($output, $limit, $courseid)
            . widget::render_participants($output, $courseid, widget::PARTICIPANT_COURSES, !$incourse);
        return $this->content;
    }
}
