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
 * Site administration > Subscriptions > Subscribers.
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

$status = optional_param('status', '', PARAM_ALPHA);
$planid = optional_param('planid', 0, PARAM_INT);
$search = optional_param('search', '', PARAM_RAW_TRIMMED);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 50;

$baseurl = new moodle_url('/local/lmssub/subscribers.php', array_filter(['status' => $status, 'planid' => $planid,
    'search' => $search]));
admin_externalpage_setup('local_lmssub_subscribers', '', null, $baseurl);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('subscribers', 'local_lmssub'));
echo html_writer::div($OUTPUT->single_button(new moodle_url('/local/lmssub/grant.php'),
    get_string('grantsubscription', 'local_lmssub'), 'get', ['type' => single_button::BUTTON_PRIMARY]), 'd-flex justify-content-end');

// Learners who clicked "Proceed to payment" (or started paying) and did not complete it.
$attemptgroups = \local_lmssub\attempt_manager::group(\local_lmssub\attempt_manager::get_attempts(0, true));
echo $OUTPUT->heading(get_string('attemptedpayments', 'local_lmssub'), 3, 'mt-4');
if ($attemptgroups) {
    echo html_writer::tag('p', get_string('attemptedpayments_desc', 'local_lmssub'), ['class' => 'text-muted']);
    lists::labels();
    echo $OUTPUT->render_from_template('local_lmssub/attempts_table', [
        'rows' => \local_lmssub\attempt_manager::export_rows(array_slice($attemptgroups, 0, 10), $baseurl),
    ]);
    echo html_writer::link(new moodle_url('/local/lmssub/attempts.php'),
        get_string('attemptedpayments_all', 'local_lmssub', count($attemptgroups)) .
        ' ' . $OUTPUT->pix_icon('t/right', ''), ['class' => 'd-inline-block mb-3']);
} else {
    echo $OUTPUT->notification(get_string('noattempts_open', 'local_lmssub'), 'info', false);
}
echo $OUTPUT->heading(get_string('subscribers', 'local_lmssub'), 3, 'mt-4');

// Filters.
$plans = $DB->get_records_menu('local_lmssub_plan', null, 'sortorder', 'id, name');
$plans = array_map('format_string', $plans);
$statuses = subscription_manager::get_statuses();
$filter = html_writer::start_tag('form', ['method' => 'get', 'action' => $PAGE->url->out_omit_querystring(),
    'class' => 'lmssub-subfilter my-3']);
$filter .= html_writer::select(['' => get_string('allstatuses', 'local_lmssub')] + $statuses, 'status', $status, false,
    ['class' => 'form-select']);
$filter .= html_writer::select([0 => get_string('allplans', 'local_lmssub')] + $plans, 'planid', $planid, false,
    ['class' => 'form-select']);
$filter .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'search', 'value' => $search,
    'placeholder' => get_string('searchuser', 'local_lmssub'), 'class' => 'form-control']);
$filter .= html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('filter'), 'class' => 'btn btn-secondary']);
$filter .= html_writer::end_tag('form');
echo $filter;

$where = ['u.deleted = 0'];
$params = [];
if ($status !== '' && isset($statuses[$status])) {
    $where[] = 's.status = :status';
    $params['status'] = $status;
}
if ($planid) {
    $where[] = 's.planid = :planid';
    $params['planid'] = $planid;
}
if ($search !== '') {
    $fullname = $DB->sql_fullname('u.firstname', 'u.lastname');
    $where[] = '(' . $DB->sql_like($fullname, ':s1', false) . ' OR ' . $DB->sql_like('u.email', ':s2', false) . ')';
    $params['s1'] = $params['s2'] = '%' . $DB->sql_like_escape($search) . '%';
}
$wheresql = implode(' AND ', $where);
$userfields = \core_user\fields::for_userpic()->get_sql('u', false, '', 'useridalias', false)->selects;

$total = $DB->count_records_sql("SELECT COUNT(1)
                                   FROM {local_lmssub_sub} s
                                   JOIN {user} u ON u.id = s.userid
                                  WHERE $wheresql", $params);
$subs = $DB->get_records_sql("SELECT s.*, $userfields
                                FROM {local_lmssub_sub} s
                                JOIN {user} u ON u.id = s.userid
                               WHERE $wheresql
                            ORDER BY s.timemodified DESC, s.id DESC", $params, $page * $perpage, $perpage);

if (!$subs) {
    echo $OUTPUT->notification(get_string('nosubscriptions', 'local_lmssub'), 'info');
    echo $OUTPUT->footer();
    die;
}

// One row per subscription, with a menu of what can be done with it, like the list of plans.
$table = new html_table();
$table->attributes['class'] = 'generaltable align-middle';
$table->head = [
    get_string('user'), get_string('plan', 'local_lmssub'), get_string('status'),
    get_string('startdate', 'local_lmssub'), get_string('enddate', 'local_lmssub'), get_string('actions'),
];
$table->colclasses = ['', 'lmssub-col-plan', '', 'text-nowrap', 'text-nowrap', 'text-end'];
$badges = [
    subscription_manager::STATUS_ACTIVE => 'bg-success',
    subscription_manager::STATUS_GRACE => 'bg-warning text-dark',
    subscription_manager::STATUS_PENDING => 'bg-info text-dark',
    subscription_manager::STATUS_REVOKED => 'bg-danger',
];
$fmt = get_string('strftimedatemonthabbr', 'langconfig');
foreach ($subs as $sub) {
    $items = [];
    foreach ([
        ['view', 'i/log', get_string('history', 'local_lmssub'), null],
        ['extend', 'i/calendar', get_string('action_extend', 'local_lmssub'), subscription_manager::STATUS_ACTIVE],
        ['cancel', 't/block', get_string('action_cancel', 'local_lmssub'), subscription_manager::STATUS_CANCELLED],
        ['revoke', 't/delete', get_string('action_revoke', 'local_lmssub'), subscription_manager::STATUS_REVOKED],
    ] as [$action, $icon, $text, $to]) {
        if ($to === null || subscription_manager::can_transition($sub->status, $to)) {
            $items[] = [$icon, new moodle_url('/local/lmssub/subaction.php', ['id' => $sub->id, 'action' => $action]), $text,
                $action === 'revoke' ? ['class' => 'text-danger'] : []];
        }
    }
    $end = $sub->timeend ? userdate($sub->timeend, $fmt) : '-';
    if ($sub->status === subscription_manager::STATUS_GRACE && $sub->graceend) {
        $end .= html_writer::div(get_string('graceuntil', 'local_lmssub', userdate($sub->graceend, $fmt)),
            'small text-body-secondary');
    }
    $user = \user_picture::unalias($sub, null, 'useridalias');
    $table->data[] = [
        html_writer::div($OUTPUT->user_picture($user, ['size' => 35, 'link' => false, 'alttext' => false]) .
            html_writer::div(html_writer::link(new moodle_url('/user/profile.php', ['id' => $sub->userid]), fullname($user),
                ['class' => 'fw-bold']) . html_writer::div(s($user->email), 'small text-body-secondary')),
            'd-flex align-items-center gap-2'),
        html_writer::div($plans[$sub->planid] ?? '-') .
            html_writer::div(get_string('level', 'local_lmssub') . ': ' . get_string('level_' . $sub->level, 'local_lmssub') .
                ' · ' . get_string('source', 'local_lmssub') . ': ' . get_string('source_' . $sub->source, 'local_lmssub'),
                'small text-body-secondary mt-1'),
        html_writer::span(subscription_manager::get_status_name($sub->status),
            'badge ' . ($badges[$sub->status] ?? 'bg-secondary')),
        $sub->timestart ? userdate($sub->timestart, $fmt) : '-',
        $end,
        lists::menu($items, fullname($user)),
    ];
}
echo lists::table($table);
echo $OUTPUT->paging_bar($total, $page, $perpage, $baseurl);
echo $OUTPUT->footer();
