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
 * One post of the editorial feed, for everybody once it is published.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_editorial\post;

$id = required_param('id', PARAM_INT);

if (!empty($CFG->forcelogin)) {
    require_login(null, false);
}
$PAGE->set_context(context_system::instance());
$PAGE->set_url(post::url($id));
post::require_read();
$post = post::get($id);
if (!$post) {
    throw new moodle_exception('error_notfound', 'local_editorial', new moodle_url('/local/editorial/index.php'));
}
$card = post::cards([$post])[0];
$PAGE->set_pagelayout('standard');
$PAGE->set_title(strip_tags($card['title']));
$PAGE->set_heading(get_string('pluginname', 'local_editorial'));
$PAGE->navbar->add(get_string('pluginname', 'local_editorial'), new moodle_url('/local/editorial/index.php'));
$PAGE->navbar->add($card['title']);

// A video from its address (YouTube, Vimeo, a file); one Moodle cannot play is shown as a link. Shortcodes are in the text.
$video = '';
$link = '';
if ($post->url && in_array($post->kind, ['video', 'link'], true)) {
    $address = new moodle_url($post->url);
    $manager = core_media_manager::instance($PAGE);
    if ($post->kind === 'video' && $manager->can_embed_url($address)) {
        $video = $manager->embed_url($address, strip_tags($card['title']), 0, 0);
    } else {
        $link = $address->out(false);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_editorial/post', $card + [
    'content' => post::content($post),
    'video' => $video,
    'link' => $link,
    'linkhost' => $link ? (string) parse_url($link, PHP_URL_HOST) : '',
    'draft' => !post::is_public($post),
    'canmanage' => post::can_edit($post),
    'editurl' => (new moodle_url('/local/editorial/edit.php', ['id' => $post->id]))->out(false),
    'feedurl' => (new moodle_url('/local/editorial/index.php'))->out(false),
]);
echo $OUTPUT->footer();
