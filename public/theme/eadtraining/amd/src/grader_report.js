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
 * Grader report: when the table has no students (none enrolled, or none match the search or filter), core shows only
 * its header rows. Say so under them, with a link to the participants.
 *
 * @module     theme_eadtraining/grader_report
 * @copyright  2026 EAD Training
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * @param {Object} str title, hint, link (text) and url.
 */
export const init = (str) => {
    const box = document.querySelector('.gradeparent');
    if (!box || box.querySelector('.userrow')) {
        return;
    }
    const empty = document.createElement('div');
    empty.className = 'gr-empty';
    const title = document.createElement('p');
    title.className = 'gr-empty__title';
    title.textContent = str.title;
    const hint = document.createElement('p');
    hint.className = 'gr-empty__hint';
    hint.textContent = str.hint;
    const link = document.createElement('a');
    link.className = 'btn btn-primary';
    link.href = str.url;
    link.textContent = str.link;
    empty.append(title, hint, link);
    box.append(empty);
};
