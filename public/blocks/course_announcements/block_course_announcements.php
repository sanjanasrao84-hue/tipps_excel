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
 * Course announcements block.
 *
 * @package    block_course_announcements
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_course_announcements\output\widget;

/**
 * Shows the latest announcements of all the courses the user is enrolled in.
 *
 * @package    block_course_announcements
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_course_announcements extends block_base {

    /** @var int Announcements shown when the block is not configured. */
    const DEFAULT_ITEMS = 5;

    /**
     * Init.
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_course_announcements');
    }

    /**
     * Where the block can be added.
     *
     * @return array
     */
    public function applicable_formats() {
        return ['my' => true, 'site-index' => true, 'all' => false];
    }

    /**
     * The block has instance settings (number of announcements).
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
        // Only for people who are in a course, and administrators (local_editorial, when installed).
        $system = '\\local_editorial\\system_updates';
        if (class_exists($system) && !$system::can_see()) {
            return $this->content;
        }

        $limit = (int) ($this->config->items ?? self::DEFAULT_ITEMS) ?: self::DEFAULT_ITEMS;
        $this->content->text = widget::render($this->page->get_renderer('core'), $limit);
        return $this->content;
    }
}
