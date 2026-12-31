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
 * All the announcements of the user's courses.
 *
 * @package    block_course_announcements
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use block_course_announcements\local\announcements;

$page = optional_param('page', 0, PARAM_INT);
$perpage = 20;

require_login(null, false);
if (isguestuser()) {
    redirect(get_login_url());
}
// Only for people who are in a course, and administrators (local_editorial, when installed).
$system = '\\local_editorial\\system_updates';
if (class_exists($system) && !$system::can_see()) {
    redirect(new moodle_url('/', ['redirect' => 0]), get_string('systemupdates_closed', 'local_editorial'), null,
        \core\output\notification::NOTIFY_INFO);
}

$url = new moodle_url('/blocks/course_announcements/all.php');
$PAGE->set_url($url, $page ? ['page' => $page] : []);
$PAGE->set_context(context_user::instance($USER->id));
$PAGE->set_pagelayout('standard');
$title = get_string('allannouncements', 'block_course_announcements');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->navbar->add(get_string('myhome'), new moodle_url('/my/'));
$PAGE->navbar->add($title);

// One query for this page and one for the total (see announcements::fetch()).
$result = announcements::fetch($perpage, max(0, $page) * $perpage);
$PAGE->requires->js_call_amd('block_course_announcements/announcements', 'humanizeDates', ['#bca-all']);

echo $OUTPUT->header();
echo html_writer::start_div('block-course-announcements bca-page', ['id' => 'bca-all']);
echo $OUTPUT->render_from_template('block_course_announcements/items', [
    'announcements' => $result['items'],
    'hasitems' => !empty($result['items']),
]);
echo html_writer::end_div();
echo $OUTPUT->paging_bar($result['total'], $page, $perpage, $url);
echo $OUTPUT->footer();
