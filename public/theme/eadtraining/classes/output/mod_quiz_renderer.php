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

use mod_quiz\output\view_page;
use moodle_url;

/**
 * Quiz overview page (mod/quiz/view.php) for those who manage the quiz: an empty state with Add question when it has
 * no questions, a "Before you publish" checklist, an "At a glance" card and quick actions
 * (templates/quiz_overview.mustache). Preview quiz, Previous / Next and the tabs are in the header card
 * (quiz_header). Core's attempt summary, override links and attempt list stay as they are. Students get core's page.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_quiz_renderer extends \mod_quiz\output\renderer {

    /**
     * The view page.
     *
     * @param \stdClass $course
     * @param \stdClass $quiz
     * @param \cm_info|\stdClass $cm
     * @param \context_module $context
     * @param view_page $viewobj
     * @return string
     */
    public function view_page($course, $quiz, $cm, $context, $viewobj) {
        if (!$viewobj->canedit || !quiz_header::applies($this->page)) {
            return parent::view_page($course, $quiz, $cm, $context, $viewobj);
        }
        global $DB, $USER;
        $cminfo = get_fast_modinfo($course)->get_cm($cm->id);
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id);
        $questioncount = $quizobj->get_structure()->get_question_count();
        [$statuskey, $statuslabel, $isopen] = quiz_header::status($quiz, $cminfo);
        $previewed = $DB->record_exists('quiz_attempts', ['quiz' => $quiz->id, 'userid' => $USER->id, 'preview' => 1]);

        $checks = [
            ['label' => get_string('quizcheck_created', 'theme_eadtraining'), 'done' => true],
            ['label' => get_string('quizcheck_open', 'theme_eadtraining'), 'done' => $isopen],
            ['label' => get_string('quizcheck_questions', 'theme_eadtraining'), 'done' => $questioncount > 0],
            ['label' => get_string('quizcheck_previewed', 'theme_eadtraining'), 'done' => $previewed],
        ];
        $done = count(array_filter(array_column($checks, 'done')));

        $editurl = new moodle_url('/mod/quiz/edit.php', ['cmid' => $cm->id]);
        $data = [
            'empty' => $questioncount == 0,
            'addquestionurl' => $editurl->out(false),
            'frombankurl' => $editurl->out(false) . '#tq-frombank',
            'importurl' => (new moodle_url('/question/bank/importquestions/import.php', ['cmid' => $cm->id]))->out(false),
            'checks' => $checks,
            'checksdone' => get_string('quizchecklistdone', 'theme_eadtraining', ['done' => $done, 'total' => count($checks)]),
            'statuskey' => $statuskey,
            'status' => $statuslabel,
            'grademethod' => quiz_get_grading_option_name($quiz->grademethod),
            'maxgrade' => quiz_format_grade($quiz, $quiz->grade),
            'questioncount' => $questioncount,
            'totalmarks' => quiz_format_grade($quiz, $quiz->sumgrades),
            'settingsurl' => (new moodle_url('/course/modedit.php', ['update' => $cm->id, 'return' => 1]))->out(false),
            'resultsurl' => (new moodle_url('/mod/quiz/report.php', ['id' => $cm->id, 'mode' => 'overview']))->out(false),
            'bankurl' => (new moodle_url('/question/edit.php', ['cmid' => $cm->id]))->out(false),
            'courseurl' => course_get_url($course, $cminfo->sectionnum)->out(false),
            'canviewreports' => has_capability('mod/quiz:viewreports', $context),
            // Core's own parts: access rules, attempts summary and override links, results, attempts list.
            'info' => $this->view_information($quiz, $cm, $context, $viewobj->infomessages),
            'results' => $this->view_result_info($quiz, $context, $cm, $viewobj)
                . $this->render($viewobj->attemptslist) . $this->access_messages($viewobj->preventmessages),
        ];
        return $this->render_from_template('theme_eadtraining/quiz_overview', $data);
    }
}
