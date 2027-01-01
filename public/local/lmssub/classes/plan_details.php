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

namespace local_lmssub;

/**
 * What a learner or visitor reads about a plan before buying it (plan.php), and its duration choices (also index.php).
 *
 * @package    local_lmssub
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan_details {

    /** @var int Courses named on the page. */
    const MAX_COURSES = 20;

    /**
     * The plan on sale that has a price.
     *
     * @param int $priceid
     * @return \stdClass|null
     */
    public static function plan_of_price(int $priceid): ?\stdClass {
        foreach (plan_manager::get_purchasable_plans() as $plan) {
            if (in_array($priceid, array_map(fn($price) => (int) $price->id, $plan->prices), true)) {
                return $plan;
            }
        }
        return null;
    }

    /**
     * The plan a visitor was about to pay for when the site asked them to log in: the checkout is the page they go to next.
     *
     * @return array|null priceid, name and duration of the plan, roles (names) and roleshortnames it is for (none: everyone)
     */
    public static function wanted(): ?array {
        global $SESSION;

        $next = (string) ($SESSION->wantsurl ?? '');
        if (!str_contains($next, '/local/lmssub/checkout.php') || plan_manager::prices_hidden()) {
            return null;
        }
        $priceid = (int) (new \moodle_url($next))->get_param('priceid');
        if (!$priceid || !($plan = self::plan_of_price($priceid))) {
            return null;
        }
        // A plan for everyone says nothing about the role: it is asked as usual.
        $roles = account_role::for_everyone($plan) ? [] : account_role::plan_roles($plan);
        $days = 0;
        foreach ($plan->prices as $price) {
            if ((int) $price->id === $priceid) {
                $days = max(1, (int) $price->durationdays);
            }
        }
        return [
            'priceid' => $priceid,
            'name' => format_string($plan->name, true, ['context' => \context_system::instance()]),
            'duration' => self::duration_name($days),
            'roles' => account_role::role_names($roles),
            'roleshortnames' => array_values(array_column($roles, 'shortname')),
        ];
    }

    /**
     * Context of the template plan_details.
     *
     * @param \stdClass $plan one of plan_manager::get_purchasable_plans()
     * @param int $priceid the duration chosen to start with, 0: the shortest
     * @return array
     */
    public static function export(\stdClass $plan, int $priceid = 0): array {
        global $DB, $USER;

        $context = \context_system::instance();
        $names = [];
        if ($plan->courseids) {
            [$insql, $params] = $DB->get_in_or_equal(array_values($plan->courseids));
            // Visitors read this page too: no hidden courses.
            $names = array_map(fn($name) => format_string($name, true, ['context' => $context]), array_values(
                $DB->get_records_select_menu('course', "id $insql AND visible = 1", $params, 'sortorder', 'id, fullname')));
        }
        $more = count($names) - self::MAX_COURSES;
        // Someone logged in joins with the role of their account; a visitor sees whom the plan is for.
        $check = isloggedin() && !isguestuser() ? account_role::check((int) $USER->id, $plan) : null;
        $prices = self::price_items($plan->prices);
        if (in_array($priceid, array_map('intval', array_column($prices, 'id')), true)) {
            foreach ($prices as &$price) {
                $price['checked'] = (int) $price['id'] === $priceid;
            }
            unset($price);
        }
        $hidden = plan_manager::prices_hidden();
        $mismatch = $check['message'] ?? '';
        $payable = !$hidden && plan_manager::get_payment_account_id();
        return [
            'name' => format_string($plan->name, true, ['context' => $context]),
            'type' => plan_manager::type_label($plan),
            'joinas' => $check['joinas'] ?? '',
            'planfor' => account_role::for_everyone($plan) ? '' : account_role::role_names(account_role::plan_roles($plan)),
            'mismatch' => $mismatch,
            'description' => trim((string) $plan->description) === '' ? ''
                // Typed as plain lines: keep the lines.
                : format_text($plan->description, strip_tags($plan->description) === $plan->description ? FORMAT_MOODLE : FORMAT_HTML,
                    ['context' => $context]),
            'courses' => array_slice($names, 0, self::MAX_COURSES),
            'hascourses' => (bool) $names,
            'nocourse' => $names ? '' : plan_manager::nocourse_text($plan),
            'count' => count($names),
            'more' => $more > 0 ? get_string('andmore', 'local_lmssub', $more) : '',
            'allaccess' => $plan->type === plan_manager::TYPE_ALLACCESS,
            'grace' => (int) $plan->gracedays > 0 ? get_string('feature_grace', 'local_lmssub', (int) $plan->gracedays) : '',
            'prices' => $prices,
            'payable' => $payable && $mismatch === '',
            'whynot' => $payable ? '' : get_string($hidden ? 'pricehidden_note' : 'nopaymentaccount', 'local_lmssub'),
        ];
    }

    /**
     * Duration choices of a plan, with the saving against the shortest duration's daily rate.
     *
     * @param \stdClass[] $prices
     * @return array[] for the template plan_duration
     */
    public static function price_items(array $prices): array {
        $prices = array_values(plan_manager::prices_by_duration($prices));
        if (plan_manager::prices_hidden()) {
            // One placeholder instead of the durations, their prices and savings.
            return [[
                'id' => $prices[0]->id,
                'days' => 0,
                'duration' => '',
                'amount' => get_string('pricehidden', 'local_lmssub'),
                'permonth' => '',
                'showpermonth' => false,
                'saving' => 0,
                'best' => false,
                'checked' => true,
            ]];
        }
        $baserate = $prices[0]->amount / max(1, $prices[0]->durationdays);
        $items = [];
        $bestsaving = 0;
        foreach ($prices as $i => $price) {
            $days = max(1, (int) $price->durationdays);
            $saving = $i && $baserate > 0 ? (int) floor((1 - ($price->amount / $days) / $baserate) * 100) : 0;
            $saving = $saving >= 5 ? $saving : 0;
            $bestsaving = max($bestsaving, $saving);
            $items[] = [
                'id' => $price->id,
                'days' => $days,
                'duration' => self::duration_name($days),
                'amount' => plan_manager::format_amount((int) $price->amount, $price->currency),
                'permonth' => plan_manager::format_amount((int) round($price->amount * 30 / $days), $price->currency),
                // The monthly rate only adds information for durations longer than a month.
                'showpermonth' => $days > 31,
                'saving' => $saving,
                'best' => false,
                'checked' => $i === 0,
            ];
        }
        foreach ($items as &$item) {
            $item['best'] = $bestsaving && $item['saving'] === $bestsaving;
        }
        return $items;
    }

    /**
     * Name of a duration as shown on the plan cards.
     *
     * @param int $days
     * @return string
     */
    protected static function duration_name(int $days): string {
        return $days % 30 === 0 || $days === 365
            ? get_string($days === 30 ? 'duration_onemonth' : 'duration_months', 'local_lmssub', $days === 365 ? 12 : $days / 30)
            : plan_manager::duration_label($days);
    }
}
