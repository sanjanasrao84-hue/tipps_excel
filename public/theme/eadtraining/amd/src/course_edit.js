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
 * "Add a new course" / "Edit course settings" page (course/edit.php).
 *
 * The section chips, badges and layout are the same as on every settings form (theme_eadtraining/form_layout); this
 * adds what only the course form has:
 *  - an intro under the title and a one-line description in every section header;
 *  - a short name suggested from the full name while the user has not typed one (new courses only);
 *  - a plain dropdown for the course category in place of core's autocomplete;
 *  - the names of its fields for the shared form system (theme_eadtraining/form_system): the visibility as Show/Hide,
 *    the dates as one Schedule block, the Course ID number and other rarely used fields under Advanced;
 *  - a side column with a live preview of the course card and a "Before you save" list.
 *
 * The page styles are in scss/moodle/_courseedit.scss.
 *
 * @module     theme_eadtraining/course_edit
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import {unhide} from 'core/aria';
import {enhance, el, faIcon, ICONS} from 'theme_eadtraining/form_layout';
import * as System from 'theme_eadtraining/form_system';

/** Course sections that have a description string (theme_eadtraining courseedit_desc_<id>). */
const DESCRIBED = ['general', 'descriptionhdr', 'courseformathdr', 'appearancehdr', 'filehdr', 'completionhdr', 'groups',
    'rolerenaming', 'tagshdr', 'aitoolshdr'];

/** Icons for the course sections that are not in form_layout's list. */
const COURSE_ICONS = {courseformathdr: 'fa-table-columns'};

/** Words left out of the suggested short name. */
const STOPWORDS = new Set(['a', 'an', 'and', 'the', 'of', 'to', 'in', 'for', 'on', 'with', 'at', 'by', '&']);

/**
 * Builds a short name such as "INTR-PSYC" from "Introduction to Psychology".
 *
 * @param {string} fullname
 * @returns {string}
 */
const suggestShortname = (fullname) => {
    const words = fullname.replace(/[^\p{L}\p{M}\p{N}\s]/gu, ' ').split(/\s+/).filter(Boolean);
    if (!words.length) {
        return '';
    }
    let keep = words.filter((w) => !STOPWORDS.has(w.toLowerCase()));
    if (!keep.length) {
        keep = words;
    }
    if (keep.length === 1) {
        return Array.from(keep[0]).slice(0, 12).join('').toUpperCase();
    }
    return keep.slice(0, 4)
        .map((w) => (/^\d+$/.test(w) ? w : Array.from(w).slice(0, 4).join('')))
        .join('-')
        .toUpperCase();
};

/**
 * Course category: a plain dropdown with the chosen category shown in the box, in place of core's searchable
 * autocomplete (the choice as a tag above a search field). The autocomplete keeps the original select and submits it,
 * so show that select again and hide the autocomplete parts; this runs again whenever the autocomplete (which renders
 * asynchronously) adds them.
 *
 * @param {HTMLFormElement} form
 */
const plainCategorySelect = (form) => {
    const category = form.querySelector('select#id_category');
    if (!category || !category.parentElement) {
        return;
    }
    const field = category.parentElement;
    const plain = () => {
        Array.from(field.children).forEach((child) => {
            if (child !== category && !child.classList.contains('invalid-feedback')) {
                // Inline !important: the search box wrapper has .d-md-inline-block, which beats [hidden].
                child.style.setProperty('display', 'none', 'important');
            }
        });
        if (category.style.display === 'none') {
            category.style.display = '';
            unhide(category);
        }
        // Core CSS keeps [data-fieldtype=autocomplete] select invisible (it reserves its space while loading).
        category.style.setProperty('visibility', 'visible');
        // The autocomplete adds a blank first option so a single choice can be cleared; this field is required.
        Array.from(category.options)
            .filter((opt) => opt.value === '' && !opt.text.trim() && !opt.selected)
            .forEach((opt) => opt.remove());
        const label = document.getElementById('id_category_label');
        if (label) {
            label.htmlFor = 'id_category';
        }
    };
    plain();
    new MutationObserver(plain).observe(field, {childList: true});
};

/**
 * The side column: the course as people will see it in the course list, and what is still missing.
 *
 * @param {HTMLFormElement} form
 * @param {object} strings
 * @returns {Function} Brings both up to date.
 */
const sideColumn = (form, strings) => {
    const FILES = '#fitem_id_overviewfiles_filemanager';
    const field = (id) => form.querySelector(`#id_${id}`);
    const summary = form.querySelector('textarea[name="summary_editor[text]"]');
    const picture = () => form.querySelector(`${FILES} .fp-content .fp-file img`);
    const text = (id) => {
        const node = field(id);
        return ((node?.tagName === 'SELECT' ? node.selectedOptions[0]?.textContent : node?.value) || '').trim();
    };

    const card = el('section', 'fs-card fs-preview');
    const image = el('div', 'fs-preview__image');
    const category = el('p', 'fs-preview__category');
    const name = el('p', 'fs-preview__name');
    const short = el('p', 'fs-preview__short');
    const about = el('p', 'fs-preview__about');
    const dates = el('p', 'fs-preview__dates');
    const state = el('span', 'fs-chip');
    const body = el('div', 'fs-preview__body');
    body.append(category, name, short, about, dates, state);
    const box = el('div', 'fs-preview__card');
    box.append(image, body);
    card.append(el('h3', 'fs-card__title', strings.formsys_preview), box);

    const list = System.checklist(strings.formsys_beforesave, [
        {text: strings.formsys_check_fullname, done: () => text('fullname')},
        {text: strings.formsys_check_shortname, done: () => text('shortname')},
        {text: strings.formsys_check_category, done: () => !field('category') || text('category')},
        summary && {text: strings.formsys_check_summary, optional: strings.formnav_optional,
            done: () => System.editorText(summary)},
        form.querySelector(FILES) && {text: strings.formsys_check_image, optional: strings.formnav_optional, done: picture},
    ].filter(Boolean));

    const refresh = () => {
        const src = picture()?.src;
        if (src) {
            const img = el('img');
            img.src = src;
            img.alt = '';
            image.replaceChildren(img);
        } else {
            image.replaceChildren(faIcon('fa-image'));
        }
        category.textContent = text('category').split(' / ').pop();
        name.textContent = text('fullname') || strings.formsys_preview_name;
        name.classList.toggle('is-empty', !text('fullname'));
        short.textContent = text('shortname');
        const words = summary ? System.editorText(summary) : '';
        about.textContent = words.length > 110 ? `${words.slice(0, 110)}…` : words;
        dates.textContent = Array.from(form.querySelectorAll('.fs-schedule .ce-date')).map(System.dateText)
            .filter(Boolean).join(' → ');
        const visible = !field('visible') || field('visible').value === '1';
        state.className = `fs-chip ${visible ? 'fs-chip--ok' : 'fs-chip--muted'}`;
        state.replaceChildren(faIcon(visible ? 'fa-eye' : 'fa-eye-slash'), el('span', '',
            visible ? strings.formsys_preview_shown : strings.formsys_preview_hidden));
        list.refresh(strings.formsys_done, strings.formsys_todo);
    };
    System.sideColumn(form, [card, list.card]);
    // Files come and go without a change event on the form.
    const files = form.querySelector(`${FILES} .fp-content`);
    if (files) {
        new MutationObserver(refresh).observe(files, {childList: true, subtree: true});
    }
    refresh();
    return refresh;
};

/** The top bar's floating buttons, which reach lower than the bar itself. */
const TOP_BUTTONS = '.navbar.fixed-top .usernavigation, .navbar.fixed-top .navbar-icons-only__toggler, ' +
    '.navbar.fixed-top .glass-sidebar-open';

/**
 * Keeps a bar fixed right under the top bar once the page scrolls past it.
 *
 * Fixed, not sticky: sticky stops working as soon as a parent of the bar clips its overflow or ends. A marker stays
 * where the bar is in the page; once the marker scrolls up to the bar's place, the bar is fixed there
 * (.ce-nav-pinned) and the marker takes its height, so the form does not jump.
 *
 * No overlap: the bar stops below the top bar and below any of its floating buttons (icon group, menu buttons)
 * above it, keeps to the width of the page column (so it never runs under the side bar or the drawers), and leaves
 * room at its ends for the round drawer buttons at the screen edges. Measured again on scroll, resize, and when a
 * drawer or the top bar changes.
 *
 * @param {HTMLElement} bar
 */
const pinBar = (bar) => {
    const marker = document.createElement('div');
    marker.className = 'ce-nav-marker';
    marker.setAttribute('aria-hidden', 'true');
    bar.before(marker);
    bar.style.zIndex = '1020'; // Above the page content, below the top bar (1030), dropdowns and dialogs.

    const visible = (r) => r.width > 0 && r.height > 0 && r.top < window.innerHeight / 3;

    /**
     * Where the bar's top goes when fixed: below the top bar and the floating buttons over the column.
     *
     * @param {DOMRect} col The page column (the marker).
     * @returns {number}
     */
    const topFor = (col) => {
        let bottom = 0;
        const navbar = document.querySelector('.navbar.fixed-top');
        if (navbar) {
            const r = navbar.getBoundingClientRect();
            // A top bar slid away (navbar-hidden) is above the screen: nothing to keep clear of.
            bottom = Math.max(bottom, r.bottom);
        }
        document.querySelectorAll(TOP_BUTTONS).forEach((node) => {
            const r = node.getBoundingClientRect();
            if (visible(r) && r.left < col.right && r.right > col.left) {
                bottom = Math.max(bottom, r.bottom);
            }
        });
        return Math.max(Math.round(bottom), 0) + 8;
    };

    const unpin = () => {
        bar.classList.remove('ce-nav-pinned');
        ['position', 'top', 'left', 'width', 'marginLeft', 'marginRight'].forEach((p) => {
            bar.style[p] = '';
        });
        marker.style.height = '';
    };

    const place = () => {
        const col = marker.getBoundingClientRect();
        const top = topFor(col);
        if (col.top > top) {
            if (bar.classList.contains('ce-nav-pinned')) {
                unpin();
            }
            return;
        }
        if (!bar.classList.contains('ce-nav-pinned')) {
            // The bar's own height and its vertical margins, which leave the page flow with it.
            const cs = window.getComputedStyle(bar);
            const outer = bar.offsetHeight + (parseFloat(cs.marginTop) || 0) + (parseFloat(cs.marginBottom) || 0);
            marker.style.height = `${outer}px`;
            bar.classList.add('ce-nav-pinned');
            bar.style.position = 'fixed';
            bar.style.marginLeft = '0';
            bar.style.marginRight = '0';
        }
        // Room for the round drawer buttons at the column's edges, where they cross the bar.
        let left = col.left;
        let right = col.right;
        const height = bar.offsetHeight;
        document.querySelectorAll('.drawer-toggles .drawer-toggler').forEach((node) => {
            const r = node.getBoundingClientRect();
            if (!visible(r) || r.bottom <= top || r.top >= top + height) {
                return;
            }
            if (r.left < right && r.left > left + (right - left) / 2) {
                right = r.left - 8;
            } else if (r.right > left && r.right < left + (right - left) / 2) {
                left = r.right + 8;
            }
        });
        bar.style.top = `${top}px`;
        bar.style.left = `${left}px`;
        bar.style.width = `${Math.max(right - left, 0)}px`;
    };

    let pending = false;
    const schedule = () => {
        if (!pending) {
            pending = true;
            window.requestAnimationFrame(() => {
                pending = false;
                place();
            });
        }
    };
    // Capturing: scroll does not bubble, and the page may scroll in an inner box rather than the window.
    document.addEventListener('scroll', schedule, {passive: true, capture: true});
    window.addEventListener('resize', schedule, {passive: true});
    const watch = (node) => node && new MutationObserver(schedule).observe(node, {attributes: true,
        attributeFilter: ['class', 'style']});
    watch(document.getElementById('page'));
    watch(document.querySelector('.navbar.fixed-top'));
    if (window.ResizeObserver) {
        const ro = new ResizeObserver(schedule);
        ro.observe(marker);
        const pill = document.querySelector('.navbar.fixed-top .usernavigation');
        if (pill) {
            ro.observe(pill);
        }
    }
    place();
};

/**
 * Initialise the page.
 */
export const init = async() => {
    const form = document.querySelector('#region-main form.mform');
    if (!form || form.dataset.ceInit) {
        return;
    }

    const idinput = form.querySelector('input[name="id"]');
    const isnew = !idinput || !parseInt(idinput.value, 10);

    const keys = [
        'courseedit_intro_new', 'courseedit_intro_edit', 'courseedit_shortname_suggested', 'courseedit_visible_0',
        'courseedit_visible_1', 'formnav_optional',
        ...['advanced', 'preview', 'preview_name', 'preview_shown', 'preview_hidden', 'beforesave', 'check_fullname',
            'check_shortname', 'check_category', 'check_summary', 'check_image', 'done', 'todo', 'status_new', 'status_saved',
            'status_unsaved'].map((key) => `formsys_${key}`),
        ...DESCRIBED.map((id) => `courseedit_desc_${id}`),
    ];
    let strings;
    let system;
    try {
        system = await System.loadStrings();
        const list = await getStrings(keys.map((key) => ({key, component: 'theme_eadtraining'})));
        strings = Object.fromEntries(keys.map((key, i) => [key, list[i]]));
    } catch (e) {
        return;
    }

    form.classList.add('fs-form');
    const chip = el('span', 'fs-chip');
    const heading = Array.from(form.parentElement.children).find((n) => /^H[12]$/.test(n.tagName));
    if (heading) {
        heading.classList.add('ce-title');
        heading.after(el('p', 'ce-intro', isnew ? strings.courseedit_intro_new : strings.courseedit_intro_edit));
        heading.append(chip);
    }

    const descriptions = Object.fromEntries(DESCRIBED.map((id) => [id, strings[`courseedit_desc_${id}`]]));
    const layout = await enhance(form, {icons: {...ICONS, ...COURSE_ICONS}, descriptions, counts: true});
    const refresh = layout ? layout.refresh : () => null;

    // New course: the section chips take the place of the tabs bar above the page (its only tab there is the
    // category's "More", hidden by _navbarux.scss). An existing course keeps its own tabs (Participants, Grades...)
    // there, so its chips stay above the form, sticky as on every other form (_formlayout.scss). Not pinBar(): the
    // glass panel around the form (backdrop-filter) is what "fixed" would be measured from, not the window.
    const tabsbar = document.querySelector('#page .secondary-navigation');
    const chips = form.parentElement.querySelector(':scope > .ce-nav');
    if (isnew && tabsbar && chips) {
        tabsbar.classList.add('ce-nav-host');
        tabsbar.replaceChildren(chips);
        // Back (layout/drawers.php puts it in the page header): at the right end of the bar, as on other admin pages.
        const back = document.querySelector('#page-header [data-region="page-back"]');
        if (back) {
            tabsbar.classList.add('has-page-back');
            tabsbar.append(back);
        }
        pinBar(tabsbar);
    }

    // Short name suggestion (new courses only, and only until the user types one).
    const fullname = form.querySelector('input#id_fullname');
    const shortname = form.querySelector('input#id_shortname');
    if (isnew && fullname && shortname && !shortname.value.trim()) {
        let auto = true;
        const hint = el('div', 'ce-field-hint');
        hint.append(faIcon('fa-wand-magic-sparkles'), document.createTextNode(` ${strings.courseedit_shortname_suggested}`));
        hint.hidden = true;
        shortname.after(hint);
        shortname.addEventListener('input', () => {
            auto = shortname.value.trim() === '';
            hint.hidden = true;
        });
        fullname.addEventListener('input', () => {
            if (!auto) {
                return;
            }
            shortname.value = suggestShortname(fullname.value);
            hint.hidden = shortname.value === '';
            shortname.classList.remove('is-invalid');
            refresh();
        });
    }

    plainCategorySelect(form);

    // The shared form system, with this form's own fields.
    const row = (name) => form.querySelector(`#fitem_id_${name}, #fgroup_id_${name}`);
    const visible = form.querySelector('select#id_visible');
    if (visible && visible.options.length === 2) {
        System.segmented(visible, {
            icons: {1: 'fa-eye', 0: 'fa-eye-slash'},
            hints: {1: strings.courseedit_visible_1, 0: strings.courseedit_visible_0},
            sort: (a, b) => Number(b.value) - Number(a.value), // Show first.
        });
    }
    System.schedule(form, 'startdate', 'enddate', system);
    System.disclosure([row('idnumber'), row('downloadcontent'), row('relativedatesmodegroup')], strings.formsys_advanced);
    System.switches(form);
    System.segments(form);
    System.dropAreas(form, system, ['overviewfiles_filemanager']);
    System.validateOnBlur(form, system, refresh);
    const summaries = System.sections(form, system);
    System.actionBar(form, system, (dirty) => {
        chip.textContent = isnew ? strings.formsys_status_new : strings[`formsys_status_${dirty ? 'unsaved' : 'saved'}`];
        chip.className = `fs-chip ${isnew || dirty ? 'fs-chip--warn' : 'fs-chip--muted'}`;
    });
    const side = sideColumn(form, strings);

    // The summaries and the side column follow what is typed.
    let pending = 0;
    const update = () => {
        clearTimeout(pending);
        pending = setTimeout(() => {
            summaries();
            side();
        }, 80);
    };
    System.compactEditors(form, system, update);
    form.addEventListener('input', update);
    form.addEventListener('change', update);
};
