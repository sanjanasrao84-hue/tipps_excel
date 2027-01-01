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
 * Subscription plans: every plan a learner can buy. The learner picks a plan and a duration, then pays on the next page.
 *
 * @package    local_lmssub
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_lmssub\access_engine;
use local_lmssub\plan_details;
use local_lmssub\plan_manager;
use local_lmssub\subscription_manager as subs;

$courseid = optional_param('courseid', 0, PARAM_INT);
// A bundle the learner bought before, to tick its courses again when they renew it.
$renewbundle = optional_param('bundle', 0, PARAM_INT);

require_login(null, false);
if (isguestuser()) {
    redirect(get_login_url());
}

$url = new moodle_url('/local/lmssub/index.php', $courseid ? ['courseid' => $courseid] : []);
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
// The base layout has no blocks and no content width limit, so the plans use the whole screen.
$PAGE->set_pagelayout('base');
$PAGE->set_title(get_string('subscriptionplans', 'local_lmssub'));
$PAGE->set_heading(get_string('subscriptionplans', 'local_lmssub'));

$course = $courseid ? $DB->get_record('course', ['id' => $courseid], 'id, fullname') : null;
$plans = plan_manager::get_purchasable_plans($course ? (int) $course->id : 0);
$types = plan_manager::get_types();
$dateformat = get_string('strftimedate');

// The learner's live subscriptions, shown above the plans.
$active = [];
[$insql, $params] = $DB->get_in_or_equal(subs::LIVE_STATUSES, SQL_PARAMS_NAMED);
$params['userid'] = $USER->id;
$livesubs = $DB->get_records_select('local_lmssub_sub', "userid = :userid AND status $insql", $params, 'timeend');
foreach ($livesubs as $sub) {
    $plan = plan_manager::get_plan((int) $sub->planid);
    $until = access_engine::effective_end($sub, $plan);
    if ($until > time()) {
        $active[] = [
            'name' => format_string($plan->name),
            'until' => userdate($until, $dateformat),
            'ingrace' => $sub->status === subs::STATUS_GRACE,
        ];
    }
}

// The learner's subscription to a plan, for the status lines of the cards.
$planstatus = function(\stdClass $plan) use ($USER, $dateformat): array {
    $current = subs::find_current((int) $USER->id, (int) $plan->id);
    $until = $current ? access_engine::effective_end($current, $plan) : 0;
    $owned = $until > time();
    $expired = $current && !$owned;
    return [
        'owned' => $owned,
        'ingrace' => $owned && $current->status === subs::STATUS_GRACE,
        'until' => $owned ? userdate($until, $dateformat) : '',
        'expired' => $expired,
        // An ended subscription no longer has an access end, so show when it actually ended:
        // its end date, or the moment it was ended early.
        'expiredon' => $expired ? userdate(min(max((int) $current->timeend, (int) $current->graceend),
            (int) $current->timemodified), $dateformat) : '',
    ];
};

// The picker cards (local_lmssub/plan_picker): every plan of a kind in one card. The learner picks a plan, then
// one of its durations. The first plan is chosen to start with; only the chosen plan's durations are sent.
// With $popup, the plans are listed in a pop-up and nothing is chosen at first (unless there is only one): the
// price and durations show once the learner picks a plan.
// $chosen: a plan to start with (a bundle the learner is renewing).
$picker = function(string $key, string $type, array $plans, bool $popup = false, ?int $chosen = null)
        use ($DB, $OUTPUT, $planstatus, $types): ?array {
    $plans = array_values(array_filter($plans, fn($plan) => $plan->type === $type));
    if (!$plans) {
        return null;
    }
    $chosenindex = null;
    foreach ($plans as $i => $plan) {
        if ($chosen && (int) $plan->id === $chosen) {
            $chosenindex = $i;
        }
    }
    if ($chosenindex === null && (!$popup || count($plans) === 1)) {
        $chosenindex = 0;
    }
    $preselect = $chosenindex !== null;
    $items = [];
    $headline = null;
    foreach ($plans as $i => $plan) {
        $courseids = array_values($plan->courseids);
        $records = $courseids ? array_values($DB->get_records_list('course', 'id', array_slice($courseids, 0, 50), 'sortorder',
            'id, fullname')) : [];
        $image = $records ? \core_course\external\course_summary_exporter::get_course_image($records[0]) : '';
        $names = array_map(fn($c) => trim(format_string($c->fullname)), $records);
        if (!$records) {
            $sub = plan_manager::nocourse_text($plan);
        } else if ($type === plan_manager::TYPE_ALLACCESS) {
            $sub = get_string('opens_all_count', 'local_lmssub', count($courseids));
        } else if ($type === plan_manager::TYPE_COURSE && count($names) === 1 && $names[0] === trim(format_string($plan->name))) {
            $sub = '';   // A single course plan named after its course: no need to repeat it.
        } else {
            $sub = implode(', ', $names);
        }
        $cheapest = null;
        foreach ($plan->prices as $price) {
            $cheapest = !$cheapest || $price->amount < $cheapest->amount ? $price : $cheapest;
        }
        $prices = plan_details::price_items($plan->prices);
        $selected = $i === $chosenindex;
        if ($selected) {
            $headline = $prices[0];
        } else {
            foreach ($prices as &$item) {
                $item['checked'] = false;
                $item['disabled'] = true;
            }
            unset($item);
        }
        $items[] = $planstatus($plan) + [
            'value' => $plan->id,
            'name' => format_string($plan->name),
            'sub' => $sub,
            'image' => $image ?: $OUTPUT->get_generated_image_for_id($records ? $records[0]->id : $plan->id),
            'from' => plan_manager::prices_hidden() ? get_string('pricehidden', 'local_lmssub')
                : get_string('fromprice', 'local_lmssub',
                    plan_manager::format_amount((int) $cheapest->amount, $cheapest->currency)),
            'selected' => $selected,
            'prices' => $prices,
        ];
    }
    return [
        'key' => $key,
        'typelabel' => $key === 'feed' ? get_string('planfeed_badge', 'local_lmssub') : $types[$type],
        'countbadge' => count($items) > 1 ? get_string('picker_count', 'local_lmssub', count($items)) : '',
        'title' => get_string("picker_{$key}_title", 'local_lmssub'),
        'intro' => get_string("picker_{$key}_intro", 'local_lmssub'),
        'choose' => get_string("picker_{$key}_choose", 'local_lmssub'),
        'headline' => $headline,
        'priceshidden' => plan_manager::prices_hidden(),
        'popup' => $popup,
        'haschosen' => $preselect,
        'hasitems' => true,
        'items' => $items,
    ];
};
// Every card works the same way: the plans in a pop-up, the price once one is chosen (Change / Remove).
$allaccesspicker = $picker('allaccess', plan_manager::TYPE_ALLACCESS, $plans, true);

// Bundles made by an admin. A bundle a learner built themselves (before "Build your own bundle" was removed) is not
// listed, except when they renew it (?bundle=<plan id>, from my.php): then it is in the list, already chosen.
$bundleplans = $plans;
$renewing = null;
if ($renewbundle) {
    $own = plan_manager::get_purchasable_plans($course ? (int) $course->id : 0, true)[$renewbundle] ?? null;
    if ($own && $own->type === plan_manager::TYPE_BUNDLE) {
        $bundleplans[$own->id] = $own;
        $renewing = (int) $own->id;
    }
}
$bundlepicker = $picker('bundles', plan_manager::TYPE_BUNDLE, $bundleplans, true, $renewing);
// A plan that sells only the Featured Feed has a card of its own: it is not a course.
$feedplans = array_filter($plans, fn($plan) => plan_manager::is_feed_only($plan));
$feedpicker = $picker('feed', plan_manager::TYPE_COURSE, $feedplans, true);
$singlepicker = $picker('single', plan_manager::TYPE_COURSE, array_diff_key($plans, $feedplans), true);

$context = [
    'intro' => get_string('plans_intro', 'local_lmssub'),
    'coursename' => $course ? format_string($course->fullname) : '',
    'showallurl' => $course ? (new moodle_url('/local/lmssub/index.php'))->out(false) : '',
    // Empty when the user's role does not see My subscriptions (Page access by role, local_rolerequest).
    'myurl' => class_exists(\local_rolerequest\page_access::class) && !\local_rolerequest\page_access::can_see('mysubscriptions')
        ? '' : (new moodle_url('/local/lmssub/my.php'))->out(false),
    'dashboardurl' => (new moodle_url('/my/'))->out(false),
    'checkouturl' => (new moodle_url('/local/lmssub/checkout.php'))->out(false),
    // Keep the course the learner came from, so checkout can link back to this filtered list.
    'courseid' => $course ? $course->id : 0,
    'hasactive' => (bool) $active,
    'active' => $active,
    'hasplans' => $allaccesspicker || $bundlepicker || $singlepicker || $feedpicker,
    'allaccesspicker' => $allaccesspicker,
    'bundlepicker' => $bundlepicker,
    'singlepicker' => $singlepicker,
    'feedpicker' => $feedpicker,
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_lmssub/plans_page', $context);
echo $OUTPUT->footer();
