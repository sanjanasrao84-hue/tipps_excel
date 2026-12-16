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
 * Tiny Gumlet toolbar button and menu item.
 *
 * @module      tiny_gumlet/commands
 * @copyright   2026
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getButtonImage} from 'editor_tiny/utils';
import {getString} from 'core/str';
import {component, buttonName, icon} from './common';
import {handleAction} from './ui';

// Activities with their own place for the content, or that often open without showing their description.
const NOT_IN_DESCRIPTION = ['page', 'book', 'resource', 'url', 'folder'];

/**
 * Whether students would see a video added in an editor.
 *
 * Not in the description of the activities above, and not in the description of a course, which is for people who are
 * not in the course yet. Where the description is what students read (assignment, quiz, forum, label, ...) it is.
 *
 * @param {TinyMCE.Editor} editor
 * @returns {boolean}
 */
const isPlaceForVideo = (editor) => {
    if (document.body.id === 'page-course-edit') {
        return false;
    }
    const modulename = editor.getElement().form?.querySelector('input[name="modulename"]')?.value;
    return editor.id !== 'id_introeditor' || !NOT_IN_DESCRIPTION.includes(modulename);
};

export const getSetup = async() => {
    const [buttonText, uploadText, buttonImage] = await Promise.all([
        getString('buttontitle', component),
        getString('tab_upload', component),
        getButtonImage('icon', component),
    ]);

    return (editor) => {
        if (!isPlaceForVideo(editor)) {
            // The toolbar and the menu leave out what is not registered.
            return;
        }
        editor.ui.registry.addIcon(icon, buttonImage.html);
        // The Upload video button of the File and Folder forms (filter_gumlet) opens a new Page with this in its address.
        if (window.location.hash === '#uploadvideo' && editor.id === 'id_page') {
            editor.once('init', () => {
                // Not again when the form is reloaded.
                window.history.replaceState(null, '', window.location.pathname + window.location.search);
                handleAction(editor);
            });
        }
        editor.ui.registry.addButton(buttonName, {
            icon,
            // Labelled and highlighted (styles.css), so teachers find it without knowing the icon.
            text: uploadText,
            tooltip: buttonText,
            onAction: () => handleAction(editor),
        });
        editor.ui.registry.addMenuItem(buttonName, {
            icon,
            text: buttonText,
            onAction: () => handleAction(editor),
        });
    };
};
