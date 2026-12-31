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
 * Writes or changes a post of the editorial feed: administrators, and the people they let write (their own posts).
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_editorial\form\post_form;
use local_editorial\post;

$id = optional_param('id', 0, PARAM_INT);

post::setup_page(new moodle_url('/local/editorial/edit.php', $id ? ['id' => $id] : []));
$context = context_system::instance();
$title = get_string($id ? 'editpost' : 'addpost', 'local_editorial');
$PAGE->navbar->add($title);

$post = $id ? $DB->get_record(post::TABLE, ['id' => $id], '*', MUST_EXIST)
    : (object) ['id' => null, 'content' => '', 'contentformat' => FORMAT_HTML, 'published' => 1];
if ($id && !post::can_edit($post)) {
    throw new moodle_exception('error_notyours', 'local_editorial', new moodle_url('/local/editorial/manage.php'));
}
$post->anonymous = $id && $post->kind === 'casestudy' && $post->published ? 1 : 0;
if (!$post->published || !$id) {
    $post->timepublished = time(); // When a draft is published, not when it was started.
}
$post->topics = $id ? core_tag_tag::get_item_tags_array('local_editorial', post::TAGITEM, $id) : [];
$post = file_prepare_standard_editor($post, 'content', post::editor_options(), $context, 'local_editorial', 'content', $post->id);
$post = file_prepare_standard_filemanager($post, 'image', post::image_options(), $context, 'local_editorial', 'image', $post->id);
$post->id = $id;

$form = new post_form();
$form->set_data($post);
if ($form->is_cancelled()) {
    redirect(new moodle_url('/local/editorial/manage.php'));
}
if ($data = $form->get_data()) {
    $haslink = in_array($data->kind, ['video', 'link'], true);
    $record = (object) ['id' => $id, 'kind' => $data->kind, 'title' => $data->title, 'summary' => $data->summary ?? '',
        'url' => $haslink ? trim($data->url ?? '') : '', 'published' => (int) $data->published, 'topics' => $data->topics ?? []];
    if (!empty($data->timepublished)) {
        $record->timepublished = $data->timepublished;
    }
    $newid = post::save($record);
    // The files need the post's id.
    $data->id = $newid;
    $data = file_postupdate_standard_editor($data, 'content', post::editor_options(), $context, 'local_editorial', 'content',
        $newid);
    $data = file_postupdate_standard_filemanager($data, 'image', post::image_options(), $context, 'local_editorial', 'image',
        $newid);
    $DB->update_record(post::TABLE, ['id' => $newid, 'content' => $data->content, 'contentformat' => $data->contentformat]);
    redirect(post::url($newid), get_string('saved', 'local_editorial'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
if (!$id) {
    echo post::write_tabs('feed');
}
$form->display();
echo $OUTPUT->footer();
