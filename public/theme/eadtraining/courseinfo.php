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
 * A course's details, opened by View course under an update opened from Home (local\home_feed::related()): its
 * picture, category, level, teachers and description, the subscription plans that sell it (prices by duration, the
 * roles each gives) and all the roles subscribers can have in it. Read only; Subscribe and Open course lead to the
 * usual pages.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

$id = required_param('id', PARAM_INT);

require_login(null, false);
if ($id == SITEID || !($course = $DB->get_record('course', ['id' => $id]))) {
    throw new moodle_exception('invalidcourseid');
}
$context = context_course::instance($course->id);
if (!$course->visible && !has_capability('moodle/course:viewhiddencourses', $context)) {
    throw new moodle_exception('invalidcourseid');
}

$name = format_string($course->fullname, true, ['context' => $context]);
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/theme/eadtraining/courseinfo.php', ['id' => $course->id]));
$PAGE->set_pagelayout('standard');
$PAGE->set_title($name);
$PAGE->set_heading($name);
$PAGE->add_body_class('theme-eadtraining-courseinfo');

$element = new core_course_list_element($course);
$summary = file_rewrite_pluginfile_urls($course->summary, 'pluginfile.php', $context->id, 'course', 'summary', null);
$summary = format_text($summary, $course->summaryformat, ['context' => $context, 'overflowdiv' => true]);

$category = core_course_category::get($course->category, IGNORE_MISSING, true);
$level = '';
if (class_exists(\theme_eadtraining\local\course_levels::class)) {
    $levelid = (int) (\theme_eadtraining\local\course_levels::courses()[$course->id] ?? 0);
    foreach (\theme_eadtraining\local\course_levels::levels() as $row) {
        if ((int) $row['id'] === $levelid && !empty($row['show'])) {
            $level = $row['name'];
        }
    }
}

$teachers = [];
foreach ($element->get_course_contacts() as $contact) {
    $teachers[] = ['name' => $contact['username'], 'role' => $contact['rolename']];
}

// The plans that sell this course, with the roles each gives (local_lmssub).
$plans = [];
$allroles = [];
if (class_exists('\local_lmssub\plan_manager') && get_config('local_lmssub', 'version')) {
    $types = \local_lmssub\plan_manager::get_types();
    $roles = role_fix_names(get_all_roles($context), $context, ROLENAME_ALIAS, true);
    foreach (\local_lmssub\plan_manager::get_purchasable_plans($course->id) as $plan) {
        $prices = [];
        foreach ($plan->prices as $price) {
            $prices[] = [
                'amount' => \local_lmssub\plan_manager::format_amount((int) $price->amount, $price->currency),
                'duration' => \local_lmssub\plan_manager::duration_label((int) $price->durationdays),
            ];
        }
        if (\local_lmssub\plan_manager::prices_hidden()) {
            $prices = [['amount' => get_string('pricehidden', 'local_lmssub'), 'duration' => '']];
        }
        $planroles = [];
        foreach (\local_lmssub\access_engine::roles_for_plan($plan) as $roleid) {
            if (isset($roles[$roleid])) {
                $planroles[] = ['name' => $roles[$roleid]];
                $allroles[$roleid] = ['name' => $roles[$roleid]];
            }
        }
        $count = count($plan->courseids);
        $plans[] = [
            'name' => format_string($plan->name, true, ['context' => context_system::instance()]),
            'type' => $types[$plan->type] ?? '',
            'courses' => $plan->type === \local_lmssub\plan_manager::TYPE_ALLACCESS
                ? get_string('opens_all_count', 'local_lmssub', $count)
                : ($count > 1 ? get_string('ci_plancourses', 'theme_eadtraining', $count) : ''),
            'description' => $plan->description ? shorten_text(html_to_text(format_text($plan->description, FORMAT_HTML), 0, false), 200) : '',
            'prices' => $prices,
            'roles' => $planroles,
            'hasroles' => (bool) $planroles,
        ];
    }
}
$enrolled = is_enrolled($context, $USER, '', true);

$images = \theme_eadtraining\local\home_feed::images($OUTPUT, [$course->id]);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('theme_eadtraining/courseinfo', [
    'name' => $name,
    'image' => $images[$course->id] ?? '',
    'category' => $category ? $category->get_formatted_name() : '',
    'level' => $level,
    'teachers' => $teachers,
    'hasteachers' => (bool) $teachers,
    'summary' => trim(strip_tags($summary)) !== '' || str_contains($summary, '<img') ? $summary : '',
    'plans' => $plans,
    'hasplans' => (bool) $plans,
    'allroles' => array_values($allroles),
    'hasallroles' => (bool) $allroles,
    'enrolled' => $enrolled,
    'courseurl' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
    'subscribeurl' => (new moodle_url('/local/lmssub/index.php', ['courseid' => $course->id]))->out(false),
]);
echo $OUTPUT->footer();
