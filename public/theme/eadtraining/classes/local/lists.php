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
 * The admin lists of our own plugins (plans, subscribers, feed posts, banners...): one look, one Actions menu.
 *
 * A list is a table inside div.lms-list (styles: local/lmssub/styles.css, loaded on every page). On phones each row is a
 * card, its values labelled with the column headings.
 *
 * @package    theme_eadtraining
 * @copyright  2027 EAD Training
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lists {
    /**
     * A table as a list.
     *
     * @param \html_table $table
     * @return string
     */
    public static function table(\html_table $table): string {
        self::labels();
        return \html_writer::div(\html_writer::table($table), 'lms-list');
    }

    /**
     * Gives the cells of the lists on the page their column heading, shown on phones. For lists made in a template.
     *
     * @return void
     */
    public static function labels(): void {
        global $PAGE;
        static $done = false;

        if ($done) {
            return;
        }
        $done = true;
        $PAGE->requires->js_amd_inline("
            document.querySelectorAll('.lms-list table').forEach(table => {
                const heads = [...(table.tHead?.rows[0]?.cells ?? [])].map(cell => cell.textContent.trim());
                [...table.tBodies].forEach(body => [...body.rows].forEach(row => [...row.cells].forEach((cell, i) => {
                    cell.dataset.label = heads[i] ?? '';
                })));
            });
        ");
    }

    /**
     * The Actions menu of a row.
     *
     * @param array $items each [icon, address, text, attributes of the link (optional)]
     * @param string $name what the row is about, for screen readers (already formatted)
     * @return string
     */
    public static function menu(array $items, string $name = ''): string {
        global $OUTPUT;

        $menu = new \action_menu();
        $menu->set_menu_trigger($OUTPUT->pix_icon('i/settings', '', 'moodle', ['class' => 'me-1']) . get_string('actions') .
            ($name === '' ? '' : \html_writer::span(': ' . $name, 'visually-hidden')), 'btn btn-sm btn-outline-primary');
        // Placed on the window, so the table's scroll box neither cuts the menu off nor has to change while it is open.
        $menu->triggerattributes['data-bs-popper-config'] = '{"strategy":"fixed"}';
        foreach ($items as $item) {
            [$icon, $url, $text] = $item;
            $menu->add(new \action_menu_link_secondary(new \moodle_url($url), new \pix_icon($icon, ''), $text, $item[3] ?? []));
        }
        return $OUTPUT->render($menu);
    }
}
