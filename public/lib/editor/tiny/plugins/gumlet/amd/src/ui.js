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
 * Tiny Gumlet dialogue logic: upload the file from the browser straight to Gumlet, or take an existing video id,
 * and insert the [gumlet id="..."] shortcode that filter_gumlet turns into the player.
 *
 * @module      tiny_gumlet/ui
 * @copyright   2026
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {getString} from 'core/str';
import {add as addToast} from 'core/toast';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {getContextId} from 'editor_tiny/options';
import Modal from './modal';
import {component} from './common';
import {openPreview, rememberFile, showPreview} from './preview';

const VIDEO_ID = /^[A-Za-z0-9_-]{10,64}$/;

// The most Gumlet takes in one request.
const MAX_BYTES = 5 * 1024 * 1024 * 1024;

/**
 * Open the dialogue.
 *
 * @param {TinyMCE.Editor} editor
 */
export const handleAction = async(editor) => {
    const bookmark = editor.selection.getBookmark();
    const modal = await Modal.create({
        templateContext: {elementid: editor.id},
    });
    const root = modal.getRoot()[0];
    const form = root.querySelector('form');
    const state = {xhr: null};

    const field = (name) => form.querySelector(`[name="${name}"]`);
    const showError = (message) => {
        const box = root.querySelector('[data-region="error"]');
        box.textContent = message;
        box.classList.toggle('d-none', !message);
    };
    const setBusy = (busy) => {
        // The video id field stays disabled: it is filled by picking a video from the search results.
        form.querySelectorAll('input:not([name="videoid"]), button').forEach((el) => {
            el.disabled = busy;
        });
        root.querySelector('[data-action="save"]').disabled = busy;
        root.querySelector('[data-region="progress"]').classList.toggle('d-none', !busy);
    };
    const setProgress = async(percent) => {
        const bar = root.querySelector('[data-region="progress"] .progress-bar');
        bar.style.width = `${percent}%`;
        bar.setAttribute('aria-valuenow', percent);
        bar.textContent = await getString('uploading', component, percent);
    };
    const insert = (videoid) => {
        editor.focus();
        editor.selection.moveToBookmark(bookmark);
        editor.insertContent(`<p>[gumlet id="${videoid}"]</p>`);
    };

    // Ask before closing while an upload runs; abort it once closed.
    modal.getRoot().on(ModalEvents.cancel, (e) => {
        if (!state.xhr) {
            return;
        }
        e.preventDefault();
        getString('uploadinprogress', component)
            .then((question) => Notification.saveCancelPromise(
                getString('cancelupload', component), question, getString('cancelupload', component)))
            .then(() => modal.destroy())
            .catch(() => null);
    });
    modal.getRoot().on(ModalEvents.hidden, () => {
        if (state.xhr) {
            state.xhr.abort();
            state.xhr = null;
        }
    });

    modal.getRoot().on(ModalEvents.save, async(e) => {
        e.preventDefault();
        showError('');
        const uploading = root.querySelector('[data-tab="upload"].active') !== null;

        if (!uploading) {
            const videoid = field('videoid').value.trim();
            if (!VIDEO_ID.test(videoid)) {
                showError(await getString('invalidid', component));
                return;
            }
            insert(videoid);
            modal.destroy();
            return;
        }

        const title = field('title').value.trim();
        const file = field('file').files[0];
        if (!file) {
            showError(await getString('nofile', component));
            return;
        }
        if (file.size > MAX_BYTES) {
            showError(await getString('filetoolarge', component));
            return;
        }
        if (!title) {
            showError(await getString('notitle', component));
            return;
        }

        const pending = new Pending('tiny_gumlet/upload');
        setBusy(true);
        await setProgress(0);
        try {
            const credentials = await fetchMany([{
                methodname: 'tiny_gumlet_get_upload_credentials',
                args: {contextid: getContextId(editor), title},
            }])[0];

            await uploadFile(credentials.uploadlink, file, state, setProgress,
                await getString('uploadblocked', component));

            insert(credentials.videoid);
            // A new Page is named after its video, unless it has a name.
            const name = document.getElementById('id_name');
            if (editor.id === 'id_page' && name && !name.value.trim()) {
                name.value = title;
                name.dispatchEvent(new Event('change', {bubbles: true}));
            }
            state.xhr = null;
            modal.destroy();
            rememberFile(credentials.videoid, file);
            openPreview(editor, credentials.videoid).catch(Notification.exception);
            addToast(await getString('uploaddone', component));
        } catch (error) {
            state.xhr = null;
            setBusy(false);
            showError(await getString('uploadfailed', component, error.message || String(error)));
        } finally {
            pending.resolve();
        }
    });

    // Default the title to the file name.
    field('file').addEventListener('change', () => {
        const file = field('file').files[0];
        if (file && !field('title').value.trim()) {
            field('title').value = file.name.replace(/\.[^.]+$/, '');
        }
    });

    // Enter in a field must not submit the form (it would reload the page).
    form.addEventListener('submit', (e) => e.preventDefault());

    setupSearch(editor, root, field, () => {
        insert(field('videoid').value.trim());
        modal.destroy();
    });
};

/**
 * Format a duration in seconds as m:ss or h:mm:ss.
 *
 * @param {number} seconds
 * @returns {string}
 */
const formatDuration = (seconds) => {
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = String(seconds % 60).padStart(2, '0');
    return h ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
};

/**
 * Search box of the Existing video tab: lists the newest videos when the tab opens, and searches by title as the user
 * types. Clicking a result fills in its id; double-clicking inserts it.
 *
 * @param {TinyMCE.Editor} editor
 * @param {HTMLElement} root the dialogue
 * @param {Function} field returns the form field of a name
 * @param {Function} insertSelected inserts the video in the id field and closes the dialogue
 */
const setupSearch = (editor, root, field, insertSelected) => {
    const results = root.querySelector('[data-region="results"]');
    const status = root.querySelector('[data-region="searchstatus"]');
    let timer = null;
    let sequence = 0;
    let loaded = false;

    const select = (item) => {
        results.querySelectorAll('[role="option"]').forEach((el) => {
            el.classList.toggle('active', el === item);
            el.setAttribute('aria-selected', el === item ? 'true' : 'false');
        });
        const preview = root.querySelector('[data-region="preview"]');
        if (field('videoid').value !== item.dataset.videoid || !preview.hasChildNodes()) {
            showPreview(editor, preview, item.dataset.videoid);
        }
        field('videoid').value = item.dataset.videoid;
    };

    const render = async(videos) => {
        results.replaceChildren();
        if (!videos.length) {
            status.textContent = await getString('searchnone', component);
            return;
        }
        status.textContent = '';
        const processing = await getString('cardprocessing', component, '');
        videos.forEach((video) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'list-group-item list-group-item-action d-flex align-items-center gap-3';
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', 'false');
            item.dataset.videoid = video.videoid;

            const thumb = document.createElement(video.poster ? 'img' : 'span');
            thumb.className = 'flex-shrink-0 rounded bg-dark';
            thumb.style.cssText = 'width: 80px; height: 45px; object-fit: cover;';
            if (video.poster) {
                thumb.src = video.poster;
                thumb.alt = '';
                thumb.loading = 'lazy';
                // A workspace with signed URLs may refuse the thumbnail: show the dark box instead of a broken image.
                thumb.addEventListener('error', () => {
                    thumb.removeAttribute('src');
                });
            }

            const text = document.createElement('span');
            text.className = 'text-start text-truncate';
            const title = document.createElement('strong');
            title.className = 'd-block text-truncate';
            title.textContent = video.title || video.videoid;
            const meta = document.createElement('small');
            meta.className = 'd-block text-muted text-truncate';
            meta.textContent = [
                video.length ? formatDuration(video.length) : '',
                video.status && video.status !== 'ready' ? processing.trim() : '',
                video.videoid,
            ].filter(Boolean).join(' · ');
            text.append(title, meta);

            item.append(thumb, text);
            item.addEventListener('click', () => select(item));
            item.addEventListener('dblclick', () => {
                select(item);
                insertSelected();
            });
            if (item.dataset.videoid === field('videoid').value.trim()) {
                item.classList.add('active');
                item.setAttribute('aria-selected', 'true');
            }
            results.append(item);
        });
    };

    const search = async() => {
        const current = ++sequence;
        const pending = new Pending('tiny_gumlet/search');
        status.textContent = await getString('searching', component);
        try {
            const videos = await fetchMany([{
                methodname: 'tiny_gumlet_search_videos',
                args: {contextid: getContextId(editor), query: field('search').value.trim()},
            }])[0];
            // A slower answer to an older query must not replace the newer one.
            if (current === sequence) {
                await render(videos);
            }
        } catch (error) {
            if (current === sequence) {
                results.replaceChildren();
                status.textContent = await getString('searchfailed', component, error.message || String(error));
            }
        } finally {
            pending.resolve();
        }
    };

    root.querySelector('[data-tab="existing"]').addEventListener('click', () => {
        if (!loaded) {
            loaded = true;
            search();
        }
    });
    field('search').addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(search, 400);
    });
    field('search').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            clearTimeout(timer);
            search();
        }
    });
};

/**
 * Send the file to its signed upload link.
 *
 * @param {string} uploadlink from tiny_gumlet_get_upload_credentials
 * @param {File} file
 * @param {Object} state holds the request, so closing the dialogue can abort it
 * @param {Function} onProgress called with the percentage sent
 * @param {string} blocked message when the browser could not send the file
 * @returns {Promise}
 */
const uploadFile = (uploadlink, file, state, onProgress, blocked) => new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    state.xhr = xhr;
    xhr.upload.addEventListener('progress', (e) => {
        if (e.lengthComputable) {
            onProgress(Math.floor((e.loaded / e.total) * 100));
        }
    });
    xhr.addEventListener('load', () => {
        if (xhr.status >= 200 && xhr.status < 300) {
            resolve();
        } else {
            const message = xhr.responseXML?.querySelector('Message')?.textContent;
            reject(new Error(message || `HTTP ${xhr.status}`));
        }
    });
    xhr.addEventListener('error', () => reject(new Error(blocked)));
    xhr.addEventListener('abort', () => reject(new Error('Cancelled')));
    xhr.open('PUT', uploadlink);
    xhr.send(file);
});
