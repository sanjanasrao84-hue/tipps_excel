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
 * The footer columns of the landing page. Their texts and links are among the texts of the page (landing_texts).
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_footer {

    /** @var array[] Column => its links. The address of a link is the text with _link after its key. */
    const COLUMNS = [
        'platform' => ['tipps_footer_updates', 'tipps_footer_video', 'tipps_footer_guides', 'tipps_footer_therapyhub'],
        'resources' => ['tipps_footer_manuals', 'tipps_footer_ai', 'tipps_verify'],
    ];

    /**
     * Context of theme_eadtraining/landing_footer, whose output has to go through landing_texts::remove_hidden().
     *
     * @param string[] $text key => text, with the admin's changes
     * @return array
     */
    public static function export(array $text): array {
        $original = landing_texts::model_texts();
        // A wrong address gives way to the one of the code.
        $links = fn($keys) => array_map(fn($key) => [
            'label' => $text[$key],
            'url' => landing_sections::url($text["{$key}_link"]) ?? landing_sections::url($original["{$key}_link"]),
        ], $keys);
        $columns = [];
        foreach (self::COLUMNS as $column => $keys) {
            $columns[] = ['heading' => $text["tipps_footer_{$column}"], 'links' => $links($keys)];
        }
        return [
            'about' => $text['tipps_footer_about'],
            'columns' => $columns,
        ];
    }
}
