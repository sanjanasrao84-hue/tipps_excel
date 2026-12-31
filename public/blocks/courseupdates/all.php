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
 * All the latest updates of the user's courses (or of one course), with a course filter and "Load more".
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use block_courseupdates\local\feed;
use block_courseupdates\output\widget;

$courseid = optional_param('courseid', 0, PARAM_INT);

$url = new moodle_url('/blocks/courseupdates/all.php', $courseid ? ['courseid' => $courseid] : []);
$PAGE->set_url($url);

if ($courseid) {
    $course = get_course($courseid);
    require_login($course);
    if (!feed::can_view_course($course)) {
        throw new required_capability_exception(context_course::instance($course->id), 'moodle/course:view', 'nopermissions', '');
    }
    $PAGE->set_pagelayout('incourse');
    $PAGE->navbar->add(get_string('latestupdates', 'block_courseupdates'), $url);
} else {
    require_login();
    if (isguestuser()) {
        throw new require_login_exception('Guests cannot see course updates');
    }
    $PAGE->set_context(context_user::instance($USER->id));
    $PAGE->set_pagelayout('standard');
    $PAGE->navbar->add(get_string('myhome'), new moodle_url('/my/'));
    $PAGE->navbar->add(get_string('latestupdates', 'block_courseupdates'), $url);
}

// Only for people who are in a course, and administrators (local_editorial, when installed).
$system = '\\local_editorial\\system_updates';
if (!$courseid && class_exists($system) && !$system::can_see()) {
    redirect(new moodle_url('/', ['redirect' => 0]), get_string('systemupdates_closed', 'local_editorial'), null,
        \core\output\notification::NOTIFY_INFO);
}

$title = get_string('latestupdates', 'block_courseupdates');
$PAGE->set_title($title);
$PAGE->set_heading($courseid ? format_string($PAGE->course->fullname, true, ['context' => $PAGE->context]) : $title);

echo $OUTPUT->header();
if ($courseid) {
    echo $OUTPUT->heading($title);
}
echo widget::render($OUTPUT, 20, $courseid, true);
echo widget::render_participants($OUTPUT, $courseid, 0);
echo $OUTPUT->footer();
