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
 * Page access by role (pageaccess.php): saves each switch as it is changed and shows the pages the role sees.
 *
 * @module     local_rolerequest/pageaccess
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString} from 'core/str';
import {add as addToast} from 'core/toast';

const SELECTORS = {
    REGION: '[data-region="pageaccess"]',
    STATE: '[data-region="pageaccess-state"]',
    PREVIEW: '[data-region="pageaccess-preview"]',
    WRITE: '[data-region="pageaccess-write"]',
    ADD: '[data-region="pageaccess-add"]',
    ALL: '[data-action="pageaccess-all"]',
    SUGGEST: '[data-action="pageaccess-suggest"]',
    SWITCH: 'input[type="checkbox"]',
};

/** @type {Promise} Saves run one after the other, so an earlier one never overwrites a later one. */
let queue = Promise.resolve();

/** @type {Map} Card => page keys as last saved, to go back to when a save is refused. */
const savedPages = new Map();

/**
 * The switches of a card.
 *
 * @param {HTMLElement} card
 * @returns {HTMLInputElement[]}
 */
const switches = (card) => [...card.querySelectorAll(SELECTORS.SWITCH)];

/**
 * The page keys that are on.
 *
 * @param {HTMLElement} card
 * @returns {string[]}
 */
const pagesOn = (card) => switches(card).filter((input) => input.checked).map((input) => input.value);

/**
 * Shows the pages that are on.
 *
 * @param {HTMLElement} card
 */
const preview = (card) => {
    card.querySelector(SELECTORS.PREVIEW).replaceChildren(...switches(card).filter((input) => input.checked).map((input) => {
        const chip = document.createElement('span');
        chip.className = 'badge rounded-pill bg-light text-dark border';
        chip.textContent = input.dataset.name;
        return chip;
    }));
};

/**
 * Puts the switches back to what is saved.
 *
 * @param {HTMLElement} card
 */
const restore = (card) => {
    switches(card).forEach((input) => {
        input.checked = savedPages.get(card).includes(input.value);
    });
    preview(card);
};

/**
 * Saves a card.
 *
 * @param {HTMLElement} card
 */
const save = (card) => {
    preview(card);
    const pages = pagesOn(card);
    const pending = new Pending('local_rolerequest/pageaccess:save');
    queue = queue.then(async() => {
        try {
            const {saved} = await Ajax.call([{
                methodname: 'local_rolerequest_save_page_access',
                args: {role: card.dataset.role, state: card.dataset.state, pages},
            }])[0];
            if (saved) {
                savedPages.set(card, pages);
                addToast(await getString('changessaved'), {type: 'success'});
            } else {
                restore(card);
                addToast(await getString('pageaccess_needslanding', 'local_rolerequest'), {type: 'danger'});
            }
        } catch (error) {
            restore(card);
            Notification.exception(error);
        }
        pending.resolve();
        return null;
    });
};

/**
 * Saves whether a role may write articles.
 *
 * @param {HTMLInputElement} input
 */
const saveWriter = (input) => {
    const allow = input.checked;
    const pending = new Pending('local_rolerequest/pageaccess:savewriter');
    queue = queue.then(async() => {
        try {
            await Ajax.call([{
                methodname: 'local_rolerequest_save_article_writer',
                args: {role: input.closest(SELECTORS.WRITE).dataset.role, allow},
            }])[0];
            addToast(await getString('changessaved'), {type: 'success'});
        } catch (error) {
            input.checked = !allow;
            Notification.exception(error);
        }
        pending.resolve();
        return null;
    });
};

/**
 * Starts the page.
 */
export const init = () => {
    const region = document.querySelector(SELECTORS.REGION);
    if (!region) {
        return;
    }
    region.querySelectorAll(SELECTORS.STATE).forEach((card) => {
        savedPages.set(card, pagesOn(card));
        preview(card);
    });
    region.addEventListener('change', (e) => {
        const card = e.target.closest(SELECTORS.STATE);
        if (card && e.target.matches(SELECTORS.SWITCH)) {
            save(card);
        } else if (e.target.closest(SELECTORS.WRITE)) {
            saveWriter(e.target);
        }
    });
    region.addEventListener('click', (e) => {
        const all = e.target.closest(SELECTORS.ALL);
        if (all) {
            const card = all.closest(SELECTORS.STATE);
            switches(card).forEach((input) => {
                input.checked = true;
            });
            save(card);
        }
        const suggest = e.target.closest(SELECTORS.SUGGEST);
        if (suggest) {
            const form = region.querySelector(SELECTORS.ADD);
            form.elements.name.value = suggest.dataset.name;
            form.elements.address.value = suggest.dataset.path;
            form.querySelector('button[type="submit"]').focus();
        }
    });
};
