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
 * Every date field of every form (course dates, quiz open/close, assignment due dates, report filters, forms in
 * dialogs...): one calendar picker (the browser's own date/time input) in place of core's day / month / year / hour /
 * minute dropdowns and their small calendar icon.
 *
 * The dropdowns stay in the form, hidden, and are still what is submitted; the picker only sets them, so saving and
 * validation are core's. An optional date's picker shows only while its "Enable" box is ticked. Only fields where core
 * shows its own calendar icon are changed: core shows it only for the Gregorian calendar, which is the only one the
 * browser's picker speaks. Forms added later (dialogs, AJAX filters) are picked up too.
 *
 * Styles: .ce-date in scss/moodle/_formlayout.scss.
 *
 * @module     theme_eadtraining/date_picker
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const FIELDS = '[data-fieldtype="date_time_selector"], [data-fieldtype="date_selector"]';

const pad = (n) => String(n).padStart(2, '0');

/**
 * Puts the picker in place of one date field's dropdowns.
 *
 * @param {HTMLElement} field The field's .felement.
 */
const enhance = (field) => {
    if (field.dataset.ceCalendar) {
        return;
    }
    const part = (key) => field.querySelector(`select[name$="[${key}]"]`);
    const [day, month, year, hour, minute] = ['day', 'month', 'year', 'hour', 'minute'].map(part);
    const icon = field.querySelector('[name$="[calendar]"]');
    if (!day || !month || !year || !icon) {
        return;
    }
    field.dataset.ceCalendar = 1;
    const withtime = !!(hour && minute);
    const years = Array.from(year.options).map((o) => o.value).filter(Boolean).sort();

    const input = document.createElement('input');
    input.className = 'form-control ce-date';
    input.type = withtime ? 'datetime-local' : 'date';
    input.required = true;
    input.min = `${years[0]}-01-01${withtime ? 'T00:00' : ''}`;
    input.max = `${years[years.length - 1]}-12-31${withtime ? 'T23:59' : ''}`;
    if (withtime && minute.options.length > 1) {
        // Core's minutes may come in steps (e.g. every 5 minutes): let the picker offer only those.
        input.step = (Number(minute.options[1].value) - Number(minute.options[0].value)) * 60;
    }
    const label = field.closest('.fitem')?.querySelector('.col-form-label label, .col-form-label p');
    if (label) {
        input.setAttribute('aria-label', label.textContent.trim());
    }

    const fromSelects = () => {
        const date = `${year.value}-${pad(month.value)}-${pad(day.value)}`;
        input.value = withtime ? `${date}T${pad(hour.value)}:${pad(minute.value)}` : date;
        // An optional date not enabled: no picker at all, just its "Enable" box.
        input.disabled = day.disabled;
        input.classList.toggle('d-none', day.disabled);
    };
    input.addEventListener('change', () => {
        const m = input.value.match(/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}))?/);
        const set = (select, value) => {
            select.value = String(Number(value));
            return select.value === String(Number(value));
        };
        const ok = m && set(year, m[1]) && set(month, m[2]) && set(day, m[3])
            && (!withtime || (set(hour, m[4]) && set(minute, m[5])));
        if (ok) {
            [day, month, year, hour, minute].filter(Boolean)
                .forEach((s) => s.dispatchEvent(new Event('change', {bubbles: true})));
        }
        // Cleared, or a value the dropdowns cannot hold: show what will actually be saved.
        fromSelects();
    });

    // A click anywhere on the field opens the calendar, not just on its small icon.
    input.addEventListener('click', () => {
        try {
            input.showPicker();
        } catch (e) {
            // Older browsers: the icon still opens it.
        }
    });

    // Core's "Enable" box (and disabledIf rules) disable and enable the dropdowns; the picker follows.
    new MutationObserver(fromSelects).observe(day, {attributes: true, attributeFilter: ['disabled']});

    const inField = (s) => (s.closest('.fitem') && field.contains(s.closest('.fitem')) ? s.closest('.fitem') : s);
    const parts = [day, month, year, hour, minute].filter(Boolean).map(inField);
    parts[0].before(input);
    // Core's own calendar button (and so its popup) goes too.
    [...parts, inField(icon)].forEach((p) => p.classList.add('d-none'));
    fromSelects();
};

/**
 * Enhances the date fields on the page now and in content added later.
 */
export const init = () => {
    if (document.body.dataset.ceDatePicker) {
        return;
    }
    document.body.dataset.ceDatePicker = 1;
    const scan = () => document.querySelectorAll(FIELDS).forEach(enhance);
    scan();

    let pending = false;
    new MutationObserver((records) => {
        if (pending || !records.some((r) => r.addedNodes.length)) {
            return;
        }
        pending = true;
        window.requestAnimationFrame(() => {
            pending = false;
            scan();
        });
    }).observe(document.body, {childList: true, subtree: true});
};
