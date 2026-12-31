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
 * The details of a plan: what it opens, for how long and at what price, then the way to the payment. Visitors read it too
 * ("Choose plan" and "Enroll now" on the landing page); they log in when they go on to checkout.php.
 *
 * priceid: a price of the plan, chosen to start with. Or courseid: the first plan that opens this course. With both, the
 * other plans that open the course are listed below.
 *
 * @package    local_lmssub
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_lmssub\plan_details;
use local_lmssub\plan_manager;

$priceid = optional_param('priceid', 0, PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);

if (!empty($CFG->forcelogin)) {
    require_login(null, false);
}
$visitor = !isloggedin() || isguestuser();
$url = new moodle_url('/local/lmssub/plan.php', array_filter(['priceid' => $priceid, 'courseid' => $courseid]));
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');

$courseplans = $courseid ? plan_manager::get_purchasable_plans($courseid) : [];
$plan = $priceid ? plan_details::plan_of_price($priceid) : (reset($courseplans) ?: null);
// Visitors have the plans on the landing page (the site's address), the others on the plans page.
$plansurl = $visitor ? new moodle_url('/', null, 'tipps-plans')
    : new moodle_url('/local/lmssub/index.php', $courseplans ? ['courseid' => $courseid] : []);
if (!$plan) {
    if (!$priceid && $courseid) {
        // No plan sells this course: its own ways to enrol.
        redirect(new moodle_url('/enrol/index.php', ['id' => $courseid]));
    }
    redirect($plansurl, get_string('plannotavailable', 'local_lmssub'), null, \core\output\notification::NOTIFY_INFO);
}

$details = plan_details::export($plan, $priceid);
$others = [];
foreach ($courseplans as $other) {
    if ((int) $other->id !== (int) $plan->id) {
        $first = reset($other->prices);
        $others[] = [
            'name' => format_string($other->name),
            'url' => (new moodle_url('/local/lmssub/plan.php', ['priceid' => $first->id, 'courseid' => $courseid]))->out(false),
        ];
    }
}

$PAGE->set_title($details['name']);
$PAGE->set_heading(get_string('subscriptionplans', 'local_lmssub'));
$PAGE->navbar->add(get_string('subscriptionplans', 'local_lmssub'), $plansurl);
$PAGE->navbar->add($details['name']);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_lmssub/plan_details', $details + [
    'checkouturl' => (new moodle_url('/local/lmssub/checkout.php'))->out(false),
    'courseid' => $courseplans ? $courseid : 0,
    'visitor' => $visitor,
    'plansurl' => $plansurl->out(false),
    'others' => $others,
    'hasothers' => (bool) $others,
]);
echo $OUTPUT->footer();
