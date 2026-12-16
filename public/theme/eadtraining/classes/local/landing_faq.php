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
 * The frequently asked questions of the landing page, managed by the admin in landingfaculty.php.
 *
 * Kept in order, as JSON, in the setting theme_eadtraining/landingfaq: a list of [show, question, answer]. Until the
 * admin saves it for the first time, the questions of the design are shown (tipps_faq_* in
 * _editor/model/_assets/lang/en.php). The heading is one of the landing_texts.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_faq {

    /** @var string Setting of theme_eadtraining that holds the questions. */
    const SETTING = 'landingfaq';

    /** @var string Text key of the heading (landing_texts). */
    const HEADING = 'tipps_faq_title';

    /** @var int Longest question, in characters. */
    const MAX_QUESTION = 300;

    /** @var int Longest answer, in characters. */
    const MAX_ANSWER = 3000;

    /**
     * All questions in order, also the ones not shown.
     *
     * @param array $text strings of the section models, with the admin's changes
     * @return array list of [show, question, answer]
     */
    public static function items(array $text): array {
        $saved = json_decode((string) get_config('theme_eadtraining', self::SETTING), true);
        if (is_array($saved)) {
            return $saved;
        }
        $items = [];
        for ($i = 1; isset($text["tipps_faq_{$i}_q"]); $i++) {
            $items[] = ['show' => true, 'question' => $text["tipps_faq_{$i}_q"], 'answer' => $text["tipps_faq_{$i}_a"]];
        }
        return $items;
    }

    /**
     * Saves the questions: what is not posted is removed. A question without an answer (or the other way round) is kept
     * but not shown.
     *
     * @param array $posted list of [show, question, answer, order]
     * @return int how many are incomplete
     */
    public static function save(array $posted): int {
        $items = [];
        $incomplete = 0;
        foreach ($posted as $row) {
            if (!is_array($row)) {
                continue;
            }
            $question = preg_replace('/\s+/u', ' ', clean_param((string) ($row['question'] ?? ''), PARAM_TEXT));
            $question = \core_text::substr(trim($question), 0, self::MAX_QUESTION);
            $answer = str_replace(["\r\n", "\r"], "\n", clean_param((string) ($row['answer'] ?? ''), PARAM_TEXT));
            $answer = \core_text::substr(trim($answer), 0, self::MAX_ANSWER);
            if ($question === '' && $answer === '') {
                continue;
            }
            $complete = $question !== '' && $answer !== '';
            $incomplete += (int) !$complete;
            $items[] = [
                'order' => clean_param($row['order'] ?? 0, PARAM_INT),
                'show' => $complete && !empty($row['show']),
                'question' => $question,
                'answer' => $answer,
            ];
        }
        usort($items, fn($a, $b) => $a['order'] <=> $b['order']);
        foreach ($items as &$item) {
            unset($item['order']);
        }
        unset($item);
        set_config(self::SETTING, json_encode($items, JSON_UNESCAPED_UNICODE), 'theme_eadtraining');
        return $incomplete;
    }

    /**
     * Context of theme_eadtraining/landing_faq; null when no question is shown.
     *
     * @param array $text strings of the section models, with the admin's changes
     * @return array|null
     */
    public static function export(array $text): ?array {
        $items = [];
        foreach (self::items($text) as $item) {
            if ($item['show']) {
                $items[] = ['question' => $item['question'], 'answer' => nl2br(s($item['answer']))];
            }
        }
        return $items ? ['title' => $text[self::HEADING], 'items' => $items] : null;
    }

    /**
     * Context of the admin form (theme_eadtraining/landingfaculty_faq).
     *
     * @return array
     */
    public static function export_form(): array {
        $originals = landing_texts::model_texts();
        $text = array_merge($originals, landing_texts::changed());
        $rows = [];
        foreach (self::items($text) as $i => $item) {
            $rows[] = $item + self::row((string) $i, $i + 1);
        }
        return [
            'heading' => $text[self::HEADING],
            'originalheading' => $originals[self::HEADING],
            'items' => $rows,
            // Copied by the Add question button, which fills in the index.
            'blank' => ['show' => true, 'question' => '', 'answer' => ''] + self::row('INDEX', 0),
        ];
    }

    /**
     * What every row of the form has.
     *
     * @param string $index
     * @param int $order
     * @return array
     */
    protected static function row(string $index, int $order): array {
        return ['index' => $index, 'order' => $order, 'maxquestion' => self::MAX_QUESTION, 'maxanswer' => self::MAX_ANSWER];
    }
}
