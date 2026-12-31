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
 * Writes a system update (a site announcement): administrators only.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_editorial\form\system_form;
use local_editorial\post;
use local_editorial\system_updates;

post::setup_page(new moodle_url('/local/editorial/system.php'));
if (!is_siteadmin()) {
    throw new moodle_exception('error_systemadminonly', 'local_editorial', new moodle_url('/local/editorial/manage.php'));
}
$title = get_string('addsystem', 'local_editorial');
$PAGE->navbar->add($title);

$form = new system_form(null, ['forum' => system_updates::forum_to_write()]);
if ($form->is_cancelled()) {
    redirect(new moodle_url('/', ['redirect' => 0]));
}
if ($data = $form->get_data()) {
    $id = system_updates::add($data, $form);
    // The update's page as it opens from Home, with "Back to Home".
    redirect(new moodle_url('/mod/forum/discuss.php', ['d' => $id, 'hfread' => 1]), get_string('system_saved', 'local_editorial'),
        null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo post::write_tabs('system');
echo html_writer::tag('p', get_string('system_intro', 'local_editorial'));
$form->display();
echo $OUTPUT->footer();
