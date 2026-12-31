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

/**
 * The courses for one role on the landing page: the Psychologist's in the psychotherapy hub, with their details, and the
 * Practitioner's, whose guidelines are on the Guidelines page.
 *
 * As the recommendations on My courses (home_feed::for_role()): the courses of the role's Course level, then those a
 * subscription plan on sale gives the role in. An All access plan decides only for a course no other plan sells.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_rolecourses {

    /** @var int Longest description on a card, in characters. */
    const ABOUT = 400;

    /** @var int Topics listed on a card. */
    const TOPICS = 6;

    /**
     * The cards of the role's courses, with details.
     *
     * @param string $shortname short name of the role
     * @param array $levelcards course_card::export() of the courses of its level
     * @param array $cards those of all courses on the landing page
     * @return array list of cards with about, topics, hastopics, more and price added
     */
    public static function export(string $shortname, array $levelcards, array $cards): array {
        $plans = self::plans($shortname);
        return array_map(fn($card) => self::details($card, $plans[$card['id']] ?? null), self::add($levelcards, $cards, $plans));
    }

    /**
     * The cards of the role's courses, as they are.
     *
     * @param string $shortname short name of the role
     * @param array $levelcards course_card::export() of the courses of its level
     * @param array $cards those of all courses on the landing page
     * @return array list of cards
     */
    public static function courses(string $shortname, array $levelcards, array $cards): array {
        return self::add($levelcards, $cards, self::plans($shortname));
    }

    /**
     * Adds the courses the plans sell to those of the level.
     *
     * @param array $levelcards
     * @param array $cards
     * @param array $plans plans()
     * @return array
     */
    protected static function add(array $levelcards, array $cards, array $plans): array {
        $ids = array_column($levelcards, 'id');
        foreach ($cards as $card) {
            if (isset($plans[$card['id']]) && !in_array($card['id'], $ids)) {
                $levelcards[] = $card;
            }
        }
        return $levelcards;
    }

    /**
     * The plan that sells each course for the role.
     *
     * @param string $shortname
     * @return \stdClass[] course id => plan, the cheapest one
     */
    protected static function plans(string $shortname): array {
        global $DB;

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => $shortname]);
        if (!$roleid || !class_exists('\local_lmssub\plan_manager') || !get_config('local_lmssub', 'version')) {
            return [];
        }
        $single = $all = $sold = [];
        foreach (\local_lmssub\plan_manager::get_purchasable_plans() as $plan) {
            $allaccess = $plan->type === \local_lmssub\plan_manager::TYPE_ALLACCESS;
            $sold += $allaccess ? [] : $plan->courseids;
            if (!in_array($roleid, \local_lmssub\access_engine::roles_for_plan($plan))) {
                continue;
            }
            $plan->lowest = array_reduce($plan->prices,
                fn($low, $price) => !$low || $price->amount < $low->amount ? $price : $low);
            foreach (array_keys($plan->courseids) as $courseid) {
                if ($allaccess) {
                    $all[$courseid] ??= $plan;
                } else if (!isset($single[$courseid]) || $plan->lowest->amount < $single[$courseid]->lowest->amount) {
                    $single[$courseid] = $plan;
                }
            }
        }
        return $single + array_diff_key($all, $sold);
    }

    /**
     * Adds the details of the course to its card.
     *
     * @param array $card
     * @param \stdClass|null $plan
     * @return array
     */
    protected static function details(array $card, ?\stdClass $plan): array {
        $course = get_course($card['id']);
        $context = \context_course::instance($course->id);
        $about = trim(html_to_text(format_text((string) $course->summary, $course->summaryformat, ['context' => $context]), 0, false));

        // The page is public: no hidden or restricted section.
        $topics = [];
        foreach (get_fast_modinfo($course)->get_section_info_all() as $section) {
            if ($section->section && $section->visible && !$section->availability && !$section->component
                    && trim((string) $section->name) !== '') {
                $topics[] = format_string($section->name, true, ['context' => $context]);
            }
        }
        $more = count($topics) - self::TOPICS;
        if ($plan && empty($card['enrolled'])) {
            // Enroll now: the plan with this price, its details and the way to the payment.
            $label = get_string('coursecard_enrol', 'theme_eadtraining');
            $card['action'] = ['label' => $label, 'primary' => true,
                'arialabel' => get_string('coursecard_action', 'theme_eadtraining',
                    (object) ['action' => $label, 'course' => strip_tags($card['fullname'])]),
                'url' => (new \moodle_url('/local/lmssub/plan.php',
                ['priceid' => $plan->lowest->id, 'courseid' => $course->id]))->out(false)] + ($card['action'] ?: []);
        }
        return [
            'about' => s(shorten_text($about, self::ABOUT)),
            'topics' => array_slice($topics, 0, self::TOPICS),
            'hastopics' => (bool) $topics,
            'more' => $more > 0 ? "+$more" : '',
            'price' => $plan ? landing_plans::price($plan->lowest) : '',
        ] + $card;
    }
}
