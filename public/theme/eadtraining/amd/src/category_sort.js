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

/**
 * Course and category management: choosing a sort order in the Sorting box sorts straight away, by pressing the box's
 * own Sort button. Both lists start on "Don't sort", so only the chosen order is applied (core starts them on a name
 * sort, which would reorder the courses along with the categories).
 * With the keyboard nothing is sorted until Sort is pressed: arrow keys change the choice on the way to another one.
 *
 * @module     theme_eadtraining/category_sort
 * @copyright  2026 EAD Training
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

export const init = () => {
    const button = document.querySelector('.category-bulk-actions input[name="bulksort"]');
    if (!button) {
        return;
    }
    ['resortcategoriesby', 'resortcoursesby'].forEach((name) => {
        const select = document.querySelector(`.category-bulk-actions select[name="${name}"]`);
        if (!select) {
            return;
        }
        select.value = 'none';
        let keyboard = false;
        select.addEventListener('keydown', () => {
            keyboard = true;
        });
        select.addEventListener('pointerdown', () => {
            keyboard = false;
        });
        select.addEventListener('change', () => {
            if (!keyboard && select.value !== 'none') {
                button.click();
            }
        });
    });
};
