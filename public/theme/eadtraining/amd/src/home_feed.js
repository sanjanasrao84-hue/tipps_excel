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
 * Home's cards (templates/home_feed, local\home_feed): the tabs (editorial feed, course updates, system updates), the
 * filters (topic, type of update, course) and more cards while scrolling.
 * Every card is on the page already (each source checked what the user may see); this only shows
 * and hides them. A card opens its item's page on its own (readurl, hfread: layout/drawers.php).
 *
 * @module     theme_eadtraining/home_feed
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Sets up the feed on the page.
 */
export const init = () => {
    const root = document.querySelector('[data-region="home-feed"]');
    if (!root || root.dataset.ready) {
        return;
    }
    root.dataset.ready = '1';
    const grid = root.querySelector('[data-region="hf-grid"]');
    const more = root.querySelector('[data-region="hf-more"]');
    const empty = root.querySelector('[data-region="hf-empty"]');
    const nomatch = root.querySelector('[data-region="hf-nomatch"]');
    const course = root.querySelector('select[data-filter="course"]');
    const page = parseInt(root.dataset.page, 10) || 12;
    const cards = [...grid.querySelectorAll('.hf-card')];
    const filters = {topic: '', group: ''};
    let section = root.dataset.section;
    let shown = page;
    let observer = null;

    /**
     * Whether a card passes the filters.
     *
     * @param {HTMLElement} card
     * @returns {Boolean}
     */
    const matches = (card) => card.dataset.section === section
        && (!filters.group || card.dataset.group === filters.group)
        && (!filters.topic || card.dataset.topics.split('|').includes(filters.topic))
        && (!course || section !== 'course' || !course.value || card.dataset.course === course.value);

    /**
     * Shows the first cards that pass the filters.
     */
    const apply = () => {
        const passing = cards.filter(matches);
        cards.forEach((card) => {
            card.hidden = true;
        });
        passing.slice(0, shown).forEach((card) => {
            card.hidden = false;
        });
        more.hidden = passing.length <= shown;
        empty.hidden = cards.some((card) => card.dataset.section === section);
        nomatch.hidden = !empty.hidden || passing.length > 0;
        // Still near the end (a short list, a tall screen): observing again reports it at once.
        if (observer && !more.hidden) {
            observer.unobserve(more);
            observer.observe(more);
        }
    };

    /**
     * Shows the next cards.
     */
    const showMore = () => {
        shown += page;
        apply();
    };

    root.querySelectorAll('.hf-chip[data-filter]').forEach((chip) => chip.addEventListener('click', () => {
        const name = chip.dataset.filter;
        root.querySelectorAll(`.hf-chip[data-filter="${name}"]`).forEach((other) => {
            other.setAttribute('aria-pressed', String(other === chip));
        });
        filters[name] = chip.dataset.value;
        shown = page;
        apply();
    }));
    if (course) {
        course.addEventListener('change', () => {
            shown = page;
            apply();
        });
    }
    /**
     * Takes every filter off.
     */
    const clear = () => {
        root.querySelectorAll('.hf-chip[data-filter]').forEach((chip) => {
            chip.setAttribute('aria-pressed', String(chip.dataset.value === ''));
        });
        filters.topic = '';
        filters.group = '';
        if (course) {
            course.value = '';
        }
        shown = page;
        apply();
    };
    root.querySelector('[data-action="hf-clear"]').addEventListener('click', clear);

    // The tabs: links that also work without this script. Each has its own filters.
    root.querySelectorAll('.hf-tab').forEach((tab) => tab.addEventListener('click', (e) => {
        if (e.ctrlKey || e.metaKey || e.shiftKey) {
            return;
        }
        e.preventDefault();
        section = tab.dataset.tab;
        root.dataset.section = section;
        root.querySelectorAll('.hf-tab').forEach((other) => {
            if (other === tab) {
                other.setAttribute('aria-current', 'true');
            } else {
                other.removeAttribute('aria-current');
            }
        });
        root.querySelectorAll('[data-sections]').forEach((element) => {
            element.hidden = !element.dataset.sections.split(' ').includes(section);
        });
        // The same tab again after Back or a reload.
        window.history.replaceState(null, '', tab.href);
        clear();
    }));

    more.querySelector('[data-action="hf-more"]').addEventListener('click', showMore);
    // Near the end of the cards: the next ones, as in a news feed.
    if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting) && !more.hidden) {
                showMore();
            }
        }, {rootMargin: '400px 0px'});
        observer.observe(more);
    }
};
