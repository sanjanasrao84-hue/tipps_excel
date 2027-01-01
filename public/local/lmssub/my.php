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
 * My subscriptions: end dates and the courses each subscription opens.
 *
 * Renew, cancel auto-renew, invoices and the registered device are added with payments and device security.
 *
 * @package    local_lmssub
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_lmssub\access_engine;
use local_lmssub\plan_manager;
use local_lmssub\subscription_manager as subs;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('Guests cannot have subscriptions');
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/lmssub/my.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('mysubscriptions', 'local_lmssub'));
$PAGE->set_heading(get_string('mysubscriptions', 'local_lmssub'));

$paid = optional_param('paid', 0, PARAM_INT);

echo $OUTPUT->header();

$fmt = get_string('strftimedate');
// Just paid (service_provider::get_success_url()): say so, with a button to what was bought. Only when the plan is
// really open: the number in the address proves nothing.
$price = $paid ? $DB->get_record('local_lmssub_price', ['id' => $paid], 'id, planid') : false;
$sub = $price ? subs::find_current((int) $USER->id, (int) $price->planid) : null;
if ($sub && access_engine::effective_end($sub, $plan = plan_manager::get_plan((int) $sub->planid)) > time()) {
    $feedonly = plan_manager::is_feed_only($plan);
    $nocourse = plan_manager::is_without_course((int) $plan->id);
    $text = html_writer::tag('h3', get_string('paymentsuccess_title', 'local_lmssub'), ['class' => 'h4 mb-1']) .
        html_writer::tag('p', get_string('paymentsuccess', 'local_lmssub', (object) [
            'plan' => format_string($plan->name),
            'until' => userdate($sub->timeend, $fmt),
        ]), ['class' => 'mb-0']);
    $open = $nocourse && !$feedonly ? '' : html_writer::link(
        $feedonly ? new moodle_url('/', ['redirect' => 0, 'tab' => 'feed']) : new moodle_url('/my/courses.php'),
        get_string($feedonly ? 'openfeed' : 'openmycourses', 'local_lmssub'), ['class' => 'btn btn-primary']);
    echo html_writer::div(
        html_writer::span('', 'fa fa-check lmssub-success-icon', ['aria-hidden' => 'true']) .
        html_writer::div($text, 'flex-grow-1') . $open,
        'lmssub-success', ['role' => 'status']);
}
if (plan_manager::get_purchasable_plans()) {
    echo html_writer::div(html_writer::link(new moodle_url('/local/lmssub/index.php'), get_string('browseplans', 'local_lmssub'),
        ['class' => 'btn btn-outline-primary']), 'text-end mb-3');
}

$subs = $DB->get_records_select('local_lmssub_sub', 'userid = :userid AND status <> :pending',
    ['userid' => $USER->id, 'pending' => subs::STATUS_PENDING], 'timeend DESC');
if (!$subs) {
    echo $OUTPUT->notification(get_string('nomysubscriptions', 'local_lmssub'), 'info');
    echo $OUTPUT->footer();
    die;
}
$purchasable = plan_manager::get_purchasable_plans(0, true);

$ended = '';
foreach ($subs as $sub) {
    $plan = plan_manager::get_plan((int) $sub->planid);
    $end = access_engine::effective_end($sub, $plan);
    $live = $end > time();
    // Revoked subscriptions start over as a new purchase.
    $renewable = isset($purchasable[$plan->id]) && $sub->status !== subs::STATUS_REVOKED;

    $feedonly = plan_manager::is_feed_only($plan);

    $rows = [];
    if (!$feedonly) {
        $rows[get_string('level', 'local_lmssub')] = get_string('level_' . $sub->level, 'local_lmssub');
    }
    if ($sub->timeend) {
        // The date paid for, as at the checkout; the days of grace after it are named apart.
        $paidfor = $sub->timeend > time();
        $rows[get_string($live ? 'accessuntil' : 'endedon', 'local_lmssub')] =
            userdate($live && !$paidfor ? $end : $sub->timeend, $fmt) .
            ($live && $paidfor && $end > $sub->timeend ? html_writer::div(
                get_string('feature_grace', 'local_lmssub', (int) $plan->gracedays), 'small fw-normal') : '');
    }

    $courses = '';
    if ($live) {
        $courseids = plan_manager::courses_for_plan((int) $sub->planid);
        if ($courseids) {
            [$insql, $params] = $DB->get_in_or_equal(array_slice($courseids, 0, 50));
            $links = [];
            foreach ($DB->get_records_select('course', "id $insql", $params, 'fullname', 'id, fullname') as $course) {
                $links[] = html_writer::link(new moodle_url('/course/view.php', ['id' => $course->id]),
                    format_string($course->fullname));
            }
            if (count($courseids) > 50) {
                $links[] = get_string('andmore', 'local_lmssub', count($courseids) - 50);
            }
            $courses = html_writer::tag('h5', get_string('coursesincluded', 'local_lmssub', count($courseids)), ['class' => 'h6']) .
                html_writer::alist($links);
        } else {
            $courses = html_writer::tag('p', plan_manager::nocourse_text($plan));
        }
    } else if ($renewable && !$feedonly) {
        $courses = html_writer::tag('p', get_string('progresswaiting', 'local_lmssub'));
    }

    $dl = '';
    foreach ($rows as $label => $value) {
        $dl .= html_writer::div(html_writer::tag('dt', $label) . html_writer::tag('dd', $value, ['class' => 'text-end']));
    }
    $body = html_writer::div(
        html_writer::div(
            html_writer::tag('h3', format_string($plan->name), ['class' => 'h4 mb-2']) .
            html_writer::span(plan_manager::type_label($plan), 'badge bg-info text-dark')) .
        html_writer::span(subs::get_status_name($sub->status), 'badge ' . ($live ? 'bg-success' : 'bg-secondary')),
        'd-flex justify-content-between align-items-start gap-3') .
        html_writer::tag('dl', $dl) . $courses;
    // Renew: straight to the payment page of this plan, with the duration bought last when it is still sold.
    if ($renewable) {
        $prices = $purchasable[$plan->id]->prices;
        $body .= html_writer::div(html_writer::link(
            new moodle_url('/local/lmssub/checkout.php', ['priceid' => ($prices[$sub->priceid ?? 0] ?? reset($prices))->id]),
            get_string('renew', 'local_lmssub'), ['class' => 'btn btn-outline-primary']), 'text-end');
    }
    $card = html_writer::div($body, 'lmssub-order lmssub-mysub');
    if ($live) {
        echo $card;
    } else {
        $ended .= $card;
    }
}
// What has ended comes last, folded away.
if ($ended) {
    echo html_writer::tag('details', html_writer::tag('summary', get_string('endedsubscriptions', 'local_lmssub')) . $ended,
        ['class' => 'lmssub-ended']);
}
echo $OUTPUT->footer();
