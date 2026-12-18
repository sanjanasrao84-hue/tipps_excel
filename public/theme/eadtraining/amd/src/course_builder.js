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
 * Course page while editing, as a course builder (_coursepage.scss):
 * - an empty section shows a drop zone with one-click buttons for common types;
 * - a Quick add panel (wide screens) adds to the chosen section; clicking in a section chooses it.
 * - Add announcement and Add update buttons above the sections (block_courseupdates/add.php).
 * Every button is a shortcut to what Moodle already does: the type buttons go to the standard add form
 * (course/modedit.php?add=..), "More" / "All activities and resources" click the section's own Add content button.
 * A section's own page (course/section.php) gets the same for its one section; out of editing, an empty one says so.
 *
 * @module     theme_eadtraining/course_builder
 * @copyright  2026 EAD Training
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The section's own Add content button (not the ones between activities, not a subsection's).
 *
 * @param {Element} li
 * @returns {HTMLElement|null}
 */
const addButton = (li) => [...li.querySelectorAll(
    '[data-action="open-chooser"]:not([data-beforemod]), [data-action="open-addingcontent"]:not([data-beforemod])'
)].filter((b) => b.closest('li.course-section') === li).pop() || null;

/**
 * @param {Object} cfg courseid, types [{mod, name}], posts [{type, name, hint}],
 *     strings: emptytitle, emptyhint, more, quickadd, to, all, tip, post.
 */
export const init = (cfg) => {
    // A section's own page has its section in a second list, and the usual one empty.
    const single = document.querySelector('#region-main .single-section > .section-list');
    const list = single || document.querySelector('#region-main [data-for="course_sectionlist"]');
    if (!list?.querySelector(':scope > li.course-section')) {
        return;
    }
    const str = cfg.strings;
    if (!document.body.classList.contains('editing')) {
        if (single && !single.querySelector('li.activity, .summarytext, .availabilityinfo')) {
            const note = document.createElement('div');
            note.className = 'cb-empty cb-empty--note';
            note.textContent = str.emptytitle;
            single.querySelector('.section-item > .content').append(note);
        }
        return;
    }
    // Back to the page the visitor came from afterwards, as Moodle's own Add content does.
    const returns = (li) => Object.entries(JSON.parse(li.dataset.returnoptions || '{}'))
        .map(([key, value]) => `&returnoptions[${key}]=${encodeURIComponent(value)}`).join('');
    const addurl = (mod, li) => `${M.cfg.wwwroot}/course/modedit.php?add=${encodeURIComponent(mod)}` +
        `&course=${cfg.courseid}&section=${li.dataset.number}&return=0${returns(li)}`;
    const name = (li) => li.querySelector('.sectionname')?.textContent.trim() || li.dataset.sectionname || '';
    const link = (cls, text, href) => {
        const a = document.createElement('a');
        a.className = cls;
        a.href = href;
        a.textContent = text;
        return a;
    };
    const button = (cls, text, onclick) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = cls;
        b.textContent = text;
        b.addEventListener('click', onclick);
        return b;
    };

    const content = list.closest('.course-content');

    // Announcements and updates, for the whole course.
    if (cfg.posts?.length) {
        const bar = document.createElement('div');
        bar.className = 'cb-post';
        bar.setAttribute('role', 'group');
        bar.setAttribute('aria-label', str.post);
        cfg.posts.forEach((p) => {
            const a = link(`cb-post__btn cb-post__btn--${p.type}`, '', `${M.cfg.wwwroot}/blocks/courseupdates/add.php` +
                `?courseid=${cfg.courseid}&type=${p.type}&sesskey=${M.cfg.sesskey}`);
            const title = document.createElement('strong');
            title.textContent = p.name;
            const hint = document.createElement('span');
            hint.textContent = p.hint;
            a.append(title, hint);
            bar.append(a);
        });
        content.before(bar);
    }

    // Quick add panel.
    const aside = document.createElement('aside');
    aside.className = 'cb-quick';
    aside.setAttribute('aria-label', str.quickadd);
    content.parentElement.classList.add('cb-split');
    content.parentElement.append(aside);

    let target = list.querySelector(':scope > li.course-section.current') ||
        list.querySelector(':scope > li.course-section[data-number="1"]') ||
        list.querySelector(':scope > li.course-section');

    const renderQuick = () => {
        if (!target || !target.isConnected) {
            target = list.querySelector(':scope > li.course-section');
        }
        list.querySelectorAll(':scope > .cb-target').forEach((s) => s.classList.remove('cb-target'));
        if (!target) {
            aside.replaceChildren();
            return;
        }
        target.classList.add('cb-target');
        const label = document.createElement('div');
        label.className = 'cb-quick__label';
        label.textContent = str.quickadd;
        const to = document.createElement('div');
        to.className = 'cb-quick__to';
        to.textContent = str.to.replace('{$a}', name(target));
        const grid = document.createElement('div');
        grid.className = 'cb-quick__grid';
        cfg.types.forEach((t) => {
            const a = link(`cb-quick__tile cb-type cb-type--${t.mod}`, t.name, addurl(t.mod, target));
            grid.append(a);
        });
        const all = button('btn btn-primary cb-quick__all', str.all, () => addButton(target)?.click());
        const tip = document.createElement('p');
        tip.className = 'cb-quick__tip';
        tip.textContent = str.tip;
        aside.replaceChildren(label, to, grid, all, ...(single ? [] : [tip]));
    };

    // Empty sections: a drop zone with shortcuts.
    const renderEmpty = () => {
        list.querySelectorAll(':scope > li.course-section').forEach((li) => {
            const zone = li.querySelector(':scope .cb-empty');
            const empty = !li.querySelector('li.activity[data-for="cmitem"]');
            const add = addButton(li);
            if (!empty || !add) {
                zone?.remove();
                return;
            }
            if (zone) {
                return;
            }
            const div = document.createElement('div');
            div.className = 'cb-empty';
            const title = document.createElement('div');
            title.className = 'cb-empty__title';
            title.textContent = str.emptytitle;
            const hint = document.createElement('div');
            hint.className = 'cb-empty__hint';
            hint.textContent = str.emptyhint;
            const row = document.createElement('div');
            row.className = 'cb-empty__types';
            cfg.types.slice(0, 4).forEach((t) => row.append(link('cb-empty__type', t.name, addurl(t.mod, li))));
            row.append(button('cb-empty__type cb-empty__more', str.more, () => addButton(li)?.click()));
            div.append(title, hint, row);
            add.closest('.divider')?.before(div);
        });
    };

    let queued = false;
    const refresh = () => {
        if (queued) {
            return;
        }
        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            renderEmpty();
            if (!target?.isConnected || !target.classList.contains('cb-target')) {
                renderQuick();
            }
        });
    };

    list.addEventListener('click', (e) => {
        const li = e.target.closest('li.course-section');
        if (li && li.parentElement === list && li !== target) {
            target = li;
            renderQuick();
        }
    });
    // Moodle re-renders sections after adding, moving or deleting: keep the zones and the panel current.
    new MutationObserver(refresh).observe(list, {childList: true, subtree: true});
    renderEmpty();
    renderQuick();
};
