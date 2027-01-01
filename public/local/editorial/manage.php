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
 * The posts of the editorial feed, drafts too: every one for administrators and feed editors, their own for the other writers.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_editorial\post;
use theme_eadtraining\local\lists;

$delete = optional_param('delete', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$perpage = 30;

$url = new moodle_url('/local/editorial/manage.php');
post::setup_page($url);
$mine = post::can_edit_all() ? [] : ['userid' => $USER->id];

if ($delete) {
    $post = $DB->get_record(post::TABLE, ['id' => $delete], '*', MUST_EXIST);
    if (!post::can_edit($post)) {
        throw new moodle_exception('error_notyours', 'local_editorial', $url);
    }
    if (optional_param('confirm', 0, PARAM_BOOL)) {
        require_sesskey();
        post::delete($delete);
        redirect($url, get_string('deleted', 'local_editorial'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(get_string('deleteconfirm', 'local_editorial', format_string($post->title)),
        new moodle_url($url, ['delete' => $delete, 'confirm' => 1]), $url);
    echo $OUTPUT->footer();
    die();
}

$rows = [];
foreach ($DB->get_records(post::TABLE, $mine, 'timepublished DESC, id DESC', '*', $page * $perpage, $perpage) as $post) {
    $status = post::is_public($post) ? 'status_published' : ($post->published ? 'status_scheduled' : 'status_draft');
    $rows[] = [
        'title' => format_string($post->title),
        'kind' => get_string('kind_' . $post->kind, 'local_editorial'),
        'status' => get_string($status, 'local_editorial'),
        'live' => $status === 'status_published',
        'date' => userdate($post->timepublished, get_string('strftimedatetimeshort', 'langconfig')),
        'url' => post::url((int) $post->id)->out(false),
        'actions' => lists::menu([
            ['i/edit', new moodle_url('/local/editorial/edit.php', ['id' => $post->id]), get_string('edit')],
            ['t/delete', new moodle_url($url, ['delete' => $post->id]), get_string('delete'), ['class' => 'text-danger']],
        ], format_string($post->title)),
    ];
}

lists::labels();
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($mine ? 'myposts' : 'pluginname', 'local_editorial'));
echo $OUTPUT->render_from_template('local_editorial/manage', [
    'posts' => $rows,
    'hasposts' => (bool) $rows,
    'addurl' => (new moodle_url('/local/editorial/edit.php'))->out(false),
    'writersurl' => post::can_manage() ? (new moodle_url('/local/editorial/writers.php'))->out(false) : '',
]);
echo $OUTPUT->paging_bar($DB->count_records(post::TABLE, $mine), $page, $perpage, $url);
echo $OUTPUT->footer();
