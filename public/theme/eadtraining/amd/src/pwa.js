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
 * Progressive web app: registers the service worker (sw.php) and runs "Install app" in the mobile menu.
 *
 * The menu item is there until the app is installed on this device. Where Chrome / Edge sent beforeinstallprompt it opens
 * their install dialog. Elsewhere (Safari, Firefox, or Chrome holding the event back: already installed, dialog cancelled
 * recently) it explains how to install from the browser: Share > Add to Home Screen on iPhone / iPad, the browser menu
 * on the others.
 *
 * Everyone also gets it as a button in the side bar or at the end of the page (logged-out visitors have no menu), which
 * they can close for a day (not "for this visit": phones keep a tab open for weeks). Both say
 * the site's short name ("Install TIPPS").
 *
 * Installed: remembered in localStorage when the app is installed or opened (the browser and the app share it on Android
 * and desktop, not always on iPhone), and asked from the browser where it can tell (getInstalledRelatedApps, with
 * related_applications in manifest.php). beforeinstallprompt means it is not installed (any more): shown again.
 *
 * @module     theme_eadtraining/pwa
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import {getStrings} from 'core/str';

const SELECTOR = '[data-action="theme_eadtraining-install"]';
const BAR = 'theme-eadtraining-installbar';
const DISMISSED = 'theme_eadtraining-installbar-closed'; // When it was closed (ms); hidden for DISMISS_FOR.
const DISMISS_FOR = 24 * 60 * 60 * 1000;
const INSTALLED = 'theme_eadtraining-pwa-installed';

/**
 * Browser storage that may be unavailable (private windows, blocked site data): then nothing is remembered.
 *
 * @param {Storage} storage localStorage or sessionStorage
 * @param {string} key
 * @param {string|null|undefined} value undefined reads, null removes, a string writes
 * @returns {string|null}
 */
const store = (storage, key, value) => {
    try {
        if (value === undefined) {
            return storage.getItem(key);
        }
        if (value === null) {
            storage.removeItem(key);
        } else {
            storage.setItem(key, value);
        }
    } catch (e) {
        // Not available: nothing remembered.
    }
    return null;
};

const showButtons = (show) => document.querySelectorAll(`${SELECTOR}, .${BAR}`).forEach((button) => {
    button.hidden = !show;
});

/**
 * Gives the "Install <site>" button a place of its own, so it never covers content: in the side bar above the user's name,
 * or at the end of the page where the side bar is closed or not there (phones). Pages without either (the landing page)
 * keep it floating.
 *
 * @param {HTMLElement} bar
 */
const dock = (bar) => {
    const sidebar = document.querySelector('.glass-sidebar');
    const page = document.querySelector('#page.drawers #topofscroll');
    const wide = window.matchMedia('(min-width: 992px)'); // The side bar is there from lg up (_glass.scss).
    const place = () => {
        const inside = sidebar && wide.matches && !document.documentElement.dataset.sidebar;
        const home = inside ? sidebar : page;
        bar.classList.toggle(`${BAR}--docked`, !!home);
        if (inside) {
            sidebar.insertBefore(bar, sidebar.querySelector('.glass-sidebar__user'));
        } else {
            (home || document.body).append(bar);
        }
    };
    place();
    wide.addEventListener('change', place);
    new MutationObserver(place).observe(document.documentElement, {attributes: true, attributeFilter: ['data-sidebar']});
};

/**
 * "Install <site>" button.
 *
 * @param {string} name The site's short name
 */
const addFloatingButton = (name) => {
    if (Date.now() - Number(store(localStorage, DISMISSED)) < DISMISS_FOR || document.querySelector(`.${BAR}`)) {
        return;
    }
    const bar = document.createElement('div');
    bar.className = BAR;
    const install = document.createElement('button');
    install.type = 'button';
    install.className = 'btn btn-primary';
    install.dataset.action = 'theme_eadtraining-install';
    install.innerHTML = '<i class="icon fa fa-download fa-fw" aria-hidden="true"></i>';
    const title = document.createElement('strong');
    title.textContent = M.util.get_string('pwa_installbar', 'theme_eadtraining', name);
    const ready = document.createElement('small');
    ready.textContent = M.util.get_string('pwa_ready', 'theme_eadtraining');
    const text = document.createElement('span');
    text.append(title, ready);
    install.append(text);
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close';
    close.setAttribute('aria-label', M.util.get_string('closebuttontitle', 'moodle'));
    close.addEventListener('click', () => {
        store(localStorage, DISMISSED, String(Date.now()));
        bar.remove();
    });
    bar.append(install, close);
    dock(bar);
};

/**
 * @param {string} name The site's short name, for "Install <name>"
 */
export const init = (name) => {
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register(M.cfg.wwwroot + '/theme/eadtraining/sw.php', {scope: M.cfg.wwwroot + '/'})
            .catch(() => null); // No service worker (e.g. plain HTTP): the site works as before.
    }

    if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone) {
        store(localStorage, INSTALLED, '1'); // Opened as the app: the browser tab hides the button too.
        return;
    }

    const show = () => {
        showButtons(true);
        addFloatingButton(name);
    };
    const installed = () => {
        store(localStorage, INSTALLED, '1');
        showButtons(false);
    };

    let installPrompt = null;
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1); // iPadOS reports itself as a Mac.
    if (!store(localStorage, INSTALLED)) {
        show();
    }
    if (navigator.getInstalledRelatedApps) {
        navigator.getInstalledRelatedApps().then((apps) => apps.length && installed()).catch(() => null);
    }

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault(); // Install from our menu item instead of the browser's banner.
        installPrompt = e;
        store(localStorage, INSTALLED, null); // Installable, so not installed (removed since): offer it again.
        show();
    });
    window.addEventListener('appinstalled', () => {
        installPrompt = null;
        installed();
    });

    document.addEventListener('click', async(e) => {
        if (!e.target.closest(SELECTOR)) {
            return;
        }
        if (installPrompt) {
            const prompt = installPrompt;
            installPrompt = null; // The browser's dialog opens once; afterwards the button explains the menu instead.
            prompt.prompt();
            if ((await prompt.userChoice).outcome === 'accepted') {
                installed();
            }
        } else {
            const [title, body] = await getStrings([
                {key: 'pwa_install', component: 'theme_eadtraining', param: name},
                {key: ios ? 'pwa_ios' : 'pwa_menu', component: 'theme_eadtraining'},
            ]);
            Notification.alert(title, body);
        }
    });
};
