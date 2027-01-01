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
 * The editorial feed, for everybody: every published post, by kind.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_editorial\post;

$kind = optional_param('kind', '', PARAM_ALPHA);
$page = max(0, optional_param('page', 0, PARAM_INT));
$perpage = 12;
$kind = isset(post::KINDS[$kind]) ? $kind : '';

if (!empty($CFG->forcelogin)) {
    require_login(null, false);
}
$title = get_string('pluginname', 'local_editorial');
$url = new moodle_url('/local/editorial/index.php', $kind ? ['kind' => $kind] : []);
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url, $page ? ['page' => $page] : []);
$PAGE->set_pagelayout('standard');
$PAGE->set_title($title);
$PAGE->set_heading($title);
post::require_read();

$kinds = $kind ? [$kind] : [];
$cards = post::cards(post::published($perpage, $page * $perpage, $kinds));
$tabs = [['name' => get_string('allkinds', 'local_editorial'), 'url' => (new moodle_url('/local/editorial/index.php'))->out(false),
    'active' => !$kind]];
foreach (array_keys(post::KINDS) as $key) {
    $tabs[] = ['name' => get_string("kind_$key", 'local_editorial'), 'active' => $key === $kind,
        'url' => (new moodle_url('/local/editorial/index.php', ['kind' => $key]))->out(false)];
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_editorial/feed', [
    'tabs' => $tabs,
    'posts' => $cards,
    'hasposts' => (bool) $cards,
    'addurl' => post::can_write() ? (new moodle_url('/local/editorial/edit.php'))->out(false) : '',
    'manageurl' => (new moodle_url('/local/editorial/manage.php'))->out(false),
]);
echo $OUTPUT->paging_bar(post::count($kinds), $page, $perpage, $url);
echo $OUTPUT->footer();
