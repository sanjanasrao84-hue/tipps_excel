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
 * Quiz Questions page (theme_eadtraining\output\mod_quiz\edit_renderer). Everything here drives core's own controls,
 * so core's JavaScript (drag and drop, AJAX marks, delete, dialogues) does the work:
 * - the toolbar's Shuffle switch clicks the section's own checkbox;
 * - "Add question to this page" at the end of each page opens core's question type chooser for that page (a copy of
 *   the page's own Add menu link, inside a .menu as core's chooser expects); kept in place when questions move;
 * - a question's marks look like a field: a click or Enter on them opens core's inline marks editor;
 * - edit.php#tq-frombank (the overview's "From question bank") opens the question bank dialogue.
 *
 * @module     theme_eadtraining/quiz_edit
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SLOTS = 'ul.slots';

/**
 * The toolbar's Shuffle switch mirrors the first section's checkbox.
 */
const initShuffle = () => {
    const proxy = document.getElementById('tq-shuffle');
    if (!proxy) {
        return;
    }
    const real = document.getElementById(proxy.dataset.target);
    if (!real) {
        proxy.closest('.tq-toolbar__shuffle')?.remove();
        return;
    }
    proxy.checked = real.checked;
    proxy.addEventListener('change', () => {
        if (real.checked !== proxy.checked) {
            real.click();
        }
    });
    real.addEventListener('change', () => {
        proxy.checked = real.checked;
    });
};

/**
 * Puts an "Add question to this page" button after the last question of every page.
 *
 * @param {Object} strings
 */
const placeAddButtons = (strings) => {
    document.querySelectorAll('.tq-addpage').forEach((el) => el.remove());
    document.querySelectorAll('li.page[id^="page-"]').forEach((pagerow) => {
        const link = pagerow.querySelector('a[data-action="addquestion"]');
        if (!link) {
            return;
        }
        // The page's questions follow its row, up to the next page row (in this section's list).
        let last = null;
        for (let el = pagerow.nextElementSibling; el && !el.classList.contains('page'); el = el.nextElementSibling) {
            if (el.classList.contains('slot')) {
                last = el;
            }
        }
        if (!last) {
            return;
        }
        const page = pagerow.id.replace('page-', '');
        const wrap = document.createElement('div');
        wrap.className = 'menu tq-addpage';
        const button = document.createElement('a');
        button.className = 'tq-addpage__btn';
        button.href = link.href;
        button.dataset.action = 'addquestion';
        button.setAttribute('role', 'button');
        button.setAttribute('aria-label', strings.addtopagen.replace('{page}', page));
        const icon = document.createElement('i');
        icon.className = 'fa fa-plus';
        icon.setAttribute('aria-hidden', 'true');
        button.append(icon, document.createTextNode(strings.addtopage));
        wrap.append(button);
        last.append(wrap);
    });
};

/**
 * Keeps the Add buttons at the end of each page while core moves, adds and removes questions.
 *
 * @param {Object} strings
 */
const initAddButtons = (strings) => {
    const lists = document.querySelectorAll(SLOTS);
    if (!lists.length) {
        return;
    }
    let timer = null;
    const observer = new MutationObserver((mutations) => {
        // Only our own buttons changed: nothing to do.
        const ours = mutations.every((m) => [...m.addedNodes, ...m.removedNodes]
            .every((n) => n.nodeType === 1 && n.classList.contains('tq-addpage')));
        if (ours || document.querySelector('.yui3-dd-dragging, .dragging')) {
            return;
        }
        clearTimeout(timer);
        timer = setTimeout(update, 150);
    });
    const update = () => {
        observer.disconnect();
        placeAddButtons(strings);
        lists.forEach((list) => observer.observe(list, {childList: true, subtree: true}));
    };
    update();
    // After a drag ends (core moves the row and renumbers the pages).
    document.addEventListener('mouseup', () => {
        clearTimeout(timer);
        timer = setTimeout(update, 400);
    });
};

/**
 * A question's marks act as a field: click or Enter opens core's inline editor (its pencil link).
 */
const initMarks = () => {
    const open = (target) => {
        const mark = target.closest('.instancemaxmarkcontainer .instancemaxmark');
        if (!mark || mark.closest('.editing')) {
            return false;
        }
        const pencil = mark.closest('.instancemaxmarkcontainer').querySelector('[data-action="editmaxmark"]');
        if (!pencil) {
            return false;
        }
        pencil.click();
        return true;
    };
    document.addEventListener('click', (e) => {
        if (open(e.target)) {
            e.preventDefault();
        }
    });
    document.addEventListener('keydown', (e) => {
        if ((e.key === 'Enter' || e.key === ' ') && open(e.target)) {
            e.preventDefault();
        }
    });
    const prepare = () => document.querySelectorAll('.instancemaxmarkcontainer .instancemaxmark').forEach((mark) => {
        if (mark.closest('.instancemaxmarkcontainer').querySelector('[data-action="editmaxmark"]')) {
            mark.setAttribute('tabindex', '0');
            mark.setAttribute('role', 'button');
        }
    });
    prepare();
    setTimeout(prepare, 1000);
};

/**
 * Opens the question bank dialogue for edit.php#tq-frombank.
 */
const initFromBank = () => {
    if (window.location.hash !== '#tq-frombank') {
        return;
    }
    history.replaceState(null, '', window.location.pathname + window.location.search);
    // Core's dialogue is set up on page load; wait for it.
    setTimeout(() => {
        const trigger = document.querySelector('[data-region="quiz-from-bank"]')
            || document.querySelector('.last-add-menu .menu [data-action="questionbank"]');
        trigger?.click();
    }, 600);
};

export const init = (strings) => {
    initShuffle();
    initAddButtons(strings);
    initMarks();
    initFromBank();
};
