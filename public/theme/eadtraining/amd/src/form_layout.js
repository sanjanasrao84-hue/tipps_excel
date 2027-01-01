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
 * Settings forms on every page (any form in the main region with collapsible sections):
 *  - a sticky row of section chips above the form, with scroll spy, and a tick or error marker per section;
 *  - a Required/Optional badge (and, if given, a one-line description) in every section header.
 *
 * Works on top of the unmodified core form: it only adds things around the existing fields and never moves the form
 * itself (moving it would reload the editor iframes). The styles are in scss/moodle/_formlayout.scss.
 *
 * Called through enhance(): by theme_eadtraining/forms on every form, and by theme_eadtraining/course_edit, with its own
 * icons and descriptions, on the course settings page.
 *
 * @module     theme_eadtraining/form_layout
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import {arrange as arrangeProfile} from 'theme_eadtraining/profile_form';

/** Icons for common section ids (course, activity and profile settings); others get DEFAULT_ICON. */
export const ICONS = {
    general: 'fa-pen',
    descriptionhdr: 'fa-align-left',
    appearancehdr: 'fa-palette',
    availability: 'fa-calendar-days',
    availabilityconditionsheader: 'fa-lock',
    timing: 'fa-clock',
    activitycompletionheader: 'fa-circle-check',
    completionhdr: 'fa-circle-check',
    modstandardelshdr: 'fa-gear',
    modstandardgrade: 'fa-star',
    modstandardratings: 'fa-star-half-stroke',
    gradeheader: 'fa-star',
    tagshdr: 'fa-tags',
    competenciessection: 'fa-list-check',
    groups: 'fa-users',
    groupsubmissionsettings: 'fa-users',
    submissiontypes: 'fa-upload',
    submissionsettings: 'fa-file-arrow-up',
    feedbacktypes: 'fa-comment',
    notifications: 'fa-bell',
    layouthdr: 'fa-table-columns',
    display: 'fa-display',
    interactionhdr: 'fa-hand-pointer',
    reviewoptionshdr: 'fa-eye',
    security: 'fa-shield-halved',
    overallfeedbackhdr: 'fa-comment-dots',
    contentsection: 'fa-file-lines',
    filehdr: 'fa-folder-open',
    rolerenaming: 'fa-id-badge',
    aitoolshdr: 'fa-wand-magic-sparkles',
    // Edit profile / Add a new user (theme_eadtraining/profile_form).
    'ead_account': 'fa-user-lock',
    moodle: 'fa-id-card',
    'ead_education': 'fa-graduation-cap',
    'moodle_picture': 'fa-image',
    'moodle_additional_names': 'fa-signature',
    'moodle_interests': 'fa-tags',
    scopehdr: 'fa-book-open',
    priceshdr: 'fa-indian-rupee-sign',
    policyhdr: 'fa-shield-halved',
};
export const DEFAULT_ICON = 'fa-sliders';

const INVALID = '.is-invalid, .has-danger';

/**
 * Create an element.
 *
 * @param {string} tag
 * @param {string} className
 * @param {string} [text]
 * @returns {HTMLElement}
 */
export const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) {
        node.className = className;
    }
    if (text !== undefined) {
        node.textContent = text;
    }
    return node;
};

/**
 * Icon element.
 *
 * @param {string} icon fa-* class
 * @returns {HTMLElement}
 */
export const faIcon = (icon) => {
    const i = el('i', `icon fa ${icon} fa-fw`);
    i.setAttribute('aria-hidden', 'true');
    return i;
};

/**
 * The input that holds the value of a required form item, or null.
 *
 * @param {HTMLElement} fitem
 * @returns {HTMLElement|null}
 */
const valueField = (fitem) => fitem.querySelector('select, textarea, input:not([type=hidden]):not([type=button])'
    + ':not([type=submit]):not([type=checkbox]):not([type=radio])');

/**
 * The form's sections: its collapsible fieldsets.
 *
 * @param {HTMLFormElement} form
 * @returns {HTMLFieldSetElement[]}
 */
const sectionsOf = (form) => Array.from(form.querySelectorAll(':scope > fieldset.collapsible[id]'))
    .filter((fs) => fs.querySelector(':scope > legend'));

/**
 * Badge in a section header.
 *
 * @param {HTMLFieldSetElement} fs
 * @param {boolean} required
 * @param {object} strings
 * @param {string} [description]
 */
const decorateHeader = (fs, required, strings, description) => {
    const header = fs.querySelector(':scope > legend + div');
    if (!header) {
        return;
    }
    header.classList.add('ce-section-header');
    const badge = el('span', `ce-badge ${required ? 'ce-badge-required' : 'ce-badge-optional'}`,
        required ? strings.formnav_required : strings.formnav_optional);
    (header.querySelector('.ftoggler') || header).after(badge);
    if (description) {
        header.after(el('p', 'ce-section-desc', description));
    }
};

/**
 * Sticky row of section chips before the form, with scroll spy.
 *
 * @param {HTMLFormElement} form
 * @param {object[]} sections {fs, id, title}
 * @param {object} icons
 * @param {object} strings
 */
const buildNavigator = (form, sections, icons, strings) => {
    const nav = el('nav', 'ce-nav');
    nav.setAttribute('aria-label', strings.formnav_sections);
    const card = el('div', 'ce-nav-card');
    const list = el('ol', 'ce-nav-list');
    // Arrows to scroll the row both ways: shown when the row does not fit (see fit()), greyed at its ends. They keep
    // their place there, so the chips do not shift sideways while the row scrolls.
    const arrow = (cls, label, glyph, dir) => {
        const b = el('button', `ce-nav-arrow ${cls}`, glyph);
        b.type = 'button';
        b.setAttribute('aria-label', label);
        b.hidden = true;
        b.addEventListener('click', () => list.scrollBy({left: dir * list.clientWidth * 0.7, behavior: 'smooth'}));
        return b;
    };
    const prev = arrow('ce-nav-arrow--prev', strings.previous, '‹', -1);
    const next = arrow('ce-nav-arrow--next', strings.next, '›', 1);
    const arrows = () => {
        prev.disabled = list.scrollLeft <= 2;
        next.disabled = list.scrollLeft + list.clientWidth >= list.scrollWidth - 2;
    };
    list.addEventListener('scroll', arrows, {passive: true});
    card.append(prev, list, next);
    nav.append(card);

    let active = null;
    const setActive = (link) => {
        if (active === link) {
            return;
        }
        if (active) {
            active.classList.remove('active');
            active.removeAttribute('aria-current');
        }
        active = link;
        link.classList.add('active');
        link.setAttribute('aria-current', 'true');
        // Keep the active chip in the middle of the row when it scrolls sideways.
        if (list.scrollWidth > list.clientWidth) {
            const chip = link.getBoundingClientRect();
            const row = list.getBoundingClientRect();
            list.scrollTo({left: list.scrollLeft + chip.left - row.left - (row.width - chip.width) / 2, behavior: 'smooth'});
        }
    };

    // After a click on a chip the page scrolls past other sections: keep the clicked chip until it stops.
    let jumping = 0;
    let target = null;
    const jump = () => {
        clearTimeout(jumping);
        jumping = setTimeout(() => {
            jumping = 0;
            // The top bar slid away or came back on the way, so the section may have stopped too low or under the row.
            const gap = target ? target.getBoundingClientRect().top - nav.getBoundingClientRect().bottom : 0;
            if (gap < 0 || gap > 50) {
                jump();
                target.scrollIntoView({behavior: 'smooth', block: 'start'});
            }
            target = null;
        }, 300);
    };
    // The user scrolls on: let go of the clicked section.
    ['wheel', 'touchmove', 'keydown'].forEach((type) => window.addEventListener(type, () => {
        clearTimeout(jumping);
        jumping = 0;
        target = null;
    }, {passive: true}));

    sections.forEach((s) => {
        const li = el('li');
        const link = el('a', 'ce-nav-link');
        link.href = `#${s.fs.id}`;
        link.title = s.title; // The name may be shortened with "…" when the row is tight.
        const icon = el('span', 'ce-nav-icon');
        icon.append(faIcon(icons[s.id] || DEFAULT_ICON));
        const text = el('span', 'ce-nav-text');
        text.append(el('span', 'ce-nav-title', s.title));
        s.status = el('span', 'ce-nav-status');
        link.append(icon, text, s.status);
        li.append(link);
        list.append(li);
        s.link = link;

        link.addEventListener('click', (e) => {
            e.preventDefault();
            const go = () => {
                jump();
                target = s.fs;
                s.fs.scrollIntoView({behavior: 'smooth', block: 'start'});
            };
            const toggle = s.fs.querySelector(':scope > legend + div a.fheader.collapsed');
            if (toggle) {
                // Near the end of the page there is only room to scroll that far once the section is open.
                s.fs.addEventListener('shown.bs.collapse', go, {once: true});
                toggle.click();
            }
            go();
            setActive(link);
        });
    });

    form.parentElement.insertBefore(nav, form);

    // Tighter chips when they do not fit at full size (names stay whole), arrows when even that is not enough.
    // Measured at full size, again whenever the row changes width.
    const fit = () => {
        list.classList.remove('ce-nav-shrink');
        prev.hidden = next.hidden = true;
        list.classList.toggle('ce-nav-shrink', list.scrollWidth > list.clientWidth);
        prev.hidden = next.hidden = list.scrollWidth <= list.clientWidth;
        arrows();
    };

    // Jumping to a section stops below the sticky row.
    const setNavHeight = () => form.style.setProperty('--ce-nav-h', `${nav.offsetHeight}px`);

    // Where the row sticks. A see-through top bar (navbar-icons-only) covers only its floating buttons: keep clear of
    // the ones above the row, not of all of them (the menu button at the far left made an empty strip over the form).
    // Any other top bar covers the whole width: --topbar-offset (templates/navbar.mustache) stays in charge.
    const topbar = document.querySelector('.navbar.fixed-top.navbar-icons-only');
    const setTop = () => {
        if (!topbar) {
            return;
        }
        const row = nav.getBoundingClientRect();
        // Not pinned (theme setting top_scroll_fix off): the bar scrolls away with the page, its buttons with it.
        const shift = getComputedStyle(topbar).position === 'fixed' ? 0 : topbar.getBoundingClientRect().top;
        let bottom = 0;
        if (!topbar.classList.contains('navbar-hidden')) {
            topbar.querySelectorAll('.usernavigation, .navbar-icons-only__toggler, .glass-sidebar-open').forEach((b) => {
                const r = b.getBoundingClientRect();
                if (r.width && r.left < row.right && r.right > row.left) {
                    // From the layout (offsetTop), so the bar's slide animation does not change it.
                    let y = b.offsetHeight;
                    for (let n = b; n && n !== topbar; n = n.offsetParent) {
                        y += n.offsetTop;
                    }
                    bottom = Math.max(bottom, y + shift + 8);
                }
            });
        }
        [nav, form].forEach((n) => n.style.setProperty('--ce-top', `${Math.max(Math.ceil(bottom), 0)}px`));
    };
    if (topbar) {
        new MutationObserver(setTop).observe(topbar, {attributes: true, attributeFilter: ['class']});
        window.addEventListener('resize', setTop, {passive: true});
        setTop();
    }

    let width = 0;
    if (window.ResizeObserver) {
        new ResizeObserver(() => {
            setNavHeight();
            setTop();
            if (nav.clientWidth !== width) {
                width = nav.clientWidth;
                fit();
            }
        }).observe(nav);
    }
    // A chip goes when its section does (quiz_settings).
    new MutationObserver(fit).observe(list, {childList: true});
    fit();
    setNavHeight();

    let ticking = false;
    const spy = () => {
        ticking = false;
        if (!jumping) {
            // The section just below the bar. Over the last screen of the page that line moves down to its bottom, so
            // the last sections, which cannot reach the bar, get their turn too.
            const bar = nav.getBoundingClientRect().bottom + 24;
            const view = window.innerHeight;
            const max = document.documentElement.scrollHeight - view;
            const range = Math.min(view, max);
            const line = range > 0 ? bar + (view - bar) * Math.max(0, 1 - (max - window.scrollY) / range) : bar;
            // Not the sections hidden since (quiz_settings): they have no chip any more.
            const shown = sections.filter((s) => s.link.isConnected && s.fs.offsetParent);
            const current = shown.filter((s) => s.fs.getBoundingClientRect().top <= line).pop() || shown[0];
            if (current) {
                setActive(current.link);
            }
        }
        setTop();
        // Pinned under the top bar (not where it sits in the page): the strip above it is filled (_formlayout.scss).
        nav.classList.toggle('is-stuck', nav.getBoundingClientRect().top <= (parseFloat(getComputedStyle(nav).top) || 0) + 1);
    };
    window.addEventListener('scroll', () => {
        if (jumping) {
            jump();
        }
        if (!ticking) {
            ticking = true;
            window.requestAnimationFrame(spy);
        }
    }, {passive: true});
    spy();
};

/**
 * Tick / error markers on the chips.
 *
 * @param {HTMLFormElement} form
 * @param {object[]} sections
 * @param {object} strings
 * @param {boolean} counts Show how many required fields are still empty.
 * @returns {Function} refresh
 */
const trackStatus = (form, sections, strings, counts) => {
    const filled = (field) => (field.value || '').trim() !== '';
    const refresh = () => {
        for (const s of sections) {
            if (!s.link) {
                continue;
            }
            const invalid = !!s.fs.querySelector(INVALID);
            const ok = s.required.length > 0 && s.required.every(filled);
            s.link.classList.toggle('has-error', invalid);
            s.link.classList.toggle('is-done', !invalid && ok);
            s.status.replaceChildren();
            s.status.title = invalid ? strings.formnav_hasissues : '';
            if (invalid) {
                s.status.append(faIcon('fa-circle-exclamation'));
            } else if (ok) {
                s.status.append(faIcon('fa-check'));
            } else if (counts && s.required.length) {
                const missing = s.required.filter((field) => !filled(field)).length;
                const badge = el('span', 'ce-nav-count', String(missing));
                badge.setAttribute('aria-hidden', 'true');
                s.status.append(badge, el('span', 'visually-hidden', strings.formnav_missing.replace('{$a}', missing)));
            }
        }
    };
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    // Client-side validation marks fields on submit; check once it is done.
    form.addEventListener('submit', () => setTimeout(refresh, 50), true);
    form.querySelectorAll('[type=submit]').forEach((btn) => btn.addEventListener('click', () => setTimeout(refresh, 50)));
    refresh();
    return refresh;
};

/**
 * Lay out one form.
 *
 * @param {HTMLFormElement} form
 * @param {object} [options]
 * @param {object} [options.icons] Section id (without "id_") => fa-* icon.
 * @param {object} [options.descriptions] Section id => one-line description.
 * @param {boolean} [options.counts] Chips show how many required fields are still empty.
 * @returns {Promise<{refresh: Function}|null>} null when the form was already done or has no sections.
 */
export const enhance = async(form, {icons = ICONS, descriptions = {}, counts = false} = {}) => {
    if (!form || form.dataset.ceInit) {
        return null;
    }
    // Edit profile / Add a new user: fields in sections by topic first, so the chips are those sections.
    await arrangeProfile(form);
    const fieldsets = sectionsOf(form);
    if (!fieldsets.length) {
        return null;
    }
    form.dataset.ceInit = '1';

    const keys = ['formnav_sections', 'formnav_required', 'formnav_optional', 'formnav_hasissues',
        'formnav_missing'];
    let strings;
    try {
        const list = await getStrings([...keys.map((key) => ({key, component: 'theme_eadtraining'})),
            {key: 'previous', component: 'core'}, {key: 'next', component: 'core'}]);
        strings = Object.fromEntries([...keys, 'previous', 'next'].map((key, i) => [key, list[i]]));
    } catch (e) {
        return null; // Leave the form as it is rather than half done.
    }

    // Sections hidden meanwhile (theme_eadtraining/quiz_settings moves fields into a side panel) get no chip.
    const sections = fieldsets.filter((fs) => !fs.classList.contains('d-none')).map((fs) => {
        const id = fs.id.replace(/^id_/, '');
        const required = Array.from(fs.querySelectorAll('.fitem'))
            .filter((fi) => fi.querySelector(':scope > .col-form-label .form-label-addon .text-danger'))
            .map(valueField)
            .filter(Boolean);
        decorateHeader(fs, required.length > 0, strings, descriptions[id]);
        return {fs, id, title: fs.querySelector(':scope > legend').textContent.trim(), required};
    });

    // The chips only help when there is more than one section to move between.
    if (sections.length > 1) {
        buildNavigator(form, sections, icons, strings);
    }
    const refresh = trackStatus(form, sections, strings, counts);

    // A page that came back with errors: bring the first one into view.
    // The editors and other parts above it load afterwards and push it down: keep it in view while they do, for a few
    // seconds or until the user scrolls, types or clicks.
    const firstError = form.querySelector(INVALID);
    if (firstError) {
        const target = firstError.closest('.fitem') || firstError;
        target.scrollIntoView({block: 'center'});
        if (window.ResizeObserver) {
            const ro = new ResizeObserver(() => target.scrollIntoView({block: 'center'}));
            ro.observe(form);
            const stop = () => ro.disconnect();
            setTimeout(stop, 3000);
            ['wheel', 'touchmove', 'keydown', 'mousedown'].forEach((type) => window.addEventListener(type, stop,
                {once: true, passive: true}));
        }
    }

    return {refresh};
};
