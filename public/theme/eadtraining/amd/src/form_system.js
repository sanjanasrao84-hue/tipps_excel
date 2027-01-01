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
 * The shared form system: what a settings form gets on top of the cards and section chips of
 * theme_eadtraining/form_layout. Nothing in it knows about one form; a page's own module (course_edit) passes the names.
 *
 *  - only the first section open, the others with a one-line summary of their values; a section with an error or with
 *    a required field still empty is always open;
 *  - yes/no dropdowns and single checkboxes as switches, two-option dropdowns as a segmented control;
 *  - required fields checked when the user leaves them;
 *  - a start and an end date as one Schedule block with presets, rarely used fields in an Advanced disclosure;
 *  - a short toolbar for text editors ("More tools" shows the rest), a drop area for files;
 *  - the save buttons in a bar pinned to the bottom of the screen, with "Unsaved changes".
 *
 * Presentation only: core's fields stay in the form, keep their names and are what is submitted. The new controls set
 * them and fire their change event, so hideIf / disabledIf, validation and saving are core's.
 *
 * Styles: scss/moodle/_formsystem.scss (everything under .fs-form).
 *
 * @module     theme_eadtraining/form_system
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import $ from 'jquery';
import {getStrings} from 'core/str';
import {eventTypes} from 'core_form/events';
import {el, faIcon} from 'theme_eadtraining/form_layout';

const INVALID = '.is-invalid, .has-danger';
const REQUIRED = ':scope > .col-form-label .form-label-addon .text-danger';
const KEYS = ['showdefault', 'dirty', 'clean', 'nothingset', 'moretools', 'lesstools', 'choosefiles', 'chooseimage', 'schedule',
    'preset3', 'preset6', 'preset12', 'endbeforestart', 'files'];

const fire = (node) => node.dispatchEvent(new Event('change', {bubbles: true}));

/**
 * The strings of this module (formsys_* in the theme's language file).
 *
 * @returns {Promise<Object>}
 */
export const loadStrings = async() => {
    const list = await getStrings([...KEYS.map((key) => ({key: `formsys_${key}`, component: 'theme_eadtraining'})),
        {key: 'err_required', component: 'form'},
        {key: 'formsys_requirednote', component: 'theme_eadtraining', param: '*'}]);
    return Object.fromEntries([...KEYS, 'required', 'requirednote'].map((key, i) => [key, list[i]]));
};

/**
 * The text of a field's label.
 *
 * @param {HTMLElement} fitem
 * @returns {string}
 */
const labelOf = (fitem) => (fitem.querySelector(':scope > .col-form-label :is(label, span, p)')?.textContent || '').trim();

/**
 * A date picker's value (theme_eadtraining/date_picker) in words, '' when the date is not enabled.
 *
 * @param {HTMLInputElement|null} input
 * @returns {string}
 */
export const dateText = (input) => (!input || input.disabled || !input.value ? ''
    : new Date(input.value.length > 10 ? input.value : `${input.value}T00:00`)
        .toLocaleDateString(document.documentElement.lang || undefined, {dateStyle: 'medium'}));

/**
 * The plain text of a text editor's field, whether its editor has started or not.
 *
 * @param {HTMLTextAreaElement} area
 * @returns {string}
 */
export const editorText = (area) => {
    const editor = window.tinyMCE?.get(area.id);
    const html = editor?.initialized ? editor.getContent() : area.value;
    return (new DOMParser().parseFromString(html, 'text/html').body.textContent || '').replace(/\s+/g, ' ').trim();
};

/**
 * A field's value in words, '' when it has none.
 *
 * @param {HTMLElement} fitem
 * @param {Object} strings
 * @returns {string}
 */
const valueOf = (fitem, strings) => {
    const field = fitem.querySelector(':scope > :is(.felement, .checkbox)');
    // Core hid the row (hideIf).
    if (!field || fitem.hidden || fitem.style.display === 'none' || fitem.classList.contains('d-none')) {
        return '';
    }
    const date = field.querySelector('.ce-date');
    if (date) {
        return dateText(date);
    }
    if (field.querySelector('.filemanager')) {
        const count = field.querySelectorAll('.fp-content .fp-file').length;
        return count ? strings.files.replace('{$a}', count) : '';
    }
    const area = field.querySelector('textarea');
    if (area) {
        return Array.from(editorText(area)).slice(0, 60).join('');
    }
    const select = field.querySelector('select');
    if (select) {
        return Array.from(select.selectedOptions).map((o) => o.textContent.trim()).filter(Boolean).join(', ');
    }
    const box = field.querySelector('input[type="checkbox"]');
    if (box) {
        const own = box.closest('label') || field.querySelector(`label[for="${CSS.escape(box.id)}"]`);
        return box.checked ? (own?.textContent.trim() || '✓') : '';
    }
    return field.querySelector('input:not([type="hidden"], [type="submit"], [type="button"], [type="password"])')
        ?.value.trim() || '';
};

/**
 * Opens or closes a section at once, without core's animation.
 *
 * @param {HTMLElement} box The section's .fcontainer.
 * @param {boolean} open
 */
const setOpen = (box, open) => {
    box.classList.remove('collapsing');
    box.classList.add('collapse');
    box.classList.toggle('show', open);
    const toggle = box.parentElement.querySelector(':scope > legend + div a.fheader');
    toggle?.classList.toggle('collapsed', !open);
    toggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
};

/**
 * Opens the section, and the Advanced part, a field is in.
 *
 * @param {HTMLElement} node Any node in the section.
 */
const reveal = (node) => {
    const details = node.closest('details');
    if (details) {
        details.open = true;
    }
    const box = node.closest('fieldset.collapsible')?.querySelector(':scope > .fcontainer');
    if (box && !box.classList.contains('show')) {
        setOpen(box, true);
    }
};

/**
 * Closes every section but the first, and gives each a one-line summary, shown while it is closed.
 *
 * Kept open: a section with an error, with a required field still empty, the one in the page's address, and those that
 * were open when the form was just submitted (changing the course format reloads the form).
 *
 * @param {HTMLFormElement} form
 * @param {Object} strings
 * @returns {Function} Brings the summaries up to date.
 */
export const sections = (form, strings) => {
    const all = Array.from(form.querySelectorAll(':scope > fieldset.collapsible[id]')).filter((fs) =>
        fs.querySelector(':scope > .fcontainer') && fs.querySelector(':scope > legend + div'));
    const boxOf = (fs) => fs.querySelector(':scope > .fcontainer');
    const key = `theme_eadtraining/form_system:${window.location.pathname}`;
    let kept = [];
    try {
        const saved = JSON.parse(window.sessionStorage.getItem(key) || 'null');
        window.sessionStorage.removeItem(key);
        kept = saved && Date.now() - saved.time < 20000 ? saved.open : [];
    } catch (e) {
        kept = [];
    }
    form.addEventListener('submit', () => {
        try {
            window.sessionStorage.setItem(key, JSON.stringify({time: Date.now(),
                open: all.filter((fs) => boxOf(fs).classList.contains('show')).map((fs) => fs.id)}));
        } catch (e) {
            // No storage: the sections start closed again.
        }
    });

    const emptyRequired = (fs) => Array.from(fs.querySelectorAll('.fitem'))
        .some((fitem) => fitem.querySelector(REQUIRED) && valueOf(fitem, strings) === '');
    // A form whose only buttons are inside its sections (filters, report settings): those sections stay open.
    const SUBMIT = '[type="submit"]';
    const inside = !Array.from(form.querySelectorAll(SUBMIT)).some((b) => !b.closest('fieldset.collapsible'));
    // Attribute data-fs-open on the form: a short form that shows all its sections.
    all.forEach((fs, i) => setOpen(boxOf(fs), i === 0 || !!form.dataset.fsOpen
        || (inside && fs.querySelector(SUBMIT)) || kept.includes(fs.id)
        || window.location.hash === `#${fs.id}`
        || !!fs.querySelector(INVALID) || emptyRequired(fs)));
    const allLink = form.querySelector('.collapseexpand');
    if (allLink && all.some((fs) => !boxOf(fs).classList.contains('show'))) {
        allLink.classList.add('collapsed');
        allLink.setAttribute('aria-expanded', 'false');
    }

    // Not where the section already has a summary of its own (quiz_settings).
    const lines = all.filter((fs) => !fs.querySelector(':scope > .tq-sum')).map((fs) => {
        const line = el('p', 'fs-summary');
        fs.querySelector(':scope > legend + div').after(line);
        return {fs, line};
    });
    const refresh = () => lines.forEach(({fs, line}) => {
        const parts = [];
        for (const fitem of fs.querySelectorAll('.fitem')) {
            // Rows only, not the parts of a group (they are rows of their own in the markup).
            const value = fitem.parentElement.closest('.fitem') ? '' : valueOf(fitem, strings);
            if (value) {
                const label = labelOf(fitem);
                parts.push(label ? `${label}: ${value}` : value);
            }
            if (parts.length === 3) {
                break;
            }
        }
        line.textContent = parts.join(' · ') || strings.nothingset;
    });
    refresh();

    // An error in a closed section opens it, before core scrolls to the field (capture: core listens on the field).
    form.addEventListener(eventTypes.formFieldValidationFailed, (e) => e.detail?.message && reveal(e.target), true);
    form.addEventListener('invalid', (e) => reveal(e.target), true);
    return refresh;
};

/**
 * Checks required fields when the user leaves them, with core's own message and marks. Core only checks a field once
 * its value changed, and moves the focus back to it, so it cannot be asked to do this.
 *
 * @param {HTMLFormElement} form
 * @param {Object} strings
 * @param {Function} changed Called when a mark comes or goes.
 */
export const validateOnBlur = (form, strings, changed) => {
    const mark = (field, message) => {
        const fitem = field.closest('.fitem');
        const feedback = fitem?.querySelector('.form-control-feedback');
        if (!feedback) {
            return;
        }
        const ids = (field.getAttribute('aria-describedby') || '').split(' ').filter((id) => id && id !== feedback.id);
        if (message) {
            ids.push(feedback.id);
        }
        fitem.classList.toggle('has-danger', !!message);
        field.classList.toggle('is-invalid', !!message);
        field.setAttribute('aria-invalid', message ? 'true' : 'false');
        field.setAttribute('aria-describedby', ids.join(' '));
        feedback.textContent = message;
        feedback.style.display = message ? 'block' : 'none';
        // Core only clears marks it made itself; this is how it knows them.
        $(fitem).data('client-validation-error', !!message);
        changed();
    };
    const problem = (field) => {
        if (field.closest('.fitem')?.querySelector(REQUIRED) && field.value.trim() === '') {
            return strings.required;
        }
        return field.value !== '' && !field.validity.valid ? field.validationMessage : '';
    };
    const checks = (field) => field.matches('input:not([type="checkbox"], [type="radio"], [type="submit"], '
        + '[type="button"], [type="hidden"], .ce-date), select, textarea') && !field.disabled && !!field.name;
    // A mouse click elsewhere: the message waits for the end of the click, or it would move what is being clicked away
    // from under the pointer.
    let pressed = false;
    document.addEventListener('pointerdown', () => {
        pressed = true;
    }, true);
    ['pointerup', 'pointercancel'].forEach((type) => document.addEventListener(type, () => {
        pressed = false;
    }, true));
    form.addEventListener('focusout', (e) => {
        const field = e.target;
        if (!checks(field)) {
            return;
        }
        const check = () => {
            if (pressed) {
                setTimeout(check, 100);
            } else if (document.activeElement !== field && problem(field)) {
                mark(field, problem(field));
            }
        };
        setTimeout(check, 0);
    });
    form.addEventListener('input', (e) => {
        if (checks(e.target) && e.target.classList.contains('is-invalid') && !problem(e.target)) {
            mark(e.target, '');
        }
    });
};

/**
 * Core's note about required fields as a sentence: "Fields marked * are required."
 *
 * @param {HTMLFormElement} form
 * @param {Object} strings
 */
export const requiredNote = (form, strings) => {
    const note = form.querySelector(':scope > .fdescription.required');
    if (note) {
        const [before, after = ''] = strings.requirednote.split('*');
        note.replaceChildren(before, el('span', 'text-danger', '*'), after);
    }
};

/**
 * Keeps a control in step with the core field behind it.
 *
 * @param {HTMLElement} source The select or checkbox.
 * @param {Function} sync
 */
const follow = (source, sync) => {
    source.addEventListener('change', sync);
    new MutationObserver(sync).observe(source, {attributes: true, attributeFilter: ['disabled']});
    sync();
};

/**
 * A switch button.
 *
 * @param {HTMLElement} source The yes/no select or the checkbox it stands for.
 * @returns {HTMLButtonElement}
 */
const makeSwitch = (source) => {
    const button = el('button', 'fs-switch');
    button.type = 'button';
    button.id = `${source.id}_switch`;
    button.setAttribute('role', 'switch');
    const track = el('span', 'fs-switch__track');
    track.setAttribute('aria-hidden', 'true');
    button.append(track);
    return button;
};

/**
 * On/off fields as switches: yes/no dropdowns, single checkboxes and the "Enable" box of a date or duration. Not lists
 * of checkboxes: those are choices.
 *
 * @param {HTMLFormElement} form
 */
export const switches = (form) => {
    form.querySelectorAll('.felement[data-fieldtype="selectyesno"] > select:not(.d-none)').forEach((select) => {
        const label = select.closest('.fitem').querySelector(':scope > .col-form-label label');
        if (select.options.length !== 2 || !label) {
            return;
        }
        const button = makeSwitch(select);
        const text = el('span', 'fs-switch__text');
        text.setAttribute('aria-hidden', 'true');
        button.append(text);
        label.id = label.id || `${select.id}_label`;
        label.htmlFor = button.id;
        button.setAttribute('aria-labelledby', label.id);
        button.addEventListener('click', () => {
            select.value = select.value === '1' ? '0' : '1';
            fire(select);
        });
        select.classList.add('d-none');
        select.after(button);
        follow(select, () => {
            button.setAttribute('aria-checked', select.value === '1' ? 'true' : 'false');
            button.disabled = select.disabled;
            text.textContent = select.selectedOptions[0]?.textContent.trim() || '';
        });
    });

    // .form-checkbox: Site administration's settings pages.
    form.querySelectorAll('.fitem > .checkbox > .form-check > input[type="checkbox"]:not(.d-none), '
        + '.form-setting > .form-checkbox > input[type="checkbox"]:not(.d-none), '
        + 'input[type="checkbox"][name$="[enabled]"]:not(.d-none)').forEach((box) => {
        const fitem = box.closest('.felement, .checkbox')?.closest('.fitem') || box.closest('.form-item');
        if (!box.id || !fitem) {
            return;
        }
        const button = makeSwitch(box);
        const own = (box.closest('label') || form.querySelector(`label[for="${CSS.escape(box.id)}"]`))?.textContent.trim();
        // A date's box sits in a row of its own inside the date's row.
        const row = fitem.parentElement.closest('.fitem') || fitem;
        button.setAttribute('aria-label', [...new Set([labelOf(row), own])].filter(Boolean).join(': '));
        const described = box.getAttribute('aria-describedby');
        if (described) {
            button.setAttribute('aria-describedby', described);
        }
        // A real click on the box, so core's own handlers run.
        button.addEventListener('click', (e) => {
            e.preventDefault();
            box.click();
        });
        box.classList.add('d-none');
        box.before(button);
        box.closest('.form-check')?.classList.add('fs-switch-row');
        follow(box, () => {
            button.setAttribute('aria-checked', box.checked ? 'true' : 'false');
            button.disabled = box.disabled;
        });
    });
};

/**
 * A two-option dropdown as a segmented control.
 *
 * @param {HTMLSelectElement} select
 * @param {Object} [options]
 * @param {Object} [options.icons] fa-* icon per option value.
 * @param {Object} [options.hints] Text under the control per option value.
 * @param {Function|null} [options.sort] Order of the options.
 */
export const segmented = (select, {icons = {}, hints = {}, sort = null} = {}) => {
    const group = el('div', 'fs-segmented');
    group.setAttribute('role', 'radiogroup');
    const label = select.closest('.fitem, .form-item')?.querySelector(':scope > :is(.col-form-label, .form-label) label');
    if (label) {
        label.id = label.id || `${select.id}_label`;
        group.setAttribute('aria-labelledby', label.id);
    }
    const options = Array.from(select.options);
    const buttons = (sort ? options.sort(sort) : options).map((option) => {
        const button = el('button', 'fs-segment');
        button.type = 'button';
        button.dataset.value = option.value;
        button.setAttribute('role', 'radio');
        if (icons[option.value]) {
            button.append(faIcon(icons[option.value]));
        }
        button.append(el('span', '', option.textContent.trim()));
        button.addEventListener('click', () => {
            select.value = option.value;
            fire(select);
        });
        group.append(button);
        return button;
    });
    group.addEventListener('keydown', (e) => {
        if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) {
            return;
        }
        e.preventDefault();
        const other = buttons.find((b) => b.dataset.value !== select.value);
        other.click();
        other.focus();
    });
    select.classList.add('d-none');
    select.after(group);
    const hint = Object.keys(hints).length ? el('div', 'fs-hint') : null;
    if (hint) {
        group.after(hint);
    }
    // Another script gave the dropdown other choices: the dropdown itself again.
    const rebuilt = new MutationObserver(() => {
        rebuilt.disconnect();
        group.remove();
        hint?.remove();
        select.classList.remove('d-none');
    });
    rebuilt.observe(select, {childList: true});
    follow(select, () => {
        buttons.forEach((b) => {
            const on = b.dataset.value === select.value;
            b.classList.toggle('active', on);
            b.setAttribute('aria-checked', on ? 'true' : 'false');
            b.tabIndex = on ? 0 : -1;
            b.disabled = select.disabled;
        });
        if (hint) {
            hint.textContent = hints[select.value] || '';
        }
    });
};

/**
 * Every other two-option dropdown of the form as a segmented control.
 *
 * @param {HTMLFormElement} form
 */
export const segments = (form) => {
    form.querySelectorAll('.felement[data-fieldtype="select"] > select:not(.d-none, [multiple]), '
        + '.form-setting > .form-select > select:not(.d-none, [multiple]), '
        + '.form-setting > .defaultsnext > select:not(.d-none, [multiple])').forEach((select) => {
        const texts = Array.from(select.options).map((o) => o.textContent.trim());
        if (texts.length === 2 && texts.every((t) => t && t.length <= 22)) {
            segmented(select);
        }
    });
};

/**
 * Site administration's settings pages: a default of many lines ("Default: ..." under a list of countries, for example)
 * behind a "Show the default value" line. Open when it holds words that were searched for.
 *
 * @param {HTMLFormElement} form
 * @param {Object} strings
 */
export const longDefaults = (form, strings) => {
    form.querySelectorAll('.form-setting > .form-defaultinfo').forEach((info) => {
        if (info.querySelectorAll('br').length < 4) {
            return;
        }
        const details = el('details', 'fs-default');
        const summary = el('summary', 'fs-default__toggle');
        summary.append(faIcon('fa-chevron-right'), el('span', '', strings.showdefault));
        details.open = !!info.querySelector('.highlight');
        info.before(details);
        details.append(summary, info);
    });
};

/**
 * Rarely used rows behind an "Advanced" line at the end of their section.
 *
 * @param {Array} rows The rows; those the form lacks (null) are skipped.
 * @param {string} title
 */
export const disclosure = (rows, title) => {
    const list = rows.filter(Boolean);
    const host = list[0]?.closest('.fcontainer');
    if (!host) {
        return;
    }
    const details = el('details', 'fs-advanced');
    const summary = el('summary', 'fs-advanced__toggle');
    summary.append(faIcon('fa-chevron-right'), el('span', '', title));
    const body = el('div', 'fs-advanced__body');
    body.append(...list);
    details.append(summary, body);
    details.open = !!details.querySelector(INVALID);
    host.append(details);
};

/**
 * A start and an end date as one Schedule block, with presets for the end.
 *
 * @param {HTMLFormElement} form
 * @param {string} start Name of the start date.
 * @param {string} end Name of the end date.
 * @param {Object} strings
 */
export const schedule = (form, start, end, strings) => {
    const rowOf = (name) => form.querySelector(`[name="${name}[day]"]`)?.closest('.fcontainer > .fitem');
    const from = rowOf(start);
    const to = rowOf(end);
    if (!from || !to) {
        return;
    }
    const block = el('div', 'fs-schedule');
    block.setAttribute('role', 'group');
    const title = el('div', 'fs-schedule__title');
    title.id = `fs_schedule_${start}`;
    title.append(faIcon('fa-calendar-days'), el('span', '', strings.schedule));
    block.setAttribute('aria-labelledby', title.id);
    const arrow = el('span', 'fs-schedule__arrow');
    arrow.append(faIcon('fa-arrow-right'));
    const note = el('p', 'fs-schedule__note');
    note.setAttribute('role', 'alert');
    const presets = el('div', 'fs-schedule__presets');
    const row = el('div', 'fs-schedule__row');
    from.before(block);
    row.append(from, arrow, to);
    block.append(title, row, note, presets);

    const picker = (fitem) => fitem.querySelector('.ce-date');
    const pad = (n) => String(n).padStart(2, '0');
    [[3, strings.preset3], [6, strings.preset6], [12, strings.preset12]].forEach(([months, text]) => {
        const button = el('button', 'fs-preset', text);
        button.type = 'button';
        button.addEventListener('click', () => {
            const input = picker(to);
            const match = picker(from)?.value.match(/^(\d+)-(\d+)-(\d+)(.*)$/);
            if (!input || !match) {
                return;
            }
            const [, y, m, d, time] = match;
            const month = new Date(Number(y), Number(m) - 1 + months, 1);
            // The 31st in a month without one: its last day.
            const last = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
            const box = to.querySelector('input[type="checkbox"][name$="[enabled]"]');
            if (box && !box.checked) {
                box.click();
            }
            // Once core has enabled the date's own fields.
            setTimeout(() => {
                input.value = `${month.getFullYear()}-${pad(month.getMonth() + 1)}-${pad(Math.min(Number(d), last))}${time}`;
                fire(input);
            }, 0);
        });
        presets.append(button);
    });

    const check = () => setTimeout(() => {
        const a = picker(from);
        const b = picker(to);
        // No picker (another calendar than the Gregorian one): the presets cannot work.
        presets.hidden = !a || !b;
        const text = a && b && !a.disabled && !b.disabled && b.value && b.value <= a.value ? strings.endbeforestart : '';
        if (note.textContent !== text) {
            note.textContent = text;
        }
    }, 0);
    block.addEventListener('change', check);
    // The pickers replace core's dropdowns a moment later (date_picker).
    new MutationObserver(check).observe(row, {childList: true, subtree: true});
    check();
};

/**
 * Text editors: bold, italic, lists, link and image; "More tools" shows the rest and the menu. A shorter box, which
 * still resizes by its corner.
 *
 * @param {HTMLFormElement} form
 * @param {Object} strings
 * @param {Function} changed Called when an editor's text changes.
 */
export const compactEditors = (form, strings, changed) => {
    if (!form.querySelector('textarea[name$="[text]"]')) {
        return;
    }
    const BASIC = /^(bold|italic|bullist|numlist|link|image|tiny_link_link|tiny_media_image)$/;
    const setup = (box) => {
        const area = box.closest('.felement')?.querySelector('textarea');
        const editor = area && window.tinyMCE?.get(area.id);
        const header = box.querySelector('.tox-editor-header');
        if (box.dataset.fsEditor || !editor || !header || !header.querySelector('.tox-toolbar__group')) {
            return;
        }
        box.dataset.fsEditor = 1;
        const markTools = () => box.querySelectorAll('.tox-toolbar__group').forEach((group) => {
            const items = Array.from(group.querySelectorAll('[data-mce-name]'));
            items.forEach((item) => item.classList.toggle('fs-basic', BASIC.test(item.dataset.mceName)));
            group.classList.toggle('fs-basic', items.some((item) => BASIC.test(item.dataset.mceName)));
        });
        markTools();
        new MutationObserver(markTools).observe(header, {childList: true, subtree: true});

        const more = el('button', 'fs-moretools');
        more.type = 'button';
        more.setAttribute('aria-expanded', 'false');
        const text = el('span', '', strings.moretools);
        more.append(faIcon('fa-ellipsis'), text);
        box.classList.add('fs-compact');
        more.addEventListener('click', () => {
            const compact = box.classList.toggle('fs-compact');
            more.setAttribute('aria-expanded', compact ? 'false' : 'true');
            text.textContent = compact ? strings.moretools : strings.lesstools;
            window.dispatchEvent(new Event('resize')); // TinyMCE measures its toolbar again.
        });
        box.before(more);

        const shrink = () => {
            box.style.height = '240px';
            const wrap = box.querySelector('.tox-sidebar-wrap');
            if (wrap) {
                wrap.style.height = '';
            }
            window.dispatchEvent(new Event('resize'));
        };
        if (editor.initialized) {
            shrink();
        } else {
            // After core's own handler, which makes the editor as tall as the text area.
            editor.on('init', () => setTimeout(shrink, 0));
        }
        editor.on('input change SetContent', changed);
    };
    const scan = () => form.querySelectorAll('.tox-tinymce').forEach(setup);
    new MutationObserver(scan).observe(form, {childList: true, subtree: true});
    scan();
};

/**
 * File areas: a dashed drop area with a button that opens core's own file picker.
 *
 * @param {HTMLFormElement} form
 * @param {Object} strings
 * @param {string[]} images Names of the fields that take pictures.
 */
export const dropAreas = (form, strings, images = []) => {
    form.querySelectorAll('.filemanager').forEach((manager) => {
        const empty = manager.querySelector('.fm-empty-container');
        const add = manager.querySelector('.fp-btn-add a');
        const name = manager.closest('.felement')?.querySelector('input[type="hidden"][name]')?.name || '';
        if (!empty || !add || manager.dataset.fsDrop) {
            return;
        }
        manager.dataset.fsDrop = 1;
        manager.classList.add('fs-drop');
        const image = images.includes(name);
        const icon = el('span', 'fs-drop__icon');
        icon.append(faIcon(image ? 'fa-image' : 'fa-cloud-arrow-up'));
        const choose = el('button', 'fs-drop__button', image ? strings.chooseimage : strings.choosefiles);
        choose.type = 'button';
        choose.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation(); // Core opens the picker on a click in the empty area too.
            add.click();
        });
        empty.prepend(icon);
        empty.append(choose);
    });
};

/**
 * The save buttons in a bar pinned to the bottom of the screen: "Unsaved changes" at the left, then Cancel (text),
 * the second choice and the main button. The buttons keep their order in the page, only their places change: Enter in
 * a field presses a form's first button, which must not become Cancel.
 *
 * @param {HTMLFormElement} form
 * @param {Object} strings
 * @param {Function} [changed] Called with whether there are unsaved changes.
 */
export const actionBar = (form, strings, changed = () => null) => {
    const own = (query) => Array.from(form.querySelectorAll(query)).filter((n) => !n.closest('fieldset.collapsible')).pop();
    const row = own('.fs-bar') || own('#fgroup_id_buttonar, [data-groupname="buttonar"]') || own('#fitem_id_submitbutton')
        || own(':scope > .fitem:has(> .felement > [type="submit"]), .form-buttons:has([type="submit"]), '
        + '.settingsform > .row:has(> div > [type="submit"])');
    if (!row) {
        return;
    }
    const footer = row.closest('#sticky-footer');
    const bar = footer || row;
    bar.classList.add('fs-bar');
    const buttons = Array.from(row.querySelectorAll('input[type="submit"], button[type="submit"]'));
    const cancel = buttons.find((b) => b.name === 'cancel' || b.dataset.cancel !== undefined);
    const saves = buttons.filter((b) => b !== cancel);
    if (!saves.length) {
        return;
    }
    const main = saves.find((b) => b.name === 'saveanddisplay') || saves.find((b) => b.name === 'submitbutton') || saves[0];
    saves.forEach((b) => b.classList.add(b === main ? 'fs-primary' : 'fs-secondary'));
    cancel?.classList.add('fs-text');
    cancel?.closest('.fitem')?.classList.add('fs-bar__first');

    const status = el('p', 'fs-bar__status');
    status.setAttribute('role', 'status');
    (footer?.querySelector('.sticky-footer-content') || row).prepend(status);
    // Core's own "you have unsaved changes" check keeps this on the form, text editors included. It only looks at a
    // field once the user has left it: typing shows here at once.
    let typed = false;
    const sync = () => {
        const dirty = typed || form.dataset.formDirty === 'true';
        status.classList.toggle('is-dirty', dirty);
        status.textContent = dirty ? strings.dirty : strings.clean;
        changed(dirty);
    };
    new MutationObserver(sync).observe(form, {attributes: true, attributeFilter: ['data-form-dirty']});
    form.addEventListener('input', () => {
        if (!typed) {
            typed = true;
            sync();
        }
    });
    sync();
    document.getElementById('page')?.classList.add('fs-has-bar');
};

/**
 * A column at the right of the form, which stays in view while the form scrolls. Under the sections on smaller screens.
 *
 * @param {HTMLFormElement} form
 * @param {HTMLElement[]} cards
 */
export const sideColumn = (form, cards) => {
    const side = el('aside', 'fs-side');
    const inner = el('div', 'fs-side__inner');
    inner.append(...cards);
    side.append(inner);
    const bar = form.querySelector(':scope > .fs-bar');
    if (bar) {
        bar.before(side);
    } else {
        form.append(side);
    }
    form.classList.add('fs-has-side');
    // The column is out of the form's flow there: the form is kept at least as tall.
    if (window.ResizeObserver) {
        new ResizeObserver(() => form.style.setProperty('--fs-side-h', `${inner.offsetHeight}px`)).observe(inner);
    }
};

/**
 * A "Before you save" list.
 *
 * @param {string} title
 * @param {Array} items {text, done: Function, optional: string|undefined}
 * @returns {{card: HTMLElement, refresh: Function}}
 */
export const checklist = (title, items) => {
    const card = el('section', 'fs-card fs-checklist');
    const list = el('ul', 'fs-checklist__list');
    const rows = items.map((item) => {
        const li = el('li');
        const mark = el('span', 'fs-checklist__mark');
        const state = el('span', 'visually-hidden');
        const text = el('span', 'fs-checklist__text', item.text);
        if (item.optional) {
            text.append(' ', el('small', '', item.optional));
        }
        li.append(mark, text, state);
        list.append(li);
        return {item, li, mark, state};
    });
    card.append(el('h3', 'fs-card__title', title), list);
    return {card, refresh: (yes, no) => rows.forEach(({item, li, mark, state}) => {
        const done = !!item.done();
        li.classList.toggle('is-done', done);
        mark.replaceChildren(...(done ? [faIcon('fa-check')] : []));
        state.textContent = done ? yes : no;
    })};
};
