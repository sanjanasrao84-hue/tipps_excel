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
 * Callbacks of filter_gumlet.
 *
 * @package    filter_gumlet
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * On the forms that add a File or a Folder: a button to where a video can be uploaded to the site's video provider.
 *
 * The file box of these forms stores on this server only. The button opens a new Page in the same section with the upload
 * dialogue already open (commands.js of the editor plugins). Shown only to people who may upload, with either provider.
 *
 * @param moodleform_mod $form
 * @param MoodleQuickForm $mform
 */
function filter_gumlet_coursemodule_standard_elements($form, $mform): void {
    $modulename = $form->get_current()->modulename ?? '';
    if (!in_array($modulename, ['resource', 'folder'], true) || $form->get_coursemodule() || !$mform->elementExists('files')) {
        return;
    }
    $canupload = false;
    foreach (['tiny_gumlet', 'tiny_vdocipher'] as $component) {
        $plugin = "$component\\plugininfo";
        $canupload = $canupload || (class_exists($plugin) && $plugin::is_enabled($form->get_context(), [], []));
    }
    $course = $form->get_course();
    if (!$canupload || !course_allowed_module($course, 'page')) {
        return;
    }
    $url = new moodle_url('/course/modedit.php',
        ['add' => 'page', 'course' => $course->id, 'section' => $form->get_section(), 'return' => 0], 'uploadvideo');
    $mform->insertElementBefore($mform->createElement('static', 'gumletuploadvideo', get_string('uploadvideo', 'filter_gumlet'),
        html_writer::link($url, get_string('uploadvideo_button', 'filter_gumlet'), ['class' => 'btn btn-primary']) .
        html_writer::div(get_string('uploadvideo_help', 'filter_gumlet'), 'form-text')), 'files');
}
