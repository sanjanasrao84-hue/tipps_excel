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
 * Question editor (question/bank/editquestion/question.php, every question type), laid out like the question the
 * student sees:
 *  - the short settings (category, status, mark, one / multiple answers, shuffle, numbering, ID number, tags...)
 *    in a panel beside the question's name and text (the sections after it use the whole width);
 *  - each answer choice as a row headed by its number (a. b. c., as the numbering setting says), a tick to mark it
 *    as the correct answer (100%), and Correct / Wrong / Other grade buttons ("Other" shows core's full list);
 *  - empty feedback folded behind "+ Add feedback";
 *  - short dropdowns as buttons, the shuffle box as a switch.
 *
 * Presentation only. Core's fields are what is submitted: the buttons and ticks only set core's dropdowns and fire
 * their change event. Text editors are never moved (moving one breaks it); only rows without an editor move into the
 * side panel, which is inside the form. Styles: scss/moodle/_quizux.scss.
 *
 * @module     theme_eadtraining/question_edit
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {choices, sidePanel} from 'theme_eadtraining/quiz_settings';

const FORM = '#region-main form.mform';
// Settings that go into the side panel, in this order (whichever the question type has).
const SIDE = ['category', 'status', 'defaultmark', 'single', 'shuffleanswers', 'answernumbering',
    'showstandardinstruction', 'usecase', 'idnumber', 'tags[]'];

/**
 * Text of a text editor's field, without tags and spaces (empty: nothing typed).
 *
 * @param {HTMLTextAreaElement} field
 * @return {String}
 */
const plain = (field) => (field?.value || '').replace(/<(?!img|video|audio|iframe)[^>]*>|&nbsp;|\s/gi, '');

/**
 * Roman numeral (choices are never many).
 *
 * @param {Number} n
 * @return {String}
 */
const roman = (n) => [[10, 'x'], [9, 'ix'], [5, 'v'], [4, 'iv'], [1, 'i']]
    .reduce((out, [v, s]) => {
        while (n >= v) {
            out += s;
            n -= v;
        }
        return out;
    }, '');

/**
 * The number shown before choice i (0-based), as core's "Number the choices?" setting says.
 *
 * @param {HTMLElement} form
 * @param {Number} i
 * @return {String}
 */
const number = (form, i) => {
    const style = form.querySelector('select[name="answernumbering"]')?.value ?? '123';
    switch (style) {
        case 'abc': return String.fromCharCode(97 + i) + '.';
        case 'ABCD': return String.fromCharCode(65 + i) + '.';
        case 'iii': return roman(i + 1) + '.';
        case 'IIII': return roman(i + 1).toUpperCase() + '.';
        case 'none': return '';
        default: return (i + 1) + '.';
    }
};

/**
 * "+ Add ..." in place of an empty text editor's row, until clicked.
 *
 * @param {HTMLElement} row The editor's .fitem.
 * @param {HTMLElement} where Where the button goes (appended).
 * @param {String} text
 * @param {Function} after Called once the row is shown.
 */
const fold = (row, where, text, after = () => null) => {
    row.classList.add('tq-folded');
    const add = document.createElement('button');
    add.type = 'button';
    add.className = 'btn btn-link tq-addlink';
    add.textContent = text;
    add.addEventListener('click', () => {
        row.classList.remove('tq-folded');
        add.remove();
        after();
    });
    where.append(add);
};

/**
 * One answer choice as a row of the question.
 *
 * @param {HTMLElement} form
 * @param {HTMLSelectElement} grade The choice's grade dropdown (fraction[i]).
 * @param {Object} str
 * @return {Function|null} Refreshes the choice's number and tick (numbering or one/multiple answers changed).
 */
const answerCard = (form, grade, str) => {
    const i = Number(grade.name.match(/^fraction\[(\d+)\]$/)?.[1] ?? NaN);
    if (Number.isNaN(i)) {
        return null;
    }
    const answer = form.querySelector(`[name="answer[${i}][text]"], [name="answer[${i}]"]`);
    const feedback = form.querySelector(`[name="feedback[${i}][text]"]`);
    const answerrow = answer?.closest('.fitem');
    const graderow = grade.closest('.fitem');
    const feedbackrow = feedback?.closest('.fitem');
    const rows = [...new Set([answerrow, graderow, feedbackrow].filter(Boolean))];
    if (!answerrow || rows.length < 2) {
        return null;
    }
    rows.forEach((row) => row.classList.add('tq-ans'));
    answerrow.classList.add('tq-ans--first');
    const ownrow = graderow !== answerrow; // Short answer, numerical...: answer and grade share one row.
    const markEnd = () => {
        rows.forEach((row) => row.classList.remove('tq-ans--end'));
        [...rows].reverse().find((row) => !row.classList.contains('tq-folded'))?.classList.add('tq-ans--end');
    };

    // The choice's head: number, tick, grade buttons. Core's label ("Choice 1") stays for screen readers.
    const label = answerrow.querySelector(':scope > .col-form-label');
    const name = label?.textContent.trim() ?? '';
    label?.classList.add('tq-sr');
    const head = document.createElement('div');
    head.className = 'tq-ans__head';
    const tick = document.createElement('button');
    tick.type = 'button';
    tick.className = 'tq-tick';
    tick.setAttribute('aria-label', `${name}: ${str.markcorrect}`);
    tick.title = str.markcorrect;
    const num = document.createElement('span');
    num.className = 'tq-ans__num';
    const title = document.createElement('span');
    title.className = 'tq-ans__title';
    title.textContent = name;
    head.append(tick, num, title);
    answerrow.prepend(head);

    const option = (n) => [...grade.options].find((o) => Number(o.value) === n);
    const full = option(1);
    const none = option(0);
    let custom = false;
    const set = (value) => {
        custom = false;
        grade.value = value;
        grade.dispatchEvent(new Event('change', {bubbles: true}));
    };
    const buttons = {};
    const button = (text, modifier, action) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = `tq-grade__btn tq-grade__btn--${modifier}`;
        b.textContent = text;
        b.addEventListener('click', action);
        return b;
    };

    const sync = () => {
        const value = Number(grade.value);
        const other = custom || (value !== 0 && value !== 1);
        if (buttons.correct) {
            buttons.correct.setAttribute('aria-pressed', !other && value === 1);
            buttons.wrong.setAttribute('aria-pressed', !other && value === 0);
            buttons.other.setAttribute('aria-pressed', other);
            grade.classList.toggle('d-none', !other && !ownrow);
            if (ownrow) {
                // Core's list (its own row) only while "Other grade" is picked, or when it has an error.
                graderow.classList.toggle('tq-folded', !other && !graderow.querySelector('.is-invalid'));
                markEnd();
            }
        }
        tick.setAttribute('aria-pressed', value === 1);
        rows.forEach((row) => {
            row.classList.toggle('is-correct', value === 1);
            row.classList.toggle('is-partial', value > 0 && value < 1);
            row.classList.toggle('is-negative', value < 0);
        });
    };

    if (full && none) {
        buttons.correct = button(str.correct, 'correct', () => set(full.value));
        buttons.wrong = button(str.wrong, 'wrong', () => set(none.value));
        buttons.other = button(str.other, 'other', () => {
            custom = true;
            sync();
            grade.focus();
        });
        const bar = document.createElement('div');
        bar.className = 'tq-grade';
        bar.setAttribute('role', 'group');
        bar.setAttribute('aria-label', `${name}: ${graderow.querySelector('.col-form-label')?.textContent.trim() ?? ''}`);
        bar.append(buttons.correct, buttons.wrong, buttons.other);
        head.append(bar);
        // The tick: 100%, or back to 0% when already 100%. Other choices are left as they are.
        tick.addEventListener('click', () => set(Number(grade.value) === 1 ? none.value : full.value));
    } else {
        tick.hidden = true;
    }
    grade.addEventListener('change', () => {
        custom = custom && [0, 1].includes(Number(grade.value));
        sync();
    });
    sync();

    if (feedbackrow && feedbackrow !== answerrow && !plain(feedback) && !feedbackrow.querySelector('.is-invalid')) {
        fold(feedbackrow, answerrow, str.addfeedback, markEnd);
    }
    markEnd();

    return () => {
        num.textContent = number(form, i);
        num.hidden = !num.textContent;
        // Multiple answers allowed: the right grades must add up to 100%, so no one-click tick.
        const single = form.querySelector('select[name="single"]');
        tick.classList.toggle('d-none', !!single && single.value === '0');
    };
};

/**
 * @param {Object} str Strings: correct, wrong, other, addfeedback, addgeneralfeedback, markcorrect, settings.
 */
export const init = (str) => {
    const form = document.querySelector(FORM);
    if (!form || form.dataset.tqQuestion || !form.querySelector('[name="questiontext[text]"]')) {
        return;
    }
    form.dataset.tqQuestion = 1;

    // Short dropdowns as buttons; the shuffle box as a switch.
    form.querySelectorAll(':scope > fieldset .felement[data-fieldtype="select"] > select, '
        + ':scope > fieldset .felement[data-fieldtype="selectyesno"] > select')
        // Not the choices' grade lists: they get Correct / Wrong / Other grade below.
        .forEach((select) => !select.name.startsWith('fraction[') && choices(select));
    form.querySelectorAll('input[type="checkbox"][name="shuffleanswers"]')
        .forEach((box) => box.classList.add('tq-switch'));

    // Choices.
    const refresh = [...form.querySelectorAll('select[name^="fraction["]')]
        .map((grade) => answerCard(form, grade, str)).filter(Boolean);
    const update = () => refresh.forEach((r) => r());
    form.querySelectorAll('select[name="answernumbering"], select[name="single"]')
        .forEach((select) => select.addEventListener('change', update));
    update();

    // General feedback folded while empty.
    const general = form.querySelector('[name="generalfeedback[text]"]');
    const generalrow = general?.closest('.fitem');
    if (generalrow && !plain(general) && !generalrow.querySelector('.is-invalid')) {
        const holder = document.createElement('div');
        holder.className = 'tq-addholder';
        generalrow.before(holder);
        fold(generalrow, holder, str.addgeneralfeedback, () => holder.remove());
    }

    // Beside the question's name and text (the first section), so the sections after it use the whole width.
    sidePanel(form, SIDE, str.settings, form.querySelector('[name="questiontext[text]"]'));
};
