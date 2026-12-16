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
 * Watch a video before the page is saved: in the dialogue when it is picked, or from its card in the editor.
 *
 * @module      tiny_gumlet/preview
 * @copyright   2026
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import Modal from 'core/modal';
import {getString} from 'core/str';
import {getContextId} from 'editor_tiny/options';
import {component} from './common';

// The files uploaded from this page, by video id: they can be watched while Gumlet is still getting the video ready.
const uploaded = new Map();

/**
 * Remember the file of a video that was just uploaded, for its preview.
 *
 * @param {string} videoid
 * @param {File} file
 */
export const rememberFile = (videoid, file) => uploaded.set(videoid, URL.createObjectURL(file));

/**
 * Show the player of a video in an element, or why it cannot be played now.
 *
 * @param {TinyMCE.Editor} editor
 * @param {HTMLElement} container
 * @param {string} videoid
 */
export const showPreview = async(editor, container, videoid) => {
    container.dataset.videoid = videoid;
    if (uploaded.has(videoid)) {
        const video = document.createElement('video');
        video.controls = true;
        video.setAttribute('aria-label', await getString('preview', component));
        video.style.cssText = 'display: block; width: 100%; aspect-ratio: 16 / 9; background: #000;';
        video.addEventListener('error', () => {
            // A format that the browser cannot play: wait for Gumlet's player instead.
            uploaded.delete(videoid);
            showPreview(editor, container, videoid);
        }, {once: true});
        video.src = uploaded.get(videoid);
        container.replaceChildren(video);
        return;
    }
    container.textContent = await getString('previewloading', component);
    let reply;
    try {
        reply = await fetchMany([{
            methodname: 'tiny_gumlet_get_preview',
            args: {contextid: getContextId(editor), videoid},
        }])[0];
    } catch (error) {
        reply = {url: '', message: error.message || String(error)};
    }
    // Another video was picked meanwhile.
    if (container.dataset.videoid !== videoid) {
        return;
    }
    if (!reply.url) {
        container.textContent = reply.message;
        if (reply.waiting) {
            // Show the player by itself once the video is ready, if the dialogue is still open on this video.
            setTimeout(() => {
                if (container.isConnected && container.dataset.videoid === videoid) {
                    showPreview(editor, container, videoid);
                }
            }, 20000);
        }
        return;
    }
    const frame = document.createElement('iframe');
    frame.title = await getString('preview', component);
    frame.allow = 'encrypted-media; autoplay; fullscreen; picture-in-picture';
    frame.referrerPolicy = 'origin';
    frame.style.cssText = 'display: block; width: 100%; aspect-ratio: 16 / 9; border: 0;';
    frame.src = reply.url;
    container.replaceChildren(frame);
};

/**
 * Open a dialogue with the player of a video.
 *
 * @param {TinyMCE.Editor} editor
 * @param {string} videoid
 */
export const openPreview = async(editor, videoid) => {
    const modal = await Modal.create({
        title: await getString('preview', component),
        body: '<div data-region="preview" aria-live="polite"></div>',
        large: true,
        show: true,
        removeOnClose: true,
    });
    await showPreview(editor, modal.getRoot()[0].querySelector('[data-region="preview"]'), videoid);
};
