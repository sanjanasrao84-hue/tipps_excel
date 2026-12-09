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

namespace theme_eadtraining\output;

use cm_info;
use moodle_page;
use moodle_url;

/**
 * Compact header card of the quiz pages a teacher manages (mod/quiz/view.php and edit.php): breadcrumb, icon, title,
 * Quiz tag, open / closed status, Course index, Previous / Next, Preview quiz and the activity tabs, all in one card
 * (templates/quiz_header.mustache). It replaces the page header, the linear navigation and the separate tab bar
 * (layout/drawers.php). Students and other quiz pages keep the standard header.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_header {

    /** @var string[] Page types that get the compact header. */
    const PAGETYPES = ['mod-quiz-view', 'mod-quiz-edit'];

    /**
     * Whether this page gets the compact header: a quiz overview or Questions page, for someone who manages the quiz.
     *
     * @param moodle_page $page
     * @return bool
     */
    public static function applies(moodle_page $page): bool {
        return in_array($page->pagetype, self::PAGETYPES, true) && $page->cm && $page->cm->modname === 'quiz'
            && has_capability('mod/quiz:manage', $page->context);
    }

    /**
     * The quiz's status for students: open, closed, not open yet or hidden.
     *
     * @param \stdClass $quiz quiz record
     * @param cm_info $cm
     * @return array [key, label, open to students (bool)]
     */
    public static function status(\stdClass $quiz, cm_info $cm): array {
        $now = time();
        if (!$cm->visible) {
            $key = 'hidden';
        } else if ($quiz->timeopen && $quiz->timeopen > $now) {
            $key = 'notopen';
        } else if ($quiz->timeclose && $quiz->timeclose < $now) {
            $key = 'closed';
        } else {
            $key = 'open';
        }
        return [$key, get_string('quizstatus_' . $key, 'theme_eadtraining'), $key === 'open'];
    }

    /**
     * The activities before and after this one, as the "Up next" bar picks them (visible, with a page of their own).
     *
     * @param cm_info $cm
     * @return array [previous cm_info|null, next cm_info|null]
     */
    public static function adjacent(cm_info $cm): array {
        $previous = $next = null;
        $passed = false;
        foreach (get_fast_modinfo($cm->course)->get_cms() as $mod) {
            if ($mod->id == $cm->id) {
                $passed = true;
                continue;
            }
            if (!$mod->uservisible || $mod->is_stealth() || empty($mod->url) || !$mod->is_of_type_that_can_display()) {
                continue;
            }
            if (!$passed) {
                $previous = $mod;
            } else {
                $next = $mod;
                break;
            }
        }
        return [$previous, $next];
    }

    /**
     * The header card's HTML.
     *
     * @param moodle_page $page
     * @param \core_renderer $output
     * @param array|false $tabs the activity tabs (secondary navigation, core\navigation\output\more_menu exported)
     * @param bool $hascourseindex whether the page has the course index drawer
     * @return string
     */
    public static function render(moodle_page $page, \core_renderer $output, $tabs, bool $hascourseindex): string {
        global $DB;
        $cm = $page->cm;
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id);
        [$statuskey, $statuslabel] = self::status($quiz, $cm);
        [$previous, $next] = self::adjacent($cm);

        $data = [
            'breadcrumb' => empty($page->layout_options['nonavbar']) ? $output->navbar() : '',
            'iconurl' => $cm->get_icon_url()->out(false),
            'title' => format_string($cm->name, true, ['context' => $page->context]),
            'modname' => get_string('modulename', 'quiz'),
            'statuskey' => $statuskey,
            'status' => $statuslabel,
            'hascourseindex' => $hascourseindex,
            'tabs' => $tabs ?: false,
        ];
        if ($previous) {
            $data['previous'] = [
                'url' => (new moodle_url($previous->url, ['forceview' => 1]))->out(false),
                'label' => get_string('upnext_previous', 'theme_eadtraining', $previous->get_formatted_name()),
            ];
        }
        if ($next) {
            $data['next'] = [
                'url' => (new moodle_url($next->url, ['forceview' => 1]))->out(false),
                'label' => get_string('upnext_next', 'theme_eadtraining', $next->get_formatted_name()),
            ];
        }

        // Preview quiz: core's start attempt button (its preflight check and secure-window rules), only once the quiz
        // has questions.
        if (has_capability('mod/quiz:preview', $page->context)) {
            if ($quizobj->has_questions()) {
                $access = $quizobj->get_access_manager(time());
                $popup = $access->attempt_must_be_in_popup();
                $quizrenderer = $page->get_renderer('mod_quiz');
                $data['preview'] = $quizrenderer->start_attempt_button(get_string('previewquizstart', 'quiz'),
                    $quizobj->start_attempt_url(), null, $popup, $popup ? $access->get_popup_options() : null);
            } else {
                $data['previewdisabled'] = true;
            }
        }
        return $output->render_from_template('theme_eadtraining/quiz_header', $data);
    }
}
