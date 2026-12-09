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

namespace theme_eadtraining\output\mod_quiz;

use html_writer;
use mod_quiz\structure;
use question_bank;

/**
 * Quiz Questions page (mod/quiz/edit.php): one toolbar row (questions and total marks, Shuffle, Repaginate, Select
 * multiple items, Maximum grade), question-type tiles when the quiz is empty, a type badge and an edit button on each
 * question row. The question list itself, its ids, data attributes, forms and core's JavaScript (drag and drop,
 * marks, delete, add menus) are core's; amd/src/quiz_edit.js adds "Add question to this page" and the inline marks.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class edit_renderer extends \mod_quiz\output\edit_renderer {

    /** @var string[] Question types shown first in the empty state, in this order (others enabled follow). */
    const PREFERRED_QTYPES = ['multichoice', 'truefalse', 'shortanswer', 'match', 'essay', 'numerical'];

    /**
     * The Questions page.
     *
     * @param \mod_quiz\quiz_settings $quizobj
     * @param structure $structure
     * @param \core_question\local\bank\question_edit_contexts $contexts
     * @param \moodle_url $pageurl
     * @param array $pagevars
     * @return string
     */
    public function edit_page(
        \mod_quiz\quiz_settings $quizobj,
        structure $structure,
        \core_question\local\bank\question_edit_contexts $contexts,
        \moodle_url $pageurl,
        array $pagevars,
    ) {
        $output = '';
        // The page title is in the header card (theme_eadtraining\output\quiz_header); kept for screen readers.
        $output .= html_writer::tag('h2', get_string('questions', 'quiz'), ['class' => 'visually-hidden']);
        $output .= $this->quiz_state_warnings($structure);

        $output .= html_writer::start_div('mod_quiz-edit-top-controls');
        $output .= html_writer::start_div('tq-toolbar', ['role' => 'group',
            'aria-label' => get_string('quiztoolbar', 'theme_eadtraining')]);

        $output .= html_writer::div($this->quiz_information($structure) . $this->total_marks($quizobj->get_quiz()),
            'tq-toolbar__stats');

        $output .= html_writer::start_div('mod_quiz-edit-action-buttons btn-group edit-toolbar tq-toolbar__actions',
            ['role' => 'group']);
        $output .= $this->shuffle_proxy($structure);
        $output .= $this->repaginate_button($structure, $pageurl);
        $output .= $this->selectmultiple_button($structure);
        $output .= html_writer::end_div();

        $output .= $this->maximum_grade_input($structure, $pageurl);
        $output .= html_writer::end_div();

        $output .= $this->selectmultiple_controls($structure);
        $output .= html_writer::end_div();

        if ($structure->get_question_count() == 0 && $structure->can_be_edited()) {
            $output .= $this->empty_state($structure, $pageurl, $pagevars);
        }

        // Show the questions organised into sections and pages (core's markup).
        $output .= $this->start_section_list($structure);
        foreach ($structure->get_sections() as $section) {
            $output .= $this->start_section($structure, $section);
            $output .= $this->questions_in_section($structure, $section, $contexts, $pagevars, $pageurl);
            if ($structure->is_last_section($section)) {
                $output .= html_writer::start_div('last-add-menu');
                $output .= html_writer::tag('span', $this->add_menu_actions($structure, 0, $pageurl, $contexts, $pagevars),
                    ['class' => 'add-menu-outer pe-3']);
                $output .= html_writer::end_div();
            }
            $output .= $this->end_section();
        }
        $output .= $this->end_section_list();

        $this->initialise_editing_javascript($structure, $contexts, $pagevars, $pageurl);

        if ($structure->can_be_edited()) {
            $thiscontext = $contexts->lowest();
            $this->page->requires->js_call_amd('mod_quiz/modal_quiz_question_bank', 'init', [
                $thiscontext->id,
                $quizobj->get_cm()->id,
                $quizobj->get_cm()->id,
                $quizobj->get_courseid(),
            ]);
            $this->page->requires->js_call_amd('mod_quiz/modal_add_random_question', 'init', [
                $thiscontext->id,
                $quizobj->get_cm()->id,
                $pagevars['cat'],
                $pageurl->out_as_local_url(true),
                $pageurl->param('cmid'),
                \core\plugininfo\qbank::is_plugin_enabled(\qbank_managecategories\helper::PLUGINNAME),
                $quizobj->get_courseid(),
            ]);
            $output .= $this->question_chooser();
            $this->page->requires->js_call_amd('theme_eadtraining/quiz_edit', 'init', [[
                'addtopage' => get_string('quizaddtopage', 'theme_eadtraining'),
                'addtopagen' => get_string('quizaddtopagen', 'theme_eadtraining', '{page}'),
            ]]);
        }
        return $output;
    }

    /**
     * Shuffle questions in the toolbar. Core's checkbox stays in the first section's heading (its JavaScript reads the
     * section from there); this switch mirrors it (amd/src/quiz_edit.js). Only for a quiz with one section: with
     * several, each section heading keeps its own.
     *
     * @param structure $structure
     * @return string
     */
    protected function shuffle_proxy(structure $structure): string {
        $sections = $structure->get_sections();
        if (count($sections) != 1) {
            return '';
        }
        $section = reset($sections);
        $attributes = ['type' => 'checkbox', 'id' => 'tq-shuffle', 'class' => 'form-check-input',
            'role' => 'switch', 'data-target' => 'shuffle-' . $section->id];
        if (!$structure->can_be_edited()) {
            $attributes['disabled'] = 'disabled';
        }
        if ($section->shufflequestions) {
            $attributes['checked'] = 'checked';
        }
        return html_writer::div(html_writer::empty_tag('input', $attributes)
            . html_writer::label(get_string('shufflequestions', 'quiz'), 'tq-shuffle', false, ['class' => 'form-check-label']),
            'form-check form-switch tq-toolbar__shuffle');
    }

    /**
     * Repaginate: disabled while the quiz has no questions.
     *
     * @param structure $structure
     * @param \moodle_url $pageurl
     * @return string
     */
    protected function repaginate_button(structure $structure, \moodle_url $pageurl) {
        $html = parent::repaginate_button($structure, $pageurl);
        if ($structure->get_question_count() == 0 && strpos($html, 'disabled=') === false) {
            $html = str_replace('<input ', '<input disabled="disabled" ', $html);
        }
        return $html;
    }

    /**
     * Select multiple items: disabled while the quiz has no questions.
     *
     * @param structure $structure
     * @return string
     */
    protected function selectmultiple_button(structure $structure) {
        $html = parent::selectmultiple_button($structure);
        if ($structure->get_question_count() == 0 && strpos($html, 'disabled=') === false) {
            $html = str_replace('<button ', '<button disabled="disabled" ', $html);
        }
        return $html;
    }

    /**
     * Empty quiz: a tile per enabled question type, opening its editor at once (the link core's question type chooser
     * submits), then From question bank and Random question (core's dialogues, opened by their data-action within a
     * .menu as from the Add menu), Add a section heading and Import questions.
     *
     * @param structure $structure
     * @param \moodle_url $pageurl
     * @param array $pagevars
     * @return string
     */
    protected function empty_state(structure $structure, \moodle_url $pageurl, array $pagevars): string {
        $categoryid = question_get_category_id_from_pagevars($pagevars);
        $params = [
            'courseid' => $this->page->course->id,
            'cmid' => $structure->get_cmid(),
            'category' => $categoryid,
            'returnurl' => $pageurl->out_as_local_url(false, ['addonpage' => 0]),
            'appendqnumstring' => 'addquestion',
        ];

        $qtypes = [];
        foreach (question_bank::get_creatable_qtypes() as $name => $qtype) {
            if ($qtype->is_real_question_type()) {
                $qtypes[$name] = $qtype;
            }
        }
        uksort($qtypes, function($a, $b) {
            $pa = array_search($a, self::PREFERRED_QTYPES);
            $pb = array_search($b, self::PREFERRED_QTYPES);
            $pa = $pa === false ? 99 : $pa;
            $pb = $pb === false ? 99 : $pb;
            return $pa <=> $pb ?: strcmp($a, $b);
        });

        $tiles = [];
        foreach ($qtypes as $name => $qtype) {
            $tiles[] = [
                'name' => $qtype->local_name(),
                'url' => (new \moodle_url('/question/bank/editquestion/question.php', $params + ['qtype' => $name]))->out(false),
                'icon' => $this->pix_icon('icon', '', $qtype->plugin_name(), ['class' => 'tq-tile__icon']),
                'preferred' => in_array($name, self::PREFERRED_QTYPES),
            ];
        }

        $data = [
            'tiles' => array_values(array_filter($tiles, fn($t) => $t['preferred'])),
            'moretiles' => array_values(array_filter($tiles, fn($t) => !$t['preferred'])),
            'bankurl' => $pageurl->out(false),
            'bankheader' => get_string('addquestionfrombankatend', 'quiz'),
            'canrandom' => $structure->can_add_random_questions(),
            'randomurl' => (new \moodle_url('/mod/quiz/edit.php', ['cmid' => $structure->get_cmid(),
                'appendqnumstring' => 'addarandomquestion',
                'returnurl' => new \moodle_url('/mod/quiz/edit.php', ['cmid' => $structure->get_cmid()])]))->out(false),
            'randomheader' => get_string('addrandomquestionatend', 'quiz'),
            'importurl' => (new \moodle_url('/question/bank/importquestions/import.php',
                ['cmid' => $structure->get_cmid()]))->out(false),
        ];
        $data['hasmoretiles'] = !empty($data['moretiles']);
        return $this->render_from_template('theme_eadtraining/quiz_edit_empty', $data);
    }

    /**
     * The question's name: its type as a badge, then the name (linked to its editor). The edit button is in the row's
     * actions (get_action_icon()).
     *
     * @param structure $structure
     * @param int $slot
     * @param \moodle_url $pageurl
     * @return string
     */
    public function question_name(structure $structure, $slot, $pageurl) {
        $question = $structure->get_question_in_slot($slot);
        if (!question_bank::is_qtype_usable($question->qtype)) {
            return parent::question_name($structure, $slot, $pageurl);
        }
        $qtype = question_bank::get_qtype($question->qtype, false);
        $namestr = $qtype->local_name();
        $icon = $this->pix_icon('icon', $namestr, $qtype->plugin_name(), ['title' => $namestr,
            'class' => 'activityicon', 'alt' => $namestr]);
        $badge = html_writer::span($namestr, 'badge tq-qtype', ['aria-hidden' => 'true']);
        $name = html_writer::tag('span', quiz_question_tostring($question), ['class' => 'instancename']);
        $title = shorten_text(format_string($question->name), 100);

        if (question_has_capability_on($question->questionid, 'edit')) {
            $name = html_writer::link($this->edit_url($structure, $slot, $pageurl), $name,
                ['title' => get_string('editquestion', 'quiz') . ' ' . $title]);
        }
        return $icon . $badge . $name;
    }

    /**
     * Preview, then Edit, then Delete, then the marks (core's order, with Edit added).
     *
     * @param structure $structure
     * @param int $slot
     * @param \moodle_url $pageurl
     * @return string
     */
    public function get_action_icon(structure $structure, int $slot, \moodle_url $pageurl): string {
        $html = parent::get_action_icon($structure, $slot, $pageurl);
        $question = $structure->get_question_in_slot($slot);
        if ($structure->get_slot_by_number($slot)->random || !question_bank::is_qtype_usable($question->qtype)
                || !question_has_capability_on($question->questionid, 'edit')) {
            return $html;
        }
        $title = get_string('editquestion', 'quiz');
        $edit = html_writer::link($this->edit_url($structure, $slot, $pageurl), $this->pix_icon('t/edit', $title),
            ['title' => $title, 'class' => 'tq-edit']);
        // After the preview icon (when there is one), before delete.
        $pos = strpos($html, 'editing_delete');
        if ($pos !== false && ($start = strrpos(substr($html, 0, $pos), '<a ')) !== false) {
            return substr($html, 0, $start) . $edit . substr($html, $start);
        }
        return $edit . $html;
    }

    /**
     * The question's editor, returning to this page.
     *
     * @param structure $structure
     * @param int $slot
     * @param \moodle_url $pageurl
     * @return \moodle_url
     */
    protected function edit_url(structure $structure, int $slot, \moodle_url $pageurl): \moodle_url {
        return new \moodle_url('/question/bank/editquestion/question.php', [
            'returnurl' => $pageurl->out_as_local_url(),
            'cmid' => $structure->get_cmid(),
            'id' => $structure->get_question_in_slot($slot)->questionid,
        ]);
    }
}
