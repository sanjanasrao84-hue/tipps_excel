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
 * The menu item is always there, except inside the installed app. Where Chrome / Edge sent beforeinstallprompt it opens
 * their install dialog. Elsewhere (Safari, Firefox, or Chrome holding the event back: already installed, dialog cancelled
 * recently) it explains how to install from the browser: Share > Add to Home Screen on iPhone / iPad, the browser menu
 * on the others.
 *
 * Logged-out visitors (landing page, login, signup) have no menu, so they get the same item as a floating button,
 * which they can close for the rest of the visit.
 *
 * @module     theme_eadtraining/pwa
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import {getStrings} from 'core/str';

const SELECTOR = '[data-action="theme_eadtraining-install"]';
const BAR = 'theme-eadtraining-installbar';
const DISMISSED = 'theme_eadtraining-installbar-closed';

const showButtons = (show) => document.querySelectorAll(`${SELECTOR}, .${BAR}`).forEach((button) => {
    button.hidden = !show;
});

/**
 * Floating "Install app" button for logged-out pages.
 */
const addGuestButton = () => {
    if (sessionStorage.getItem(DISMISSED)) {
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
    title.textContent = M.util.get_string('pwa_installbar', 'theme_eadtraining');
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
        sessionStorage.setItem(DISMISSED, '1');
        bar.remove();
    });
    bar.append(install, close);
    document.body.append(bar);
};

/**
 * @param {boolean} guest Logged out or guest: add the floating button.
 */
export const init = (guest = false) => {
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register(M.cfg.wwwroot + '/theme/eadtraining/sw.php', {scope: M.cfg.wwwroot + '/'})
            .catch(() => null); // No service worker (e.g. plain HTTP): the site works as before.
    }

    if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone) {
        return;
    }

    if (guest) {
        addGuestButton();
    }

    let installPrompt = null;
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1); // iPadOS reports itself as a Mac.
    showButtons(true);

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault(); // Install from our menu item instead of the browser's banner.
        installPrompt = e;
    });
    window.addEventListener('appinstalled', () => {
        installPrompt = null;
        showButtons(false);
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
                showButtons(false);
            }
        } else {
            const [title, body] = await getStrings([
                {key: 'pwa_install', component: 'theme_eadtraining'},
                {key: ios ? 'pwa_ios' : 'pwa_menu', component: 'theme_eadtraining'},
            ]);
            Notification.alert(title, body);
        }
    });
};
