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
 * "← Back" button at the bottom right, on every page but the home, Dashboard and login ones
 * (hook_callbacks::back_link()). It goes to the previous page like the browser's Back button (Moodle still warns about
 * unsaved changes). When the visitor did not come from a page of this site (new tab, bookmark, typed address, login),
 * it goes to the page one level up instead. It is at the bottom right, after the page's content.
 * Pages with their own (Site administration, layout/drawers.php) keep it, in the same place.
 *
 * @module     theme_eadtraining/back_link
 * @copyright  2026 EAD Training
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * @param {string} label
 * @param {string} parent Address of the page one level up.
 */
export const init = (label, parent) => {
    const main = document.querySelector('#region-main');
    if (!main || document.querySelector('[data-region="page-back"]')) {
        return;
    }
    const from = document.referrer;
    const internal = from.startsWith(M.cfg.wwwroot + '/') && !from.startsWith(M.cfg.wwwroot + '/login/');
    const back = document.createElement('a');
    back.className = 'btn btn-outline-secondary rounded-pill page-back-btn d-print-none';
    back.dataset.region = 'page-back';
    back.href = parent;
    const arrow = document.createElement('span');
    arrow.className = 'ce-back-arrow';
    arrow.setAttribute('aria-hidden', 'true');
    arrow.textContent = '←';
    const text = document.createElement('span');
    text.textContent = label;
    back.append(arrow, text);
    back.addEventListener('click', (e) => {
        if (internal && window.history.length > 1 && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
            e.preventDefault();
            window.history.back();
        }
    });
    // At the bottom right, after the page's content.
    back.classList.add('page-back-btn--end');
    main.append(back);
};
