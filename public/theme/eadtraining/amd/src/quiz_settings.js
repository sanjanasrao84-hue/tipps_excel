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
 * Activity settings forms (course/modedit.php, every activity; the question editor uses choices() too): short
 * dropdowns as a row of buttons, dropdowns with long choices (or a description per choice) as cards, and the quiz's
 * four Review options groups as one table (rows: what students see, columns: when), with "Select all" per column.
 *
 * Presentation only. Core's dropdowns stay in the form, hidden, and are what is submitted; the buttons and cards only
 * set them (and fire their change event, so core's hideIf / disabledIf rules run as before). The buttons' own radios
 * belong to no form (form="tq-none"), so they are never submitted. The review checkboxes themselves are moved into the
 * table, so they keep their names, values and core's rules.
 *
 * Styles: scss/moodle/_quizux.scss.
 *
 * @module     theme_eadtraining/quiz_settings
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const FORM = '#region-main form.mform';
const WHEN = ['during', 'immediately', 'open', 'closed'];
// Choices up to this long fit on a button; longer ones get cards.
const SHORT = 22;

const fire = (el) => el.dispatchEvent(new Event('change', {bubbles: true}));

/**
 * Buttons or cards in place of one dropdown.
 *
 * @param {HTMLSelectElement} select
 * @param {Object} descriptions Description per option value, if any.
 */
export const choices = (select, descriptions = {}) => {
    const options = [...select.options];
    const described = Object.keys(descriptions).length > 0;
    // Up to 4 choices of any length, or up to 8 short ones (numbering styles, penalties, decimal places...).
    const short = options.every((o) => o.textContent.trim().length <= 20);
    if (select.multiple || options.length < 2 || (!described && options.length > (short ? 8 : 4))) {
        return;
    }
    const fitem = select.closest('.fitem');
    const label = fitem?.querySelector('.col-form-label label');
    const cards = described || options.some((o) => o.textContent.trim().length > SHORT);

    const group = document.createElement('div');
    group.className = cards ? 'tq-cards' : 'tq-seg';
    group.setAttribute('role', 'radiogroup');
    if (label) {
        label.id = label.id || `${select.id}_label`;
        group.setAttribute('aria-labelledby', label.id);
    }

    const radios = options.map((option) => {
        const item = document.createElement('label');
        item.className = cards ? 'tq-card' : 'tq-seg__item';
        const radio = document.createElement('input');
        radio.type = 'radio';
        radio.name = `tq_${select.id}`;
        radio.value = option.value;
        radio.className = 'tq-choice__input';
        radio.setAttribute('form', 'tq-none');
        const title = document.createElement('span');
        title.className = 'tq-choice__title';
        // "a., b., c., ..." reads "a., b., c." on a button.
        title.textContent = option.textContent.trim().replace(/,?\s*\.\.\.$/, '');
        item.append(radio, title);
        if (descriptions[option.value]) {
            const desc = document.createElement('span');
            desc.className = 'tq-choice__desc';
            desc.textContent = descriptions[option.value];
            item.append(desc);
        }
        radio.addEventListener('change', () => {
            select.value = option.value;
            fire(select);
        });
        group.append(item);
        return radio;
    });

    const sync = () => {
        radios.forEach((radio, i) => {
            radio.checked = radio.value === select.value;
            radio.disabled = select.disabled || options[i].disabled;
        });
        group.classList.toggle('is-disabled', select.disabled);
    };
    select.addEventListener('change', sync);
    // Core's disabledIf rules disable the dropdown; the buttons follow.
    new MutationObserver(sync).observe(select, {attributes: true, attributeFilter: ['disabled']});

    select.classList.add('d-none');
    select.after(group);
    fitem?.classList.add('tq-choice-row');
    sync();
};

/**
 * A panel of short settings beside the first section's fields (wide screens; above them on smaller ones), so the
 * sections after it use the whole width. Only rows without a text editor move (moving an editor breaks it); they stay
 * in the form. A section left with no fields is hidden, with its chip in the section bar (form_layout).
 *
 * @param {HTMLElement} form
 * @param {String[]} names Field names, in panel order (those the form lacks are skipped).
 * @param {String} heading
 * @param {HTMLElement|null} anchor A field of the section the panel goes into.
 * @return {HTMLElement|null} The panel.
 */
export const sidePanel = (form, names, heading, anchor) => {
    const rows = names.map((name) => form.querySelector(`[name="${name}"]`)?.closest('.fitem'))
        .filter((row, i, all) => row && !row.querySelector('textarea, [data-fieldtype="editor"]') && all.indexOf(row) === i);
    const host = anchor?.closest('.fcontainer');
    if (rows.length < 2 || !host) {
        return null;
    }
    const sections = new Set(rows.map((row) => row.closest('fieldset')));
    const side = document.createElement('aside');
    side.className = 'tq-qside';
    const h = document.createElement('h3');
    h.className = 'tq-qside__title';
    h.textContent = heading;
    side.append(h, ...rows);
    host.prepend(side);
    host.classList.add('tq-has-side');
    sections.forEach((fs) => {
        if (fs && !fs.contains(side) && !fs.querySelector('.fitem')) {
            fs.classList.add('d-none');
            document.querySelector(`.ce-nav-link[href="#${fs.id}"]`)?.closest('li')?.remove();
        }
    });
    return side;
};

/**
 * The four Review options groups as one table.
 *
 * @param {HTMLElement} form
 * @param {String} tickall "Tick all" label.
 */
const reviewTable = (form, tickall) => {
    const groups = WHEN.map((w) => form.querySelector(`#fgroup_id_${w}optionsgrp`));
    if (groups.some((g) => !g)) {
        return;
    }
    const fields = [...groups[0].querySelectorAll('input[type="checkbox"][name$="during"]')]
        .map((i) => i.name.slice(0, -'during'.length));
    const heading = (g) => g.querySelector('.col-form-label')?.textContent.trim() ?? '';

    const table = document.createElement('table');
    table.className = 'tq-review';
    const head = table.createTHead().insertRow();
    head.append(document.createElement('td'));
    const columns = WHEN.map((when, c) => {
        const th = document.createElement('th');
        th.scope = 'col';
        const title = document.createElement('span');
        title.textContent = heading(groups[c]);
        const all = document.createElement('button');
        all.type = 'button';
        all.className = 'btn btn-link tq-review__all';
        all.textContent = tickall;
        all.setAttribute('aria-label', `${tickall}: ${title.textContent}`);
        th.append(title, all);
        head.append(th);
        return {when, all};
    });

    const body = table.createTBody();
    fields.forEach((field) => {
        const row = body.insertRow();
        const th = document.createElement('th');
        th.scope = 'row';
        const first = form.querySelector(`#id_${field}during`);
        const labeltext = form.querySelector(`label[for="${first?.id}"]`)?.textContent.trim() ?? field;
        th.append(labeltext);
        // The "During" group carries the help icon of each row.
        const help = first?.closest('.form-check, .fitem')?.querySelector('a[data-bs-toggle="popover"], .btn-link');
        if (help) {
            th.append(help);
        }
        row.append(th);
        columns.forEach(({when}, c) => {
            const td = row.insertCell();
            const input = form.querySelector(`input[type="checkbox"][name="${field}${when}"]`);
            if (input) {
                input.setAttribute('aria-label', `${labeltext}: ${heading(groups[c])}`);
                td.append(input);
            }
        });
    });

    // Tick all, or untick all when every box of the column is ticked. Twice: ticking "The attempt" or "Marks" enables
    // the boxes that depend on it (core's disabledIf), which the second pass can then tick.
    columns.forEach(({when, all}) => {
        const inputs = () => [...body.querySelectorAll(`input[name$="${when}"]`)].filter((i) => !i.disabled);
        all.addEventListener('click', () => {
            const value = !inputs().every((i) => i.checked);
            const apply = () => inputs().filter((i) => i.checked !== value).forEach((i) => {
                i.checked = value;
                fire(i);
            });
            apply();
            setTimeout(apply, 50);
        });
    });

    const wrap = document.createElement('div');
    wrap.className = 'tq-review-wrap';
    wrap.append(table);
    groups[0].before(wrap);
    groups.forEach((g) => g.classList.add('d-none'));
};

/**
 * @param {Object} descriptions Per dropdown name: description per option value.
 * @param {String} tickall "Select all" label.
 * @param {String} heading Side panel heading.
 */
export const init = (descriptions, tickall, heading) => {
    const form = document.querySelector(FORM);
    if (!form || form.dataset.tqSettings) {
        return;
    }
    form.dataset.tqSettings = 1;
    form.querySelectorAll(':scope > fieldset .felement[data-fieldtype="select"] > select, '
        + ':scope > fieldset .felement[data-fieldtype="selectyesno"] > select')
        .forEach((select) => choices(select, descriptions[select.name] || {}));
    reviewTable(form, tickall);
    // Visibility, ID number, groups, language, tags... beside the name and description.
    sidePanel(form, ['visible', 'cmidnumber', 'groupmode', 'groupingid', 'lang', 'downloadcontent', 'showdescription',
        'tags[]'], heading, form.querySelector('[name="name"]'));
};
