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
 * Text editors on every page: a short grey hint while the editor is empty ("Type the question students will
 * read..."), gone as soon as something is typed. Display only: the hint is never part of the content.
 *
 * TinyMCE shows the text area's placeholder attribute as its hint (Moodle sets none of its own), so the attribute is
 * set on the editors' text areas; an editor that already started before this ran gets the hint through TinyMCE.
 *
 * @module     theme_eadtraining/editor_placeholder
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Hint on an editor TinyMCE already started.
 *
 * @param {Object} editor TinyMCE editor.
 * @param {String} text
 */
const onEditor = (editor, text) => {
    if (editor.options?.get('placeholder')) {
        return;
    }
    const update = () => {
        const body = editor.getBody();
        if (!body) {
            return;
        }
        if (editor.dom.isEmpty(body)) {
            body.setAttribute('data-mce-placeholder', text);
            body.setAttribute('aria-placeholder', text);
        } else {
            body.removeAttribute('data-mce-placeholder');
            body.removeAttribute('aria-placeholder');
        }
    };
    editor.on('init input change SetContent keyup', update);
    if (editor.initialized) {
        update();
    }
};

/**
 * @param {Array} hints [pattern of the text area's name, hint], first match wins; the last one ('') matches any.
 */
export const init = (hints) => {
    const rules = hints.map(([pattern, text]) => [new RegExp(pattern), text]);
    document.querySelectorAll('textarea[name$="[text]"]').forEach((area) => {
        if (area.placeholder) {
            return;
        }
        const text = rules.find(([re]) => re.test(area.name))?.[1];
        if (!text) {
            return;
        }
        area.placeholder = text;
        const editor = window.tinyMCE?.get(area.id);
        if (editor) {
            onEditor(editor, text);
        }
    });
};
