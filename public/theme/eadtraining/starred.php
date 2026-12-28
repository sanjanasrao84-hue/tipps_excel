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
 * Starred updates (the star in the navbar): the updates the user starred on Home, however old (local\important).
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use theme_eadtraining\local\important;

require_once(__DIR__ . '/../../config.php');
// Loaded directly: Moodle's class list is cached, so a newly added class is only autoloaded after a cache purge.
require_once(__DIR__ . '/classes/local/home_feed.php');

require_login(null, false);
if (isguestuser()) {
    redirect(new moodle_url('/'));
}

$title = get_string('hf_important', 'theme_eadtraining');
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/theme/eadtraining/starred.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->requires->js_call_amd('theme_eadtraining/important', 'init');

// Before the upgrade that adds the table there is nothing to show.
$cards = important::available() ? important::cards() : [];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('theme_eadtraining/starred', [
    'items' => $cards,
    'hasitems' => (bool) $cards,
    'homeurl' => (new moodle_url('/', ['redirect' => 0]))->out(false),
]);
echo $OUTPUT->footer();
