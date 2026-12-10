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
 * Site administration home (admin/search.php): the tabs (General, Users, Courses...) switch in the page, with no
 * reload. Keep the last breadcrumb item ("Site administration > General") on the name of the open tab.
 *
 * The breadcrumb item is marked data-region="admintab-breadcrumb" by theme_eadtraining\output\navbar. The open tab
 * is read from the active tab pane (#link<key>), so it is right whether the tab was clicked in the bar, in the
 * "More" menu, or opened from the address (#linkusers).
 *
 * @module     theme_eadtraining/admin_tab_breadcrumb
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const TAB = '[data-bs-toggle="tab"][href^="#link"]';

/**
 * Put the open tab's name in the breadcrumb.
 */
const sync = () => {
    const pane = document.querySelector('.tab-content > .tab-pane.active[id^="link"]');
    if (!pane) {
        return;
    }
    const tab = document.querySelector(`${TAB}[href="#${CSS.escape(pane.id)}"]`);
    const name = tab ? (tab.dataset.text || tab.textContent).trim() : '';
    if (!name) {
        return;
    }
    document.querySelectorAll('[data-region="admintab-breadcrumb"]').forEach((item) => {
        item.textContent = name;
    });
};

export const init = () => {
    sync();
    // Bootstrap's event once the new pane is shown; the click as a fallback, read after Bootstrap has switched.
    document.addEventListener('shown.bs.tab', sync);
    document.addEventListener('click', (e) => {
        if (e.target.closest(TAB)) {
            setTimeout(sync, 0);
        }
    });
    window.addEventListener('hashchange', () => setTimeout(sync, 0));
};
