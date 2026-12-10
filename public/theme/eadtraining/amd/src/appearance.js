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
 * Each user's Appearance panel: applies a choice at once and saves it as a user preference.
 *
 * The panel is templates/appearance.mustache; the navbar's palette button opens it. What each choice changes is
 * an attribute on <html> (data-bs-theme, data-colortheme, data-ui-*), read by scss/moodle/_appearance.scss and
 * scss/moodle/_glass.scss. The same attributes are set before the page is drawn by local\appearance::head_html().
 *
 * @module     theme_eadtraining/appearance
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {setUserPreference} from 'core_user/repository';
import Notification from 'core/notification';
import {getString} from 'core/str';
import {Offcanvas} from 'bootstrap';

const PREF = 'theme_eadtraining_';
const root = document.documentElement;

/**
 * Light or dark on <html>; "auto" follows the device.
 *
 * @param {String} mode light, dark or auto
 */
const applyMode = (mode) => {
    const dark = mode === 'dark' || (mode === 'auto' && window.matchMedia
        && window.matchMedia('(prefers-color-scheme: dark)').matches);
    root.setAttribute('data-ui-mode', mode);
    root.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
};

/**
 * The user's colour theme on <html>; empty for the site's.
 *
 * @param {String} key
 */
const applyColour = (key) => {
    if (key) {
        root.setAttribute('data-colortheme', key);
    } else {
        root.removeAttribute('data-colortheme');
    }
};

/**
 * Set up the panel.
 *
 * @param {Object} cfg The user's current choices (local\appearance::js_config()).
 */
export const init = (cfg) => {
    const panel = document.getElementById('theme_eadtraining-appearance');
    if (!panel) {
        return;
    }
    const offcanvas = Offcanvas.getOrCreateInstance(panel);
    let opener = null;
    document.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action="theme_eadtraining-appearance"]');
        if (button) {
            e.preventDefault();
            opener = button;
            offcanvas.show();
        }
    });
    panel.addEventListener('hidden.bs.offcanvas', () => {
        if (opener) {
            opener.focus();
        }
    });

    const status = panel.querySelector('#ui-appearance-status');
    const announce = (key) => getString(key, 'theme_eadtraining')
        .then((text) => {
            status.textContent = text;
            return text;
        })
        .catch(Notification.exception);
    const save = (name, value) => setUserPreference(name, value);
    const persist = (name, value) => save(name, value)
        .then(() => announce('appearance_saved'))
        .catch(Notification.exception);

    const state = {...cfg};
    const radios = (name) => panel.querySelectorAll('input[name="ui-' + name + '"]');
    const motion = panel.querySelector('#ui-motion');
    const contrast = panel.querySelector('#ui-contrast');

    const syncUi = () => {
        ['mode', 'colour', 'fontsize', 'density'].forEach((name) => {
            radios(name).forEach((radio) => {
                radio.checked = radio.value === state[name];
            });
        });
        motion.checked = !!state.motion;
        contrast.checked = !!state.contrast;
    };

    radios('mode').forEach((radio) => radio.addEventListener('change', () => {
        state.mode = radio.value;
        applyMode(radio.value);
        persist(PREF + 'mode', radio.value);
    }));
    // A site administrator's colour is the whole site's colour theme (landing and login page included):
    // sitecolortheme.php saves it for the site and clears their own choice. "Site default" stays a personal reset.
    const saveSiteColour = (key) => {
        const body = new URLSearchParams({colortheme: key, sesskey: M.cfg.sesskey});
        return fetch(cfg.sitecoloururl, {method: 'POST', body, credentials: 'same-origin'})
            .then((response) => {
                if (!response.ok) {
                    throw new Error(response.statusText);
                }
                return response.json();
            })
            .then((result) => {
                if (result.error) {
                    throw new Error(result.error);
                }
                return announce('appearance_sitesaved');
            })
            .catch(Notification.exception);
    };
    radios('colour').forEach((radio) => radio.addEventListener('change', () => {
        state.colour = radio.value;
        applyColour(radio.value);
        if (cfg.sitecolour && radio.value) {
            saveSiteColour(radio.value);
        } else {
            persist(PREF + 'colortheme', radio.value || null);
        }
    }));
    radios('fontsize').forEach((radio) => radio.addEventListener('change', () => {
        state.fontsize = radio.value;
        root.setAttribute('data-ui-fontsize', radio.value);
        persist(PREF + 'fontsize', radio.value);
    }));
    radios('density').forEach((radio) => radio.addEventListener('change', () => {
        state.density = radio.value;
        root.setAttribute('data-ui-density', radio.value);
        persist(PREF + 'density', radio.value);
    }));
    motion.addEventListener('change', () => {
        state.motion = motion.checked;
        root.setAttribute('data-ui-motion', motion.checked ? 'reduce' : 'normal');
        persist(PREF + 'motion', motion.checked ? 1 : null);
    });
    contrast.addEventListener('change', () => {
        state.contrast = contrast.checked;
        root.setAttribute('data-ui-contrast', contrast.checked ? 'high' : 'normal');
        persist(PREF + 'contrast', contrast.checked ? 1 : null);
    });

    panel.querySelector('#ui-appearance-reset').addEventListener('click', () => {
        Object.assign(state, {
            mode: cfg.defaultmode,
            colour: '',
            fontsize: 'medium',
            density: 'comfortable',
            motion: false,
            contrast: false,
        });
        applyMode(state.mode);
        applyColour('');
        root.setAttribute('data-ui-fontsize', 'medium');
        root.setAttribute('data-ui-density', 'comfortable');
        root.setAttribute('data-ui-motion', 'normal');
        root.setAttribute('data-ui-contrast', 'normal');
        Promise.all(['mode', 'colortheme', 'fontsize', 'density', 'motion', 'contrast']
            .map((name) => save(PREF + name, null)))
            .then(() => announce('appearance_resetdone'))
            .catch(Notification.exception);
        syncUi();
    });

    if (window.matchMedia) {
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
            if (state.mode === 'auto') {
                applyMode('auto');
            }
        });
    }
    syncUi();
};
