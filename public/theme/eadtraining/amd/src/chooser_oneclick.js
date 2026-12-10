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
 * Activity chooser ("Add an activity or resource"): one click on an activity adds it. Core selects it on a click and
 * adds it on a double click (core_courseformat/local/activitychooser/dialogue): after core's click handler has
 * selected the activity, this fires core's own double click on it, so adding is still entirely core's. The info and
 * star buttons are not activity clicks in core, so they keep working. Once an activity is being added, further clicks
 * in that chooser are ignored, so a real double click cannot add it twice.
 *
 * @module     theme_eadtraining/chooser_oneclick
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const INFO = '[data-region="chooser-option-info-container"]';
const ACTIONS = '[data-region="chooser-option-actions-container"]';

export const init = () => {
    if (document.body.dataset.tqOneClick) {
        return;
    }
    document.body.dataset.tqOneClick = 1;
    const adding = new WeakSet();

    // Capture phase: runs before core's handlers. Stops anything after the first add.
    ['click', 'dblclick'].forEach((type) => document.addEventListener(type, (e) => {
        const modal = e.target.closest?.('.modal');
        if (modal && adding.has(modal) && e.target.closest(INFO)) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true));

    // Bubble phase on the document: runs after core's click handler on the modal has selected the activity.
    document.addEventListener('click', (e) => {
        const info = e.target.closest?.(INFO);
        const modal = info?.closest('.modal');
        if (!modal || e.target.closest(ACTIONS) || adding.has(modal)) {
            return;
        }
        // Before marking the chooser as adding, or the capture handler above would stop this double click too.
        info.dispatchEvent(new MouseEvent('dblclick', {bubbles: true}));
        adding.add(modal);
        // The chooser stays open when adding failed or opened something inside it: let it be used again.
        setTimeout(() => adding.delete(modal), 3000);
    });
};
