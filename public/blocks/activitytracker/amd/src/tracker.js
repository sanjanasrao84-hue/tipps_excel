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
 * Loads the activity stats into a tracker widget and makes it interactive: tabs, the weekly charts (core Chart API),
 * the top list's ranking toggle, the recently accessed row's scroll buttons and the monthly recap modal.
 *
 * @module     block_activitytracker/tracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Templates from 'core/templates';
import Modal from 'core/modal';
import {getString} from 'core/str';
import ChartBuilder from 'core/chart_builder';
import ChartOutput from 'core/chart_output_chartjs';

/** @type {WeakMap<HTMLElement, Object>} The data each widget shows. */
const loaded = new WeakMap();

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
 * "2 hours ago", in the page language.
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
 * Shows times as "2 hours ago" (the full date stays in the title).
 *
 * @param {HTMLElement} root
 */
const humanizeDates = (root) => {
    root.querySelectorAll('time[data-bat-relative]').forEach((time) => {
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
    widget.querySelector('[data-region="bat-loading"]').hidden = state !== 'loading';
    widget.querySelector('[data-region="bat-content"]').hidden = state !== 'content';
    widget.querySelector('[data-region="bat-error"]').hidden = state !== 'error';
};

/**
 * The chart JSON of a view.
 *
 * @param {Object} data
 * @param {String} key learner or overview
 * @returns {String|null}
 */
const chartJson = (data, key) => {
    if (key === 'learner') {
        return data.learner?.week?.chart ?? null;
    }
    return data.overview?.chart ?? null;
};

/**
 * Draws the charts in the visible panels that are not drawn yet (Chart.js needs a visible, sized container).
 *
 * @param {HTMLElement} widget
 */
const drawCharts = (widget) => {
    const data = loaded.get(widget);
    if (!data) {
        return;
    }
    // Bars in the theme's accent colour (the colour theme the user picked, light or dark).
    const style = getComputedStyle(widget);
    const accent = style.getPropertyValue('--bat-chart').trim() || '#0f6cbf';
    widget.querySelectorAll('[data-region="bat-chart"]:not([data-drawn])').forEach((node) => {
        if (node.closest('[hidden]')) {
            return;
        }
        const json = chartJson(data, node.dataset.chart);
        if (!json) {
            return;
        }
        node.dataset.drawn = '1';
        const config = JSON.parse(json);
        config.series.forEach((series) => {
            series.colors = [accent];
        });
        ChartBuilder.make(config).then((chart) => new ChartOutput(node, chart)).catch(() => {
            node.hidden = true;
        });
    });
};

/**
 * Shows a view (tab).
 *
 * @param {HTMLElement} widget
 * @param {String} view
 * @param {Boolean} focus Move the focus to its tab.
 */
const selectTab = (widget, view, focus = false) => {
    widget.querySelectorAll('[data-action="bat-tab"]').forEach((tab) => {
        const selected = tab.dataset.view === view;
        tab.setAttribute('aria-selected', selected ? 'true' : 'false');
        tab.tabIndex = selected ? 0 : -1;
        if (selected && focus) {
            tab.focus();
        }
    });
    widget.querySelectorAll('[data-region="bat-panel"]').forEach((panel) => {
        panel.hidden = panel.dataset.view !== view;
    });
    drawCharts(widget);
};

/**
 * Ranks the top list by time or by number of actions.
 *
 * @param {HTMLElement} button
 */
const toggleTop = (button) => {
    const card = button.closest('.bat-top');
    const mode = button.dataset.mode;
    card.querySelectorAll('[data-action="bat-top"]').forEach((other) => {
        other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
    });
    card.querySelectorAll('[data-region="bat-top-list"]').forEach((list) => {
        list.hidden = list.dataset.mode !== mode;
    });
};

/**
 * Opens the monthly recap.
 *
 * @param {HTMLElement} widget
 */
const openRecap = async(widget) => {
    const recap = loaded.get(widget)?.learner?.recap;
    if (!recap) {
        return;
    }
    await Modal.create({
        title: getString('recap_title', 'block_activitytracker', recap.month),
        body: Templates.render('block_activitytracker/recap', recap),
        show: true,
        removeOnClose: true,
    });
};

/**
 * Puts the extra card (the slot, e.g. theme_eadtraining's Latest updates) in "My activity" right after "Continue
 * where you left off" (its cards, one per course), or at its top when there is nothing to continue. Without
 * "My activity" it stays after the tracker. The element is moved, not copied, so its own JS keeps working.
 *
 * @param {HTMLElement} widget
 */
const placeSlot = (widget) => {
    const slot = widget.querySelector('[data-region="bat-slot"]');
    if (!slot) {
        return;
    }
    const learner = widget.querySelector('[data-region="bat-panel"][data-view="learner"] .bat-learner');
    const continuecard = learner?.querySelector(':scope > .bat-continues');
    if (continuecard) {
        continuecard.after(slot);
    } else if (learner) {
        learner.prepend(slot);
    }
    slot.hidden = false;
};

/**
 * Takes the slot back out of the rendered stats before they are replaced (Try again), so it is not lost.
 *
 * @param {HTMLElement} widget
 */
const parkSlot = (widget) => {
    const slot = widget.querySelector('[data-region="bat-slot"]');
    const content = widget.querySelector('[data-region="bat-content"]');
    if (slot && content.contains(slot)) {
        content.after(slot);
        slot.hidden = true;
    }
};

/**
 * Loads the stats and renders them.
 *
 * @param {HTMLElement} widget
 */
const load = async(widget) => {
    parkSlot(widget);
    showState(widget, 'loading');
    try {
        const [request] = Ajax.call([{
            methodname: 'block_activitytracker_get_stats',
            args: {courseid: parseInt(widget.dataset.courseid, 10) || 0},
        }]);
        const data = await request;
        loaded.set(widget, data);
        const {html, js} = await Templates.renderForPromise('block_activitytracker/content',
            Object.assign({uniqid: widget.id}, data));
        Templates.replaceNodeContents(widget.querySelector('[data-region="bat-content"]'), html, js);
        showState(widget, 'content');
        placeSlot(widget);
        humanizeDates(widget);
        drawCharts(widget);
    } catch (error) {
        showState(widget, 'error');
        placeSlot(widget);
    }
};

/**
 * Click and keyboard handling.
 *
 * @param {HTMLElement} widget
 */
const listen = (widget) => {
    widget.addEventListener('click', (e) => {
        const target = e.target.closest('[data-action]');
        if (!target || !widget.contains(target)) {
            return;
        }
        switch (target.dataset.action) {
            case 'bat-retry':
                load(widget);
                break;
            case 'bat-tab':
                selectTab(widget, target.dataset.view);
                break;
            case 'bat-top':
                toggleTop(target);
                break;
            case 'bat-scroll': {
                const row = target.closest('.bat-recent').querySelector('[data-region="bat-scroller"]');
                const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                row.scrollBy({left: parseInt(target.dataset.dir, 10) * row.clientWidth * 0.8,
                    behavior: reduce ? 'auto' : 'smooth'});
                break;
            }
            case 'bat-recap':
                openRecap(widget);
                break;
        }
    });

    // Arrow keys, Home and End move between tabs (WAI-ARIA tabs pattern).
    widget.addEventListener('keydown', (e) => {
        const tab = e.target.closest('[data-action="bat-tab"]');
        if (!tab) {
            return;
        }
        const tabs = [...widget.querySelectorAll('[data-action="bat-tab"]')];
        const index = tabs.indexOf(tab);
        const next = {
            ArrowRight: (index + 1) % tabs.length,
            ArrowLeft: (index - 1 + tabs.length) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
        }[e.key];
        if (next !== undefined) {
            e.preventDefault();
            selectTab(widget, tabs[next].dataset.view, true);
        }
    });
};

/**
 * Starts a widget.
 *
 * @param {String} selector The widget's id selector.
 */
export const init = (selector) => {
    const widget = document.querySelector(selector);
    if (!widget || widget.dataset.batInit) {
        return;
    }
    widget.dataset.batInit = '1';
    listen(widget);
    load(widget);
};
