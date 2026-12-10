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
 * A site administrator's colour choice in the Appearance panel (amd/src/appearance.js): it becomes the colour theme
 * of the whole site, landing and login page included (palettes::apply_site(), this site or tenant only), and the
 * administrator's own choice is cleared so they see what everyone sees. Answers in JSON.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

use theme_eadtraining\local\palettes;

require_once(__DIR__ . '/../../config.php');

require_login(null, false);
require_sesskey();
require_capability('moodle/site:config', context_system::instance());

$key = required_param('colortheme', PARAM_ALPHANUMEXT);
if (!in_array($key, palettes::USER_CHOICES, true) || !isset(palettes::all()[$key])) {
    throw new moodle_exception('invalidparameter', 'debug');
}

palettes::apply_site($key);
unset_user_preference(palettes::USERPREF);

echo json_encode(['colortheme' => $key]);
