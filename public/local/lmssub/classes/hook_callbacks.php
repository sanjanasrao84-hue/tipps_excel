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

use core\hook\navigation\primary_extend;

/**
 * Hook callbacks.
 *
 * @package    local_lmssub
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {

    /**
     * Adds "Subscription plans" to the top menu for logged in learners.
     *
     * @param primary_extend $hook
     */
    public static function primary_extend(primary_extend $hook): void {
        if (during_initial_install() || !isloggedin() || isguestuser() || !plan_manager::get_enabled_types()) {
            return;
        }
        $hook->get_primaryview()->add(get_string('subscriptionplans', 'local_lmssub'),
            new \moodle_url('/local/lmssub/index.php'), \navigation_node::TYPE_ROOTNODE, null, 'local_lmssub_plans');
    }

    /**
     * The section "Subscription plans" of the course settings: the plans that open the course, each with a link to change
     * it, for those who manage plans. A new course has none yet. The course's own subscription setting ("Excluded from full
     * subscription") is moved here from its custom field section, so that the page has one section about subscriptions.
     *
     * @param \core_course\hook\after_form_definition $hook
     */
    public static function course_form(\core_course\hook\after_form_definition $hook): void {
        global $OUTPUT;
        $course = $hook->formwrapper->get_course();
        if (empty($course->id) || $course->id == SITEID
                || !has_capability('local/lmssub:manageplans', \context_system::instance())) {
            return;
        }
        $types = plan_manager::get_types();
        $plans = [];
        foreach (plan_manager::plans_covering_course((int) $course->id) as $planid) {
            $plan = plan_manager::get_plan($planid);
            if (!empty($plan->bundlekey)) {
                continue; // A bundle a learner put together: not a plan on sale.
            }
            $others = count(plan_manager::courses_for_plan($planid)) - 1;
            $plans[] = [
                'name' => format_string($plan->name),
                'type' => $types[$plan->type] ?? $plan->type,
                'prices' => array_values(array_map(fn($price) => plan_manager::duration_label((int) $price->durationdays) . ': '
                    . plan_manager::format_amount((int) $price->amount, $price->currency), plan_manager::get_prices($planid))),
                'active' => (bool) $plan->active,
                'others' => $others > 0 ? $others : 0,
                'editurl' => (new \moodle_url('/local/lmssub/editplan.php',
                    ['id' => $planid, 'returncourse' => $course->id]))->out(false),
            ];
        }
        $hook->mform->addElement('header', 'lmssubplanshdr', get_string('subscriptionplans', 'local_lmssub'));
        $hook->mform->addElement('html', $OUTPUT->render_from_template('local_lmssub/course_plans', [
            'plans' => $plans,
            'hasplans' => (bool) $plans,
            'addurl' => plan_manager::get_enabled_types()
                ? (new \moodle_url('/local/lmssub/editplan.php', ['returncourse' => $course->id]))->out(false) : '',
        ]));
        self::move_exclusion_field($hook->mform);
    }

    /**
     * Moves the field "Excluded from full subscription", with its description, to the end of the form, and takes away the
     * section it was in when nothing else is left there.
     *
     * @param \MoodleQuickForm $mform
     */
    private static function move_exclusion_field(\MoodleQuickForm $mform): void {
        $name = 'customfield_' . plan_manager::EXCLUSION_FIELD;
        if (!$mform->elementExists($name)) {
            return; // Not shown to this user, or deleted.
        }
        $section = '';
        foreach ($mform->_elements as $element) {
            if ($element->getName() === $name) {
                break;
            }
            if ($element->getType() === 'header') {
                $section = (string) $element->getName();
            }
        }
        foreach ([$name, $name . '_static'] as $moved) {
            if ($mform->elementExists($moved)) {
                $element = $mform->removeElement($moved, false);
                $mform->addElement($element);
            }
        }
        // Only a section of custom fields, and only an empty one: the next element is another section.
        if (!str_starts_with($section, 'category_')) {
            return;
        }
        $previous = '';
        foreach ($mform->_elements as $element) {
            if ($previous === $section) {
                if ($element->getType() === 'header') {
                    $mform->removeElement($section);
                }
                return;
            }
            $previous = (string) $element->getName();
        }
    }
}
