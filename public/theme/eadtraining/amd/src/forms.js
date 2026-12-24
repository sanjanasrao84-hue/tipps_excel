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
 * Puts every form of the site in the shared form system (theme_eadtraining/form_system): Moodle forms in the page and in
 * dialogs, now or added later, and Site administration's settings pages.
 *
 * Not the course settings form, which theme_eadtraining/course_edit does with extras of its own, and not the grading
 * panel of assignments, which is too narrow. The question editor keeps its own layout (theme_eadtraining/question_edit)
 * and gets the fields, dates and buttons only.
 *
 * @module     theme_eadtraining/forms
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {enhance} from 'theme_eadtraining/form_layout';
import * as System from 'theme_eadtraining/form_system';

// The forms _formsystem.scss styles.
const FORMS = ':is(#page #region-main, .modal-dialog) form:is(.mform, #adminsettings)'
    + ':not([data-region="grade-panel"] form, #page-course-edit #region-main form)';

// The pages whose form is one card ($fc-page in _formcard.scss).
const CARDS = '#page-course-editcategory';

/** A start and an end that make one Schedule block when both are in the same section. */
const SCHEDULES = [
    ['startdate', 'enddate'], // Courses.
    ['timeopen', 'timeclose'], // Quiz, choice, feedback, SCORM.
    ['available', 'deadline'], // Lesson.
    ['timeavailablefrom', 'timeavailableto'], // Database, glossary.
    ['enrolstartdate', 'enrolenddate'], // Enrolment methods.
    ['timestart', 'timeend'], // A user's enrolment.
];

/**
 * @param {HTMLFormElement} form
 * @returns {Promise<void>}
 */
const setup = async(form) => {
    if (form.dataset.fsForm) {
        return;
    }
    form.dataset.fsForm = '1';
    form.classList.add('fs-form');
    const dialog = !!form.closest('.modal-dialog');
    const question = document.body.classList.contains('path-question-type');

    let strings;
    try {
        strings = await System.loadStrings();
    } catch (e) {
        return; // Core's own fields and buttons, in the shared look.
    }
    if (!dialog && document.body.matches(CARDS)) {
        System.requiredNote(form, strings);
    }
    const layout = dialog ? null : await enhance(form, {counts: true});
    const marks = layout ? layout.refresh : () => null;

    if (!question) {
        SCHEDULES.forEach(([start, end]) => System.schedule(form, start, end, strings));
        System.segments(form);
    }
    System.switches(form);
    System.longDefaults(form, strings);
    System.dropAreas(form, strings);
    System.validateOnBlur(form, strings, marks);
    const summaries = layout && !question ? System.sections(form, strings) : () => null;

    // A bar for forms that save something. Not in dialogs (they have their own) nor on filters and searches.
    const saves = form.method === 'post' && (layout || form.id === 'adminsettings'
        || form.querySelector('[name="cancel"], [data-cancel]'));
    if (saves && !dialog) {
        System.actionBar(form, strings);
    }

    let pending = 0;
    const update = () => {
        clearTimeout(pending);
        pending = setTimeout(summaries, 80);
    };
    if (!question) {
        System.compactEditors(form, strings, update);
    }
    form.addEventListener('input', update);
    form.addEventListener('change', update);
};

/**
 * Sets up the forms on the page now and those added later (dialogs, forms loaded in place).
 */
export const init = () => {
    if (document.body.dataset.fsForms) {
        return;
    }
    document.body.dataset.fsForms = '1';
    const scan = () => document.querySelectorAll(FORMS).forEach(setup);
    scan();
    let waiting = false;
    new MutationObserver((records) => {
        if (waiting || !records.some((r) => r.addedNodes.length)) {
            return;
        }
        waiting = true;
        window.requestAnimationFrame(() => {
            waiting = false;
            scan();
        });
    }).observe(document.body, {childList: true, subtree: true});
};
