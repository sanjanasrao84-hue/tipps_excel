<?php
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
 * Service worker (PWA), registered by amd/src/pwa.js with the whole site as its scope.
 *
 * Served by PHP only to send Service-Worker-Allowed, which lets a script in this folder control the whole site.
 * It does not load Moodle: no database, no session.
 *
 * What it does: shows offline.html when a page can't be loaded because there is no network. Nothing else.
 * It stores no page, file or data of any user. Every request goes to the server exactly as without it; POST requests
 * (forms, uploads, quiz answers, payments) and other sites' requests are not touched at all. CSS, JS and images keep
 * using the browser's own cache (Moodle already sends them with revision numbers and "immutable").
 *
 * To remove it from every browser (rollback): replace the JavaScript below with
 *     self.addEventListener('install', () => self.skipWaiting());
 *     self.addEventListener('activate', () => self.registration.unregister());
 * and keep this file. Deleting it would leave installed copies running.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing, moodle.Files.MoodleInternal.MoodleInternalGlobalState
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache');
header('Service-Worker-Allowed: /');
?>
const CACHE = 'eadtraining-offline-v1';
const OFFLINE = new URL('offline.html', self.location).href;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.add(OFFLINE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async() => {
        const names = await caches.keys();
        await Promise.all(names.filter((name) => name.startsWith('eadtraining-') && name !== CACHE)
            .map((name) => caches.delete(name)));
        if (self.registration.navigationPreload) {
            // The page request starts while the worker wakes up, so pages are not slower.
            await self.registration.navigationPreload.enable();
        }
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.mode !== 'navigate' || request.method !== 'GET') {
        return;
    }
    event.respondWith((async() => {
        try {
            return (await event.preloadResponse) || await fetch(request);
        } catch (e) {
            return (await caches.match(OFFLINE)) || Response.error();
        }
    })());
});
