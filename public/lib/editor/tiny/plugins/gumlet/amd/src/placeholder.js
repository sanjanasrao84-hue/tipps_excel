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
 * Show [gumlet ...] shortcodes in the editor as video cards that cannot be typed into, so a video id cannot be broken
 * by accident. The card is selected and deleted as a whole. Only the editor shows cards: the content read from the
 * editor (save, source view, autosave) still holds the plain shortcode that filter_gumlet turns into the player.
 *
 * @module      tiny_gumlet/placeholder
 * @copyright   2026
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {getStrings} from 'core/str';
import {getContextId, registerPlaceholderSelectors} from 'editor_tiny/options';
import {component} from './common';
import {openPreview} from './preview';

const CARD = 'tiny-gumlet-card';

// A shortcode as filter_gumlet reads it; the quotes may come HTML-encoded.
const SHORTCODE = /\[gumlet\s+((?:[A-Za-z0-9_=\s"'-]|&quot;|&#0?39;)+)\]/g;

// A card, as the editor serializes it: the shortcode's attributes are URI-encoded in data-gumlet.
const CARDHTML = /<span\b[^>]*\bdata-gumlet="([^"]*)"[^>]*>[\s\S]*?<\/span>/g;

const CSS = `
.${CARD} {
    display: inline-block;
    max-width: 100%;
    margin: 2px 0;
    padding: 6px 12px 6px 10px;
    border-radius: 6px;
    background: #1f2937;
    color: #fff;
    font: 600 14px/1.4 system-ui, sans-serif;
    cursor: default;
    user-select: none;
    vertical-align: middle;
}
.${CARD}::before {
    content: "\\25B6";
    display: inline-block;
    margin-right: 8px;
    padding: 1px 6px;
    border-radius: 4px;
    background: #ef4444;
    font-size: 11px;
}
.${CARD}.is-missing { background: #991b1b; }
.${CARD}[data-mce-selected] { outline: 3px solid #3b82f6; outline-offset: 1px; }
`;

const escapeHtml = (text) => text.replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);

/**
 * Get the editor setup function, once the strings are loaded.
 *
 * @returns {Promise<Function>}
 */
export const getSetup = async() => {
    const [label, processing, missing, hint, watch, remove] = await getStrings([
        {key: 'cardlabel', component},
        {key: 'cardprocessing', component},
        {key: 'cardmissing', component},
        {key: 'cardhint', component},
        {key: 'cardwatch', component},
        {key: 'cardremove', component},
    ]);

    const toCards = (html) => html.replace(SHORTCODE, (match, encoded) => {
        const attrs = encoded.replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").trim().replace(/\s+/g, ' ');
        const id = (attrs.match(/\bid\s*=\s*["']?([A-Za-z0-9_-]+)/) || [])[1] || '';
        return `<span class="${CARD}" contenteditable="false" data-gumlet="${encodeURIComponent(attrs)}"` +
            ` data-gumlet-id="${escapeHtml(id)}" title="${escapeHtml(hint)}">${escapeHtml(label)}</span>`;
    });

    const toShortcodes = (html) => html.replace(CARDHTML, (match, encoded) => {
        try {
            return `[gumlet ${decodeURIComponent(encoded)}]`;
        } catch (e) {
            return match;
        }
    });

    /**
     * Put the title and status of each new card's video on it.
     *
     * @param {TinyMCE.Editor} editor
     */
    const loadTitles = (editor) => {
        const cards = [...editor.getBody().querySelectorAll(`.${CARD}:not([data-gumlet-loaded])`)];
        cards.forEach((card) => card.setAttribute('data-gumlet-loaded', '1'));
        const ids = [...new Set(cards.map((card) => card.dataset.gumletId)
            .filter((id) => /^[A-Za-z0-9_-]{10,64}$/.test(id)))];
        if (!ids.length) {
            return;
        }
        fetchMany([{
            methodname: 'tiny_gumlet_get_videos',
            args: {contextid: getContextId(editor), videoids: ids},
        }])[0].then((videos) => {
            const byid = Object.fromEntries(videos.map((video) => [video.videoid, video]));
            editor.undoManager.ignore(() => {
                cards.forEach((card) => {
                    const video = byid[card.dataset.gumletId];
                    if (!video) {
                        return;
                    }
                    let text = video.found ? (video.title || label) : missing;
                    if (video.found && video.status && video.status !== 'ready') {
                        text = processing.replace('{$a}', text);
                    }
                    card.textContent = text;
                    card.classList.toggle('is-missing', !video.found);
                });
            });
            // Look again every minute until Gumlet is done with the video.
            const waiting = cards.filter((card) => {
                const video = byid[card.dataset.gumletId];
                return video && video.found && !['ready', 'errored', 'deleted'].includes(video.status);
            });
            if (waiting.length) {
                setTimeout(() => {
                    if (!editor.removed) {
                        waiting.forEach((card) => card.removeAttribute('data-gumlet-loaded'));
                        loadTitles(editor);
                    }
                }, 65000);
            }
            return null;
        }).catch(() => null);
    };

    return (editor) => {
        registerPlaceholderSelectors(editor, [`.${CARD}`]);

        // The buttons shown at a card that has been clicked.
        const selectedCard = () => editor.selection.getNode().closest(`.${CARD}`);
        editor.ui.registry.addButton(`${component}_watch`, {
            icon: 'preview',
            text: watch,
            onAction: () => openPreview(editor, selectedCard().dataset.gumletId),
        });
        editor.ui.registry.addButton(`${component}_remove`, {
            icon: 'remove',
            text: remove,
            // Like the Delete key: only from this text, the video itself is kept. Undo brings it back.
            onAction: () => {
                editor.selection.select(selectedCard());
                editor.execCommand('Delete');
            },
        });
        editor.ui.registry.addContextToolbar(`${component}_card`, {
            predicate: (node) => node.classList?.contains(CARD),
            items: `${component}_watch ${component}_remove`,
            position: 'node',
            scope: 'node',
        });

        editor.on('init', () => {
            editor.dom.addStyle(CSS);
        });
        editor.on('dblclick', (e) => {
            const card = e.target.closest?.(`.${CARD}`);
            if (card?.dataset.gumletId) {
                e.preventDefault();
                openPreview(editor, card.dataset.gumletId);
            }
        });
        editor.on('BeforeSetContent', (e) => {
            if (typeof e.content === 'string' && e.format !== 'text') {
                e.content = toCards(e.content);
            }
        });
        editor.on('GetContent', (e) => {
            if (typeof e.content === 'string') {
                e.content = toShortcodes(e.content);
            }
        });
        editor.on('SetContent', () => {
            editor.getBody().querySelectorAll(`.${CARD}:not([contenteditable])`).forEach((card) => {
                card.contentEditable = false;
            });
            loadTitles(editor);
        });
    };
};
