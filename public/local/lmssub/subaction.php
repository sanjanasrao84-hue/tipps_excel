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
 * View a subscription and its history; extend, cancel or revoke it.
 *
 * @package    local_lmssub
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_lmssub\form\action_form;
use local_lmssub\form\grant_form;
use local_lmssub\plan_manager;
use local_lmssub\subscription_manager as subs;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', 'view', PARAM_ALPHA);
if (!in_array($action, ['view', 'extend', 'cancel', 'revoke'], true)) {
    $action = 'view';
}

$url = new moodle_url('/local/lmssub/subaction.php', ['id' => $id, 'action' => $action]);
admin_externalpage_setup('local_lmssub_subscribers', '', null, $url);

$sub = subs::get($id);
$plan = plan_manager::get_plan((int) $sub->planid);
$user = core_user::get_user($sub->userid, '*', MUST_EXIST);
$viewurl = new moodle_url('/local/lmssub/subaction.php', ['id' => $id, 'action' => 'view']);

$targets = ['extend' => subs::STATUS_ACTIVE, 'cancel' => subs::STATUS_CANCELLED, 'revoke' => subs::STATUS_REVOKED];
$form = null;
if ($action !== 'view') {
    if (!subs::can_transition($sub->status, $targets[$action])) {
        redirect($viewurl, get_string('invalidtransition', 'local_lmssub', (object) [
            'from' => subs::get_status_name($sub->status), 'to' => subs::get_status_name($targets[$action])]),
            null, \core\output\notification::NOTIFY_ERROR);
    }
    $form = new action_form($url, ['action' => $action]);
    $form->set_data(['id' => $id, 'action' => $action]);
    if ($form->is_cancelled()) {
        redirect($viewurl);
    } else if ($data = $form->get_data()) {
        switch ($action) {
            case 'extend':
                subs::extend($sub, grant_form::get_days($data), $data->reason);
                break;
            case 'cancel':
                subs::cancel($sub, $data->reason);
                break;
            case 'revoke':
                subs::revoke($sub, $data->reason);
                break;
        }
        redirect($viewurl, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

$PAGE->navbar->add(fullname($user));
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('subscriptiondetails', 'local_lmssub'));

// Who, what and the status; the three dates that matter; and what can be done.
$end = \local_lmssub\access_engine::effective_end($sub, $plan);
$daysleft = (int) ceil(($sub->timeend - time()) / DAYSECS);
$date = fn(int $time): string => $time ? html_writer::tag('time', userdate($time, get_string('strftimedate', 'langconfig')),
    ['title' => userdate($time, get_string('strftimedatetime', 'langconfig'))]) : '-';
$box = fn(string $label, string $value, string $note = ''): string => html_writer::div(
    html_writer::div($label, 'small') . html_writer::div($value, 'h5 my-1') . html_writer::div($note, 'small'),
    'lmssub-preview-box');

$card = html_writer::div(
    html_writer::div(
        $OUTPUT->user_picture($user, ['size' => 50, 'link' => false, 'alttext' => false]) .
        html_writer::div(html_writer::link(new moodle_url('/user/profile.php', ['id' => $user->id]), fullname($user),
            ['class' => 'fw-bold']) . html_writer::div(s($user->email), 'small text-break')),
        'd-flex align-items-center gap-3') .
    subs::status_badge($sub->status),
    'd-flex justify-content-between align-items-start gap-3 mb-4');
$card .= html_writer::tag('h3', format_string($plan->name), ['class' => 'h4 mb-1']);
$card .= html_writer::div(implode(' · ', [
    plan_manager::type_label($plan),
    get_string('level', 'local_lmssub') . ': ' . get_string('level_' . $sub->level, 'local_lmssub'),
    get_string('source', 'local_lmssub') . ': ' . get_string('source_' . $sub->source, 'local_lmssub'),
]), 'small mb-3');
$card .= html_writer::div(
    $box(get_string('startdate', 'local_lmssub'), $date((int) $sub->timestart)) .
    $box(get_string('enddate', 'local_lmssub'), $date((int) $sub->timeend),
        $end > time() && $daysleft > 0 ? get_string($daysleft === 1 ? 'dayleft' : 'daysleft', 'local_lmssub', $daysleft) : '') .
    $box(get_string('accessuntil', 'local_lmssub'),
        $end > time() ? $date($end) : get_string('noaccessnow', 'local_lmssub'),
        $end > time() && $end > $sub->timeend
            ? get_string('graceincluded', 'local_lmssub', (int) round(($end - $sub->timeend) / DAYSECS)) : ''),
    'lmssub-preview-grid lmssub-dates');

if (!$form) {
    $buttons = '';
    foreach (['extend' => 'btn-primary', 'cancel' => 'btn-outline-primary', 'revoke' => 'btn-danger'] as $name => $class) {
        if (subs::can_transition($sub->status, $targets[$name])) {
            $buttons .= html_writer::link(new moodle_url('/local/lmssub/subaction.php', ['id' => $id, 'action' => $name]),
                get_string('action_' . $name, 'local_lmssub'), ['class' => 'btn ' . $class]);
        }
    }
    $card .= $buttons ? html_writer::div($buttons, 'd-flex flex-wrap justify-content-end gap-2 mt-4') : '';
}
echo html_writer::div($card, 'lmssub-mysub mt-3 mb-4');

if ($form) {
    echo $OUTPUT->heading(get_string('action_' . $action, 'local_lmssub'), 3);
    $form->display();
}

echo $OUTPUT->heading(get_string('history', 'local_lmssub'), 3);
$table = new html_table();
$table->head = [get_string('date'), get_string('action', 'local_lmssub'), get_string('status'),
    get_string('enddate', 'local_lmssub'), get_string('by', 'local_lmssub'), get_string('reason', 'local_lmssub')];
foreach (subs::get_events($id) as $event) {
    $actor = $event->actorid ? core_user::get_user($event->actorid) : null;
    $table->data[] = [
        userdate($event->timecreated, get_string('strftimedatetimeshort')),
        get_string('event_' . $event->action, 'local_lmssub'),
        $event->tostatus ? subs::status_badge($event->tostatus) : '',
        $event->timeend ? userdate($event->timeend, get_string('strftimedatetimeshort')) : '-',
        $actor ? fullname($actor) : get_string('system', 'local_lmssub'),
        s($event->reason),
    ];
}
echo \theme_eadtraining\local\lists::table($table);
echo $OUTPUT->footer();
