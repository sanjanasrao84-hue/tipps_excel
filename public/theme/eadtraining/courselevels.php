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
 * Course levels: the admin defines the levels and chooses the level of each course. Two forms, saved on their own.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use theme_eadtraining\local\course_levels;

require_once(__DIR__ . "/../../config.php");
require_once("{$CFG->libdir}/adminlib.php");

admin_externalpage_setup("theme_eadtraining_courselevels");
$url = new moodle_url("/theme/eadtraining/courselevels.php");

if (($data = data_submitted()) && confirm_sesskey()) {
    if (isset($data->savelevels)) {
        $count = course_levels::save_levels((array) ($data->levels ?? []));
        $message = get_string("courselevels_saved", "theme_eadtraining", $count);
    } else {
        course_levels::save_courses((array) ($data->courses ?? []), (array) ($data->show ?? []));
        $message = get_string("courselevels_coursessaved", "theme_eadtraining");
    }
    redirect($url, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

$levels = course_levels::levels();
$chosen = course_levels::courses();
$hidden = course_levels::hidden();
$counts = array_count_values($chosen);
$limits = ["maxname" => course_levels::MAX_NAME, "maxtag" => course_levels::MAX_TAG, "maxtext" => course_levels::MAX_TEXT];

$courses = [];
foreach (core_course_category::top()->get_courses(["recursive" => true, "sort" => ["fullname" => 1]]) as $course) {
    $category = core_course_category::get($course->category, IGNORE_MISSING, true);
    $selected = $chosen[$course->id] ?? 0;
    $courses[] = [
        "id" => $course->id,
        "fullname" => format_string($course->fullname, true, ["context" => context_course::instance($course->id), "escape" => false]),
        "category" => $category ? $category->get_formatted_name() : "",
        "hiddencourse" => !$course->visible,
        "show" => !in_array((int) $course->id, $hidden, true),
        "options" => array_map(fn($level) => ["levelid" => $level["id"], "name" => $level["name"],
            "selected" => $level["id"] === $selected], $levels),
    ];
}

$rows = [];
foreach ($levels as $i => $level) {
    $rows[] = $level + $limits + ["index" => $i, "order" => $i + 1,
        "count" => get_string("courselevels_count", "theme_eadtraining", $counts[$level["id"]] ?? 0)];
}

$PAGE->set_url($url);
$PAGE->set_title(get_string("courselevels", "theme_eadtraining"));
$PAGE->set_heading(get_string("courselevels", "theme_eadtraining"));

echo $OUTPUT->header();
echo $OUTPUT->render_from_template("theme_eadtraining/courselevels", [
    "action" => $url->out(false),
    "sesskey" => sesskey(),
    "levels" => $rows,
    "haslevels" => (bool) $levels,
    // Copied by the Add level button, which fills in the index.
    "blank" => ["id" => 0, "name" => "", "tag" => "", "text" => "", "index" => "INDEX", "order" => 0, "count" => "", "show" => true] + $limits,
    "courses" => $courses,
    "hascourses" => (bool) $courses,
]);
echo $OUTPUT->footer();
