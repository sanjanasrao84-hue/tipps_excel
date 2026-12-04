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
 * Help page (the help icon in the navbar): only the help guide of the user's own role.
 *
 * Admins get the admin guide, faculty the faculty guide, students the student guide (see helpdocs::role_guide()).
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use theme_eadtraining\local\helpdocs;

require_once(__DIR__ . '/../../config.php');
// Loaded directly: Moodle's class list is cached, so a newly added class is only autoloaded after a cache purge.
require_once(__DIR__ . '/classes/local/helpdocs.php');

require_login(null, false);

$guide = helpdocs::role_guide((int) $USER->id);

// Labels, with a fallback until the string cache knows the theme's new strings.
$strings = get_string_manager();
$label = function (string $key, string $fallback, $a = null) use ($strings): string {
    return $strings->string_exists($key, 'theme_eadtraining') ? get_string($key, 'theme_eadtraining', $a) : $fallback;
};
$rolename = ['student' => 'Student', 'faculty' => 'Faculty', 'admin' => 'Admin'][$guide];
$title = $label("help_guide_{$guide}", "{$rolename} guide");

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/theme/eadtraining/help.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title($title);
$PAGE->set_heading(get_string('help'));
$PAGE->add_body_class('theme-eadtraining-help-page');
// Own stylesheet (not compiled into the theme CSS); the file time makes browsers fetch a changed version.
$PAGE->requires->css(new moodle_url('/theme/eadtraining/style/helpdocs.css',
    ['v' => (int) @filemtime(__DIR__ . '/style/helpdocs.css')]));

echo $OUTPUT->header();

$parts = helpdocs::parts($guide);
if ($parts === null) {
    echo $OUTPUT->heading($title);
    echo $OUTPUT->notification($label('help_missing', 'This help guide is not available yet.'), 'info');
} else {
    $count = count($parts['sections']);
    echo $OUTPUT->render_from_template('theme_eadtraining/helpdocs', [
        'guide' => $guide,
        'icon' => helpdocs::ICONS[$guide],
        'title' => $title,
        'rolelabel' => $label('help_yourrole', "Your role: {$rolename}", $rolename),
        'intro' => $parts['intro'],
        'sectioncount' => $label('help_sectioncount', "{$count} sections", $count),
        'printlabel' => $label('help_print', 'Print'),
        'backtotoplabel' => $label('help_backtotop', 'Back to top'),
        'sections' => $parts['sections'],
    ]);
}

echo $OUTPUT->footer();
