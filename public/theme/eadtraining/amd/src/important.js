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
 * The star on the update cards (templates/home_card), on Home and on Starred updates (starred.php). There a card stays
 * until the page is loaded again, so a star taken away by mistake can be set again.
 *
 * @module     theme_eadtraining/important
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';

let ready = false;

/**
 * Shows the star as set and saves it; back to what it was when that fails.
 *
 * @param {HTMLElement} button
 * @param {Boolean} important
 */
const save = async(button, important) => {
    button.setAttribute('aria-disabled', 'true');
    button.setAttribute('aria-pressed', String(important));
    try {
        await Ajax.call([{
            methodname: 'theme_eadtraining_set_important',
            args: {key: button.closest('[data-key]').dataset.key, important},
        }])[0];
    } catch (error) {
        button.setAttribute('aria-pressed', String(!important));
        Notification.exception(error);
    }
    button.removeAttribute('aria-disabled');
};

/**
 * Sets up the stars of the page.
 */
export const init = () => {
    if (ready) {
        return;
    }
    ready = true;
    // Stars clicked before this script had loaded (templates/star_early): they already show their new state.
    const early = window.themeEadtrainingEarlyStars || [];
    window.themeEadtrainingEarlyStars = null;
    early.forEach((button) => save(button, button.getAttribute('aria-pressed') === 'true'));

    document.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action="hf-star"]');
        if (button && button.getAttribute('aria-disabled') !== 'true') {
            save(button, button.getAttribute('aria-pressed') !== 'true');
        }
    });
};
