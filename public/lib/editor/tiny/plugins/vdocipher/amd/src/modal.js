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
 * Tiny VdoCipher dialogue.
 *
 * @module      tiny_vdocipher/modal
 * @copyright   2026
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';

export default class VdoCipherModal extends Modal {
    static TYPE = 'tiny_vdocipher/modal';
    static TEMPLATE = 'tiny_vdocipher/modal';

    registerEventListeners() {
        super.registerEventListeners();
        this.registerCloseOnCancel();
        // Triggers the save event; ui.js always prevents the default close and closes the dialogue itself.
        this.registerCloseOnSave();
    }

    configure(modalConfig) {
        modalConfig.large = true;
        modalConfig.show = true;
        modalConfig.removeOnClose = true;
        super.configure(modalConfig);
    }
}

VdoCipherModal.registerModalType();
