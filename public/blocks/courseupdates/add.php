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
 * "Add announcement" and "Add update" of the course page while editing: opens the form for a new post in the
 * course's Announcements forum or in its Updates forum, which is created the first time.
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use block_courseupdates\local\poster;

$courseid = required_param('courseid', PARAM_INT);
$type = required_param('type', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course);
require_sesskey();
$PAGE->set_url('/blocks/courseupdates/add.php', ['courseid' => $courseid, 'type' => $type]);

poster::require_can_add($type, context_course::instance($course->id));
redirect(new moodle_url('/mod/forum/post.php', ['forum' => poster::forum_id($type, $course)]));
