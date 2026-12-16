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
 * Puts the player in place of the "getting ready" message once Gumlet is done with the video.
 *
 * @module      filter_gumlet/waiting
 * @copyright   2026
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';

const WAITING = '[data-gumlet-wait]';
const INTERVAL = 20000;

let timer = null;

/**
 * Ask for the player of every waiting video on the page.
 */
const check = async() => {
    timer = null;
    // Not for a page in a background tab; it is checked as soon as it is looked at again.
    if (!document.hidden) {
        await Promise.all([...document.querySelectorAll(WAITING)].map(async(box) => {
            try {
                const {html} = await fetchMany([{
                    methodname: 'filter_gumlet_get_player',
                    args: {
                        contextid: Number(box.dataset.contextid),
                        videoid: box.dataset.gumletWait,
                        token: box.dataset.token,
                    },
                }], true, true, true)[0];
                const template = document.createElement('template');
                template.innerHTML = html;
                if (!template.content.querySelector(WAITING)) {
                    box.replaceWith(template.content);
                }
            } catch (e) {
                // Logged out, or no longer allowed: the link in the message still loads the page again.
                box.removeAttribute('data-gumlet-wait');
            }
        }));
    }
    schedule();
};

/**
 * Check again later, as long as a video is waiting.
 */
const schedule = () => {
    if (timer === null && document.querySelector(WAITING)) {
        timer = setTimeout(check, INTERVAL);
    }
};

export const init = () => {
    schedule();
};
