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
 * Loads the latest course updates into a widget: loading, list, empty and error states, the course filter,
 * "Load more" on the View all page, and dates as "2 hours ago".
 *
 * @module     block_courseupdates/updates
 * @copyright  2026 Tipps Excel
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
 * "2 hours ago" / "in 3 days", in the page language.
 *
 * @param {Date} date
 * @returns {String|null} Null when the browser cannot format it.
 */
const relativeDate = (date) => {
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
 * Replaces the text of the <time data-bcu-relative> elements with relative dates (the full date stays in the title).
 *
 * @param {HTMLElement} root
 */
const humanizeDates = (root) => {
    root.querySelectorAll('time[data-bcu-relative]').forEach((time) => {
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
    widget.querySelector('[data-region="bcu-loading"]').hidden = state !== 'loading';
    widget.querySelector('[data-region="bcu-content"]').hidden = state !== 'content';
    widget.querySelector('[data-region="bcu-error"]').hidden = state !== 'error';
};

/**
 * Fills the course filter once, with the courses that have updates (when there are several).
 *
 * @param {HTMLElement} widget
 * @param {Array} courses
 */
const fillFilter = (widget, courses) => {
    const wrap = widget.querySelector('[data-region="bcu-filter"]');
    if (!wrap || wrap.dataset.filled) {
        return;
    }
    wrap.dataset.filled = '1';
    const select = wrap.querySelector('select');
    courses.forEach((course) => {
        const option = document.createElement('option');
        option.value = course.id;
        // Course names come formatted (HTML): show their text.
        option.textContent = new DOMParser().parseFromString(course.name, 'text/html').body.textContent;
        select.appendChild(option);
    });
    wrap.hidden = courses.length < 2;
};

/**
 * Loads a page of updates.
 *
 * @param {HTMLElement} widget
 * @param {Boolean} append Add to the list ("Load more") instead of replacing it.
 */
const load = async(widget, append = false) => {
    const content = widget.querySelector('[data-region="bcu-content"]');
    const footer = widget.querySelector('[data-region="bcu-footer"]');
    const more = widget.querySelector('[data-action="bcu-more"]');
    const limit = parseInt(widget.dataset.limit, 10) || 10;
    const filter = widget.querySelector('[data-action="bcu-filter"]');
    const courseid = parseInt(filter ? filter.value : widget.dataset.courseid, 10) || 0;
    const offset = append ? content.querySelectorAll('.bcu-item').length : 0;

    if (append) {
        more.disabled = true;
    } else {
        showState(widget, 'loading');
        footer.hidden = true;
    }
    try {
        const [request] = Ajax.call([{
            methodname: 'block_courseupdates_get_updates',
            args: {courseid, limit, offset, mixed: widget.dataset.mixed === '1',
                seen: parseInt(widget.dataset.seen, 10) >= 0 ? parseInt(widget.dataset.seen, 10) : -1,
                place: widget.dataset.place || 'dashboard'},
        }]);
        const data = await request;
        if (!courseid) {
            fillFilter(widget, data.courses);
        }
        const context = {
            items: data.items,
            hasitems: data.items.length > 0 || append,
            showcourse: !(parseInt(widget.dataset.courseid, 10) > 0),
        };
        const {html, js} = await Templates.renderForPromise('block_courseupdates/items', context);
        const list = content.querySelector('.bcu-list');
        if (append && list) {
            const fragment = document.createElement('div');
            fragment.innerHTML = html;
            const items = fragment.querySelectorAll('.bcu-item');
            items.forEach((item) => list.appendChild(item));
            Templates.runTemplateJS(js);
            if (items.length) {
                items[0].querySelector('a').focus();
            }
        } else {
            Templates.replaceNodeContents(content, html, js);
        }
        humanizeDates(content);
        footer.hidden = more ? !data.hasmore : data.total === 0;
        showState(widget, 'content');
    } catch (error) {
        window.console.error(error);
        showState(widget, 'error');
    } finally {
        if (more) {
            more.disabled = false;
        }
    }
};

/**
 * Starts a widget.
 *
 * @param {String} selector
 */
/**
 * Opens or closes an update's details (its description).
 *
 * @param {Event} e
 */
const toggleDetails = (e) => {
    const button = e.target.closest('[data-action="bcu-toggle"]');
    if (!button) {
        return;
    }
    const item = button.closest('.bcu-item');
    const open = !item.classList.contains('is-open');
    item.classList.toggle('is-open', open);
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
};
// One listener for every list on the page.
if (!document.body.dataset.bcuToggles) {
    document.body.dataset.bcuToggles = '1';
    document.addEventListener('click', toggleDetails);
}

export const init = (selector) => {
    const widget = document.querySelector(selector);
    if (!widget || widget.dataset.initialised) {
        return;
    }
    widget.dataset.initialised = '1';
    widget.addEventListener('click', (e) => {
        if (e.target.closest('[data-action="bcu-retry"]')) {
            load(widget);
        } else if (e.target.closest('[data-action="bcu-more"]')) {
            load(widget, true);
        }
    });
    const filter = widget.querySelector('[data-action="bcu-filter"]');
    if (filter) {
        filter.addEventListener('change', () => {
            const viewall = widget.querySelector('.bcu-viewall');
            if (viewall) {
                const url = new URL(viewall.href);
                if (filter.value !== '0') {
                    url.searchParams.set('courseid', filter.value);
                } else {
                    url.searchParams.delete('courseid');
                }
                viewall.href = url.toString();
            }
            load(widget);
        });
    }
    load(widget);
};
