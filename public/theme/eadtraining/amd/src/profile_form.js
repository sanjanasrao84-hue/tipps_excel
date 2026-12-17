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
 * Edit profile / Add a new user (user/edit.php, user/editadvanced.php): the fields in sections by topic instead of
 * core's order (General with login and personal fields mixed, phones and institution under Optional, each custom
 * profile field category a section of its own):
 *  - Account: username, authentication, suspended, password, "I am signing up as";
 *  - Personal details (core's General): name, emails, phones, Telegram, address, city, country, time zone, language,
 *    description;
 *  - Education and work: institution, department, degree, year of study, ID number;
 *  - the Admin only category: referral, source, segment, lead status, credits, notes.
 * Picture, Additional names and Interests stay as they are. Sections left empty are hidden; fields not listed here
 * (a custom field added later) stay in their own section.
 *
 * Only field rows (fitem) are moved, never a rich text editor: moving one reloads its iframe and breaks it. The
 * sections are built around the two editors (Description in Personal details, User notes in Admin only), which stay
 * where core put them. Called by theme_eadtraining/form_layout before it builds the section chips.
 *
 * @module     theme_eadtraining/profile_form
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';

/** Pages this applies to (body ids). */
export const PAGES = ['page-user-edit', 'page-user-editadvanced'];

/** Field names (fitem_id_<name>) per section, in order. */
const ACCOUNT = ['username', 'auth', 'suspended', 'createpassword', 'passwordpolicyinfo', 'newpassword',
    'signoutofotherservices', 'preference_auth_forcepasswordchange', 'profile_field_signupas'];
const PERSONAL = ['firstname', 'lastname', 'middlename', 'alternatename', 'firstnamephonetic', 'lastnamephonetic',
    'email', 'emailpending', 'maildisplay', 'profile_field_secondemail', 'phone2', 'phone1', 'profile_field_telegram',
    'address', 'city', 'country', 'timezone', 'forcedtimezone', 'lang', 'theme'];
const EDUCATION = ['institution', 'department', 'profile_field_degree', 'profile_field_yearofstudy', 'idnumber'];
const ADMIN = ['profile_field_refercode', 'profile_field_referralcodeused', 'profile_field_source',
    'profile_field_utmsource', 'profile_field_segment', 'profile_field_leadstatus', 'profile_field_credits'];

/** The editor in Personal details and the one in Admin only: they stay where they are, the others go before them. */
const PERSONAL_EDITOR = 'description_editor';
const ADMIN_EDITOR = 'profile_field_usernotes';

/**
 * A field row of the form, or null.
 *
 * @param {HTMLFormElement} form
 * @param {string} name
 * @returns {HTMLElement|null}
 */
const item = (form, name) => form.querySelector(`#fitem_id_${name}`);

/**
 * The fields container of a section.
 *
 * @param {HTMLFieldSetElement} fs
 * @returns {HTMLElement|null}
 */
const box = (fs) => fs.querySelector(':scope > .fcontainer');

/**
 * A section's legend and its header (the toggle and heading after it), or nulls.
 *
 * @param {HTMLFieldSetElement} fs
 * @returns {{legend: HTMLElement|null, header: HTMLElement|null}}
 */
const parts = (fs) => {
    const legend = Array.from(fs.children).find((node) => node.tagName === 'LEGEND') || null;
    const header = legend && legend.nextElementSibling && legend.nextElementSibling.tagName === 'DIV'
        ? legend.nextElementSibling : null;
    return {legend, header};
};

/**
 * Sets a section's title (the hidden legend, the toggle's hidden label and the visible heading).
 *
 * @param {HTMLFieldSetElement} fs
 * @param {string} title
 */
const setTitle = (fs, title) => {
    const {legend, header} = parts(fs);
    [legend, ...(header ? header.querySelectorAll('a.fheader > .visually-hidden, h3') : [])].filter(Boolean)
        .forEach((node) => {
            node.textContent = title;
        });
};

/**
 * A new, open section shaped like core's (core_form/element-header), copied from an existing one.
 *
 * @param {HTMLFieldSetElement} model
 * @param {string} id without the id_ prefix
 * @param {string} title
 * @returns {HTMLFieldSetElement}
 */
const section = (model, id, title) => {
    const fs = model.cloneNode(false);
    fs.id = `id_${id}`;
    fs.classList.remove('d-none', 'collapsed');
    const {legend, header} = parts(model);
    if (legend) {
        fs.append(legend.cloneNode(true));
    }
    if (header) {
        const copy = header.cloneNode(true);
        const toggle = copy.querySelector('a.fheader');
        if (toggle) {
            toggle.removeAttribute('id');
            toggle.classList.remove('collapsed');
            toggle.setAttribute('href', `#id_${id}container`);
            toggle.setAttribute('aria-controls', `id_${id}container`);
            toggle.setAttribute('aria-expanded', 'true');
        }
        fs.append(copy);
    }
    const container = document.createElement('div');
    container.id = `id_${id}container`;
    container.className = 'fcontainer collapseable collapse show';
    fs.append(container);
    setTitle(fs, title);
    return fs;
};

/**
 * Moves the listed rows into a container, in order, before an anchor row (or at the end).
 *
 * @param {HTMLFormElement} form
 * @param {string[]} names
 * @param {HTMLElement} container
 * @param {HTMLElement|null} anchor
 * @returns {number} rows moved
 */
const place = (form, names, container, anchor) => {
    let moved = 0;
    names.map((name) => item(form, name)).filter(Boolean).forEach((row) => {
        container.insertBefore(row, anchor && anchor.parentElement === container ? anchor : null);
        moved++;
    });
    return moved;
};

/**
 * Arranges an Edit profile form. Does nothing to other forms.
 *
 * @param {HTMLFormElement} form
 * @returns {Promise<void>}
 */
export const arrange = async(form) => {
    const general = form.querySelector(':scope > fieldset#id_moodle');
    const generalbox = general && box(general);
    if (!PAGES.includes(document.body.id) || !generalbox || form.dataset.profileArranged) {
        return;
    }
    form.dataset.profileArranged = '1';
    const model = form.querySelector(':scope > fieldset#id_moodle_optional') || general;

    let strings;
    try {
        const keys = ['profileform_account', 'profileform_personal', 'profileform_education'];
        strings = await getStrings(keys.map((key) => ({key, component: 'theme_eadtraining'})));
    } catch (e) {
        return; // Core's layout rather than a half-arranged form.
    }
    const [accounttitle, personaltitle, educationtitle] = strings;

    // Account, first.
    const account = section(model, 'ead_account', accounttitle);
    if (place(form, ACCOUNT, box(account), null)) {
        general.before(account);
    }

    // Personal details: core's General, in this order, its Description editor last.
    setTitle(general, personaltitle);
    place(form, PERSONAL, generalbox, item(form, PERSONAL_EDITOR));

    // Education and work, after it.
    const education = section(model, 'ead_education', educationtitle);
    if (place(form, EDUCATION, box(education), null)) {
        general.after(education);
    }

    // Admin only: into the section of the User notes editor (that custom field category), before the editor.
    const notes = item(form, ADMIN_EDITOR);
    const adminrows = ADMIN.map((name) => item(form, name)).filter(Boolean);
    const adminfs = (notes || adminrows[0])?.closest('fieldset');
    if (adminfs && box(adminfs)) {
        place(form, ADMIN, box(adminfs), notes);
    }

    // Sections with no field left (Optional, the other custom field categories): hidden, so they get no chip either.
    form.querySelectorAll(':scope > fieldset.collapsible').forEach((fs) => {
        if (fs !== general && !fs.querySelector('.fitem')) {
            fs.classList.add('d-none');
        }
    });
};
