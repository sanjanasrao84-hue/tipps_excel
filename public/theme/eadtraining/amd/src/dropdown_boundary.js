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
 * Bootstrap's dropdown defaults its flip boundary to "clippingParents": the nearest ancestor that still
 * restricts overflow, or the document itself if none do. On a short page (e.g. a user list with only a row
 * or two), the document can still be taller than what's actually visible, so Popper thinks there's room below
 * the trigger and never flips the menu upward - part of it then renders past the bottom of the visible window.
 * Telling it to measure against the real browser viewport instead fixes that, for every action menu on every
 * page (not just one table), with no other behaviour change.
 *
 * A capturing listener runs before Bootstrap's own (bubbling) data-api click handler constructs the dropdown
 * instance, so this applies even to a toggle added to the page after load (e.g. a freshly rendered table row).
 *
 * The gradebook table scrolls sideways in its own box (_refine.scss), which cut its menus off and gave the box a
 * vertical scrollbar while one was open: there the menu is placed on the window (position: fixed), outside the box.
 *
 * @module     theme_eadtraining/dropdown_boundary
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

export const init = () => {
    document.addEventListener('click', (e) => {
        const toggle = e.target.closest('[data-bs-toggle="dropdown"]');
        if (toggle && !toggle.hasAttribute('data-bs-boundary')) {
            toggle.setAttribute('data-bs-boundary', 'viewport');
        }
    }, true);
    // On the window, not the document: Bootstrap listens on the document in the capture phase too, often first.
    window.addEventListener('click', (e) => {
        e.target.closest?.('.gradeparent [data-bs-toggle="dropdown"]')
            ?.setAttribute('data-bs-popper-config', '{"strategy":"fixed"}');
    }, true);
};
