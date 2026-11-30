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
 * Loads the announcements of the user's courses into the widget (loading, list, empty and error states),
 * and shows dates as "2 hours ago".
 *
 * @module     block_course_announcements/announcements
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Templates from 'core/templates';

/** Units for relative dates, largest first, in seconds. */
const UNITS = [
    ['year', 31536000],
    ['month', 2592000],
    ['week', 604800],
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
];

/**
 * "2 hours ago" for a date, in the page language.
 *
 * @param {Date} date
 * @returns {String|null} Null when the browser cannot format it.
 */
const relativeDate = date => {
    try {
        const rtf = new Intl.RelativeTimeFormat(document.documentElement.lang || undefined, {numeric: 'auto'});
        const seconds = (date.getTime() - Date.now()) / 1000;
        for (const [unit, size] of UNITS) {
            if (Math.abs(seconds) >= size) {
                return rtf.format(Math.round(seconds / size), unit);
            }
        }
        return rtf.format(0, 'minute');
    } catch (e) {
        return null;
    }
};

/**
 * Replaces the text of the <time data-bca-relative> elements with relative dates (the full date stays in the title).
 *
 * @param {HTMLElement|String} root The element, or a selector for it.
 */
export const humanizeDates = root => {
    if (typeof root === 'string') {
        root = document.querySelector(root);
    }
    if (!root) {
        return;
    }
    root.querySelectorAll('time[data-bca-relative]').forEach(time => {
        const text = relativeDate(new Date(time.getAttribute('datetime')));
        if (text) {
            time.textContent = text;
        }
    });
};

/**
 * Shows one state of the widget.
 *
 * @param {HTMLElement} widget
 * @param {String} state loading, content or error
 */
const showState = (widget, state) => {
    widget.querySelector('[data-region="bca-loading"]').hidden = state !== 'loading';
    widget.querySelector('[data-region="bca-content"]').hidden = state !== 'content';
    widget.querySelector('[data-region="bca-error"]').hidden = state !== 'error';
};

/**
 * Loads the announcements into the widget.
 *
 * @param {HTMLElement} widget
 */
const load = async widget => {
    showState(widget, 'loading');
    widget.querySelector('[data-region="bca-footer"]').hidden = true;
    try {
        const [result] = Ajax.call([{
            methodname: 'block_course_announcements_get_announcements',
            args: {limit: parseInt(widget.dataset.limit, 10) || 5, offset: 0},
        }]);
        const data = await result;
        const {html, js} = await Templates.renderForPromise('block_course_announcements/items', {
            announcements: data.announcements,
            hasitems: data.announcements.length > 0,
        });
        const content = widget.querySelector('[data-region="bca-content"]');
        Templates.replaceNodeContents(content, html, js);
        humanizeDates(content);
        widget.querySelector('[data-region="bca-footer"]').hidden = data.announcements.length === 0;
        showState(widget, 'content');
    } catch (error) {
        window.console.error(error);
        showState(widget, 'error');
    }
};

/**
 * Starts the widget.
 *
 * @param {String} selector The widget element.
 */
export const init = selector => {
    const widget = document.querySelector(selector);
    if (!widget || widget.dataset.initialised) {
        return;
    }
    widget.dataset.initialised = 1;
    widget.addEventListener('click', e => {
        if (e.target.closest('[data-action="bca-retry"]')) {
            load(widget);
        }
    });
    load(widget);
};
