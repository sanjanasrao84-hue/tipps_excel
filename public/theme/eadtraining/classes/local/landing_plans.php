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

namespace theme_eadtraining\local;

use local_lmssub\plan_manager;
use local_lmssub\subscription_manager;

/**
 * The subscription plans (local_lmssub) as shown on the landing page, for the template theme_eadtraining/landing_plans.
 *
 * Everything comes from the plans the admin saved: what can be bought now, in the admin's order. The TIPPS sites show three of
 * them: the channel subscription, one plan for Practitioners and one for Psychologists (chosen()). The Subscription plans page
 * lists them all.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_plans {

    /** @var int Course names listed on a card when the description has no points of its own. */
    const MAX_COURSES = 4;

    /** @var string[] Short names of the roles (local_rolerequest\teacher_roles) that get one plan each on the TIPPS sites. */
    const ROLES = ['practitioner', 'psychologist'];

    /** @var int Smallest saving (percent) worth showing, as on the plans page of local_lmssub. */
    const MIN_SAVING = 5;

    /**
     * Template context; null when there is nothing to sell.
     *
     * @param array $text strings of the section models (_editor/model/_assets/lang)
     * @return array|null
     */
    public static function export(array $text): ?array {
        if (!class_exists(plan_manager::class)) {
            return null;
        }
        $plans = plan_manager::get_purchasable_plans();
        if (!$plans) {
            return null;
        }
        // The admin's order; get_purchasable_plans() puts the full LMS plans first.
        uasort($plans, fn($a, $b) => [(int) $a->sortorder, (int) $a->id] <=> [(int) $b->sortorder, (int) $b->id]);

        $labels = [];
        if (landing_texts::is_tipps()) {
            [$plans, $labels] = self::chosen($plans);
        }

        $hidden = plan_manager::prices_hidden();

        // Every duration any plan offers, shortest first: the switch above the cards.
        $alldays = [];
        foreach ($plans as $plan) {
            $plan->bydays = [];
            foreach ($plan->prices as $price) {
                $plan->bydays[max(1, (int) $price->durationdays)] = $price;
            }
            if ($hidden) {
                // Prices not decided yet: one placeholder per plan, so no duration switch and no savings.
                $plan->bydays = [30 => reset($plan->bydays)];
            }
            ksort($plan->bydays);
            $alldays += array_fill_keys(array_keys($plan->bydays), []);
        }
        ksort($alldays);

        $popular = self::most_popular(array_keys($plans));
        $cards = [];
        foreach ($plans as $plan) {
            $options = [];
            foreach (array_keys($alldays) as $index => $days) {
                // A plan without this duration keeps showing its closest one, with that duration next to the price.
                $own = self::closest(array_keys($plan->bydays), $days);
                $price = $plan->bydays[$own];
                $saving = self::saving($plan->bydays, $own);
                if ($own === $days) {
                    $alldays[$days][] = $saving;
                }
                $options[] = [
                    'index' => $index,
                    'amount' => $hidden ? get_string('pricehidden', 'local_lmssub') : self::amount($price),
                    'duration' => $hidden ? '' : self::duration($own),
                    'saving' => $saving ? get_string('save', 'local_lmssub', $saving) : '',
                    // Without prices there is nothing to buy: no button.
                    'url' => $hidden ? ''
                        : (new \moodle_url('/local/lmssub/plan.php', ['priceid' => $price->id]))->out(false),
                ];
            }
            [$subtitle, $points] = self::details($plan, $text);
            $cards[] = [
                'name' => format_string($plan->name),
                'for' => $labels[$plan->id] ?? '',
                'subtitle' => $subtitle,
                'points' => $points,
                'popular' => (int) $plan->id === $popular,
                'options' => $options,
            ];
        }

        $durations = [];
        foreach (array_keys($alldays) as $index => $days) {
            $savings = $alldays[$days];
            $best = max($savings);
            $durations[] = [
                'index' => $index,
                'label' => self::duration($days),
                'saving' => !$best ? '' : (min($savings) === $best ? get_string('save', 'local_lmssub', $best)
                    : str_replace('{$a}', $best, $text['tipps_plans_saveupto'])),
                'checked' => $index === 0,
            ];
        }

        return [
            'kicker' => $text['tipps_plans_kicker'],
            'title' => $text['tipps_plans_title'],
            'text' => $text['tipps_plans_text'],
            'populartag' => $text['tipps_plans_popular'],
            'choose' => $text['tipps_plans_choose'],
            'durationlabel' => $text['tipps_plans_duration'],
            'durations' => $durations,
            'hasswitch' => count($durations) > 1,
            'plans' => $cards,
        ];
    }

    /**
     * The three plans of the TIPPS sites: the channel, then one per role. All of them when a role has no plan of its own.
     *
     * @param \stdClass[] $plans id => plan, in the admin's order
     * @return array [plans, labels of the role plans by plan id]
     */
    protected static function chosen(array $plans): array {
        global $DB;

        $roles = $DB->get_records_list('role', 'shortname', self::ROLES);
        $roleids = [];
        foreach (self::ROLES as $shortname) {
            foreach ($roles as $role) {
                if ($role->shortname === $shortname) {
                    $roleids[] = (int) $role->id;
                }
            }
        }
        // The course Feeds (seedfeedscourse.php) is the channel; else a plan sold without a course.
        $feeds = (int) $DB->get_field('course', 'id', ['idnumber' => 'feeds-course'], IGNORE_MULTIPLE);
        $given = $channels = [];
        foreach ($plans as $id => $plan) {
            $given[$id] = \local_lmssub\access_engine::roles_for_plan($plan);
            if ($feeds && array_map('intval', array_values($plan->courseids)) === [$feeds]) {
                $channels[$id] = 0;
            } else if (!$plan->courseids && !array_intersect($given[$id], $roleids)) {
                $channels[$id] = 1;
            }
        }
        $ids = count($roleids) === count(self::ROLES) ? self::pick($given, $channels, $roleids) : [];
        if (!$ids) {
            return [$plans, []];
        }
        $labels = [];
        // Until the upgrade has refreshed the texts, no label, instead of a warning in the page.
        $haslabel = get_string_manager()->string_exists('landingplans_for', 'theme_eadtraining');
        foreach ($ids as $roleid => $id) {
            if ($roleid && $haslabel) {
                $labels[$id] = get_string('landingplans_for', 'theme_eadtraining', role_get_name($roles[$roleid]));
            }
        }
        return [array_replace(array_flip($ids), array_intersect_key($plans, array_flip($ids))), $labels];
    }

    /**
     * Picks the plans: for a role, first one that gives none of the other roles, then the one that gives the fewest, then the
     * admin's order. No plan twice.
     *
     * @param array $given plan id => ids of the roles it gives, in the admin's order
     * @param int[] $channels plan id => rank, of the plans that are a channel
     * @param int[] $roleids
     * @return int[] 0 (the channel, when there is one) and role id => plan id; empty when a role has no plan of its own
     */
    public static function pick(array $given, array $channels, array $roleids): array {
        $ids = [];
        if ($channels) {
            asort($channels);
            $ids[0] = array_key_first($channels);
        }
        foreach ($roleids as $roleid) {
            $ranks = [];
            foreach ($given as $id => $roles) {
                if (in_array($roleid, $roles) && !isset($channels[$id]) && !in_array($id, $ids, true)) {
                    $ranks[$id] = [count(array_intersect($roles, $roleids)), count($roles)];
                }
            }
            if (!$ranks) {
                return [];
            }
            asort($ranks);
            $ids[$roleid] = array_key_first($ranks);
        }
        return $ids;
    }

    /**
     * Subtitle and points of a card. The first line of the plan's description is the subtitle and every further line a
     * point. Without further lines the points are what the plan holds: its courses and grace period.
     *
     * @param \stdClass $plan
     * @param array $text
     * @return array [subtitle, points]
     */
    protected static function details(\stdClass $plan, array $text): array {
        global $DB;

        $lines = preg_split('/\R/u', trim(strip_tags((string) $plan->description))) ?: [];
        // People often type their own bullet in front of a point.
        $lines = array_map(fn($line) => trim(preg_replace('/^\s*(?:[-*•✓✔]\s+|[•✓✔])/u', '', $line)), $lines);
        $lines = array_values(array_filter($lines, fn($line) => $line !== ''));
        $subtitle = array_shift($lines) ?? '';
        if ($lines) {
            return [$subtitle, array_map('s', $lines)];
        }

        $points = [];
        $total = count($plan->courseids);
        if ($plan->type === plan_manager::TYPE_ALLACCESS) {
            $points[] = str_replace('{$a}', $total, $text[$total === 1 ? 'tipps_plans_course' : 'tipps_plans_allcourses']);
            $points[] = $text['tipps_plans_newcourses'];
        } else if ($total) {
            [$insql, $params] = $DB->get_in_or_equal(array_values($plan->courseids));
            $names = $DB->get_records_select_menu('course', "id $insql AND visible = 1", $params, 'sortorder', 'id, fullname');
            foreach (array_slice($names, 0, self::MAX_COURSES) as $name) {
                $points[] = format_string($name);
            }
            if (count($names) > self::MAX_COURSES) {
                $points[] = get_string('andmore', 'local_lmssub', count($names) - self::MAX_COURSES);
            }
        }
        if ((int) $plan->gracedays > 0) {
            $points[] = get_string('feature_grace', 'local_lmssub', (int) $plan->gracedays);
        }
        return [$subtitle, $points];
    }

    /**
     * The plan with the most live subscriptions. 0 when nobody has subscribed or two plans share the first place.
     *
     * @param int[] $planids
     * @return int
     */
    protected static function most_popular(array $planids): int {
        global $DB;

        if (count($planids) < 2) {
            return 0;
        }
        [$planin, $params] = $DB->get_in_or_equal($planids, SQL_PARAMS_NAMED, 'plan');
        [$statusin, $statusparams] = $DB->get_in_or_equal(subscription_manager::LIVE_STATUSES, SQL_PARAMS_NAMED, 'status');
        $counts = $DB->get_records_sql_menu("SELECT planid, COUNT(id)
                                               FROM {local_lmssub_sub}
                                              WHERE planid $planin AND status $statusin
                                           GROUP BY planid", $params + $statusparams);
        if (!$counts) {
            return 0;
        }
        $first = array_keys($counts, max($counts));
        return count($first) === 1 ? (int) $first[0] : 0;
    }

    /**
     * The duration closest to the wanted one.
     *
     * @param int[] $available
     * @param int $days
     * @return int
     */
    protected static function closest(array $available, int $days): int {
        usort($available, fn($a, $b) => [abs($a - $days), $a] <=> [abs($b - $days), $b]);
        return $available[0];
    }

    /**
     * Saving in percent against the daily rate of the plan's shortest duration.
     *
     * @param array $bydays days => price, shortest first
     * @param int $days
     * @return int 0 when too small to show
     */
    protected static function saving(array $bydays, int $days): int {
        $shortest = array_key_first($bydays);
        $baserate = $bydays[$shortest]->amount / $shortest;
        if ($days === $shortest || $baserate <= 0) {
            return 0;
        }
        $saving = (int) floor((1 - ($bydays[$days]->amount / $days) / $baserate) * 100);
        return $saving >= self::MIN_SAVING ? $saving : 0;
    }

    /**
     * A price, without the decimals when they are zero.
     *
     * @param \stdClass $price
     * @return string
     */
    protected static function amount(\stdClass $price): string {
        $amount = plan_manager::format_amount((int) $price->amount, $price->currency);
        return (int) $price->amount % 100 === 0 ? preg_replace('/[.,]00(?=\D*$)/u', '', $amount) : $amount;
    }

    /**
     * A price with its duration, for other parts of the landing page: "₹500 / 1 month".
     *
     * @param \stdClass $price
     * @return string
     */
    public static function price(\stdClass $price): string {
        if (plan_manager::prices_hidden()) {
            return get_string('pricehidden', 'local_lmssub');
        }
        return self::amount($price) . ' / ' . self::duration(max(1, (int) $price->durationdays));
    }

    /**
     * Name of a duration: "1 month", "6 months", "45 days".
     *
     * @param int $days
     * @return string
     */
    protected static function duration(int $days): string {
        $months = $days === 365 ? 12 : $days / 30;
        if (!is_int($months)) {
            return get_string('duration_days', 'local_lmssub', $days);
        }
        return $months === 1 ? get_string('duration_onemonth', 'local_lmssub')
            : get_string('duration_months', 'local_lmssub', $months);
    }
}
