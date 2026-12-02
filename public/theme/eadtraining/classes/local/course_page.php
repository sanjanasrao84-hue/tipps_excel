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

namespace theme_eadtraining\local;

use moodle_page;

/**
 * Pages inside a course, where the course index takes the place of the site side bar.
 *
 * On these pages the side bar (templates/navbar.mustache) starts closed, and on the course's own page
 * the course index drawer starts open (layout/drawers.php).
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_page {
    /**
     * Whether the page is the course page or a page inside the course (an activity, for example).
     *
     * @param moodle_page $page
     * @return bool
     */
    public static function in_course(moodle_page $page): bool {
        return !empty($page->course->id) && $page->course->id != SITEID
            && in_array($page->pagelayout, ['course', 'incourse'], true);
    }

    /**
     * Whether the page is the course's own page (course/view.php), where the user opens the course.
     *
     * @param moodle_page $page
     * @return bool
     */
    public static function is_course_view(moodle_page $page): bool {
        return self::in_course($page) && str_starts_with($page->pagetype, 'course-view-');
    }
}
