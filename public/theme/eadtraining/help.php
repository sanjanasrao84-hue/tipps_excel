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
 * Help page (the help icon in the navbar): the help guide for the user's role (admin, faculty or student).
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use theme_eadtraining\local\helpdocs;

require_once(__DIR__ . '/../../config.php');

require_login(null, false);

$roleguide = helpdocs::role_guide((int) $USER->id);
$allowed = helpdocs::allowed($roleguide);
$guide = optional_param('guide', $roleguide, PARAM_ALPHA);
if (!in_array($guide, $allowed, true)) {
    $guide = $roleguide;
}

$url = new moodle_url('/theme/eadtraining/help.php', $guide === $roleguide ? [] : ['guide' => $guide]);
$title = get_string('help_guide_' . $guide, 'theme_eadtraining');

$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->set_title($title);
$PAGE->set_heading(get_string('help'));
$PAGE->add_body_class('theme-eadtraining-help-page');

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

if (count($allowed) > 1) {
    $tabs = [];
    foreach (array_reverse($allowed) as $key) {
        $tabs[] = new tabobject($key, new moodle_url('/theme/eadtraining/help.php', ['guide' => $key]),
            get_string('help_guide_' . $key, 'theme_eadtraining'));
    }
    echo $OUTPUT->tabtree($tabs, $guide);
}

$html = helpdocs::html($guide);
if ($html === '') {
    echo $OUTPUT->notification(get_string('help_missing', 'theme_eadtraining'), 'info');
} else {
    echo html_writer::div($html, 'theme-eadtraining-help');
}

echo $OUTPUT->footer();
