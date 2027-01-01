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
 * Site administration > Subscriptions > Plans.
 *
 * @package    local_lmssub
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_lmssub\plan_manager;
use local_lmssub\subscription_manager;
use theme_eadtraining\local\lists;

admin_externalpage_setup('local_lmssub_plans');

$toggle = optional_param('toggle', 0, PARAM_INT);
if ($toggle && confirm_sesskey()) {
    $plan = plan_manager::get_plan($toggle);
    $DB->update_record('local_lmssub_plan', (object) ['id' => $plan->id, 'active' => $plan->active ? 0 : 1,
        'timemodified' => time(), 'usermodified' => $USER->id]);
    redirect($PAGE->url);
}

// Loading core/utility registers the confirmation dialog for links with data-modal="confirmation".
$PAGE->requires->js_amd_inline("require(['core/utility']);");
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('plans', 'local_lmssub'));
echo html_writer::tag('p', get_string('planlist_intro', 'local_lmssub'), ['class' => 'text-body-secondary']);

$enabled = plan_manager::get_enabled_types();
if (!$enabled) {
    echo $OUTPUT->notification(get_string('notypesenabled', 'local_lmssub'), 'warning');
} else {
    echo html_writer::div($OUTPUT->single_button(new moodle_url('/local/lmssub/editplan.php'),
        get_string('addplan', 'local_lmssub'), 'get', ['type' => single_button::BUTTON_PRIMARY]), 'd-flex justify-content-end mb-3');
}

$plans = $DB->get_records('local_lmssub_plan', null, 'sortorder, id');
if (!$plans) {
    echo $OUTPUT->notification(get_string('noplans', 'local_lmssub'), 'info');
    echo $OUTPUT->footer();
    die;
}

[$statusin, $params] = $DB->get_in_or_equal(subscription_manager::LIVE_STATUSES, SQL_PARAMS_NAMED);
$subscribers = $DB->get_records_sql_menu("SELECT planid, COUNT(1)
                                            FROM {local_lmssub_sub}
                                           WHERE status $statusin
                                        GROUP BY planid", $params);
$rolenames = role_fix_names(get_all_roles(), null, ROLENAME_ORIGINAL, true);

// One row per plan: what it is, what it gives, what it costs, and a menu of what can be done with it.
$table = new html_table();
$table->attributes['class'] = 'generaltable align-middle';
$table->head = [
    get_string('planname', 'local_lmssub'),
    get_string('planincludes', 'local_lmssub'),
    get_string('planrole', 'local_lmssub'),
    get_string('prices', 'local_lmssub'),
    get_string('activesubscribers', 'local_lmssub'),
    get_string('status'),
    get_string('actions'),
];
$table->colclasses = ['lmssub-col-name', '', 'lmssub-col-roles', 'text-nowrap', '', '', 'text-end'];
foreach ($plans as $plan) {
    $prices = [];
    foreach (plan_manager::get_prices((int) $plan->id) as $price) {
        $prices[] = html_writer::div(plan_manager::duration_label((int) $price->durationdays) . ': ' .
            html_writer::tag('strong', plan_manager::format_amount((int) $price->amount, $price->currency)));
    }
    // What subscribers get: the courses, and the Featured Feed when the plan includes it.
    $courses = count(plan_manager::courses_for_plan((int) $plan->id));
    $includes = html_writer::span($courses ? get_string('plancourses', 'local_lmssub', $courses)
        : get_string('scope_nocourse', 'local_lmssub'), 'badge bg-secondary');
    if (!empty($plan->feed)) {
        $includes .= ' ' . html_writer::span(get_string('planfeed_badge', 'local_lmssub'), 'badge bg-info text-dark');
    }
    $menu = lists::menu([
        ['i/edit', new moodle_url('/local/lmssub/editplan.php', ['id' => $plan->id]), get_string('edit'), []],
        ['i/preview', new moodle_url('/local/lmssub/preview.php', ['id' => $plan->id]),
            get_string('previewcourses', 'local_lmssub'), []],
        ['i/users', new moodle_url('/local/lmssub/subscribers.php', ['planid' => $plan->id]),
            get_string('subscribers', 'local_lmssub'), []],
        [$plan->active ? 't/block' : 't/check', new moodle_url($PAGE->url, ['toggle' => $plan->id, 'sesskey' => sesskey()]),
            $plan->active ? get_string('deactivate', 'local_lmssub') : get_string('activate', 'local_lmssub'),
            // Deactivating stops sales, so ask first (core/utility shows the dialog).
            $plan->active ? [
                'class' => 'text-danger',
                'data-modal' => 'confirmation',
                'data-modal-type' => 'delete',
                'data-modal-title' => get_string('deactivateplan', 'local_lmssub'),
                'data-modal-content' => get_string('deactivateplan_confirm', 'local_lmssub', format_string($plan->name)),
                'data-modal-yes-button' => get_string('deactivate', 'local_lmssub'),
            ] : []],
    ], format_string($plan->name));
    $table->data[] = [
        html_writer::link(new moodle_url('/local/lmssub/editplan.php', ['id' => $plan->id]), format_string($plan->name),
            ['class' => 'lmssub-planlist-name']) .
            html_writer::div(plan_manager::type_label($plan), 'small text-body-secondary mt-1'),
        $includes,
        // The roles the plan gives: its own, or (marked) the default of its plan type.
        html_writer::div(implode('', array_map(
            fn($id) => html_writer::span($rolenames[$id] ?? '-', 'badge bg-light text-dark border'),
            \local_lmssub\access_engine::roles_for_plan($plan))), 'd-flex flex-wrap gap-1') .
            (empty($plan->roleids) ? html_writer::div(get_string('planrole_typedefault', 'local_lmssub'),
                'small text-body-secondary') : ''),
        implode('', $prices),
        html_writer::link(new moodle_url('/local/lmssub/subscribers.php', ['planid' => $plan->id]),
            (int) ($subscribers[$plan->id] ?? 0)),
        html_writer::span($plan->active ? get_string('active') : get_string('inactive'),
            'badge ' . ($plan->active ? 'bg-success' : 'bg-secondary')),
        $menu,
    ];
}
echo lists::table($table);
echo $OUTPUT->footer();
