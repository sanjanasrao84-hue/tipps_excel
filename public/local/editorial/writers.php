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
 * Who may write in the Featured Feed besides the administrators: a role is chosen, then people of that role are ticked.
 * Administrators only.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_editorial\editor_role;
use local_editorial\post;
use local_editorial\writer_list;

$roleid = optional_param('role', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_NOTAGS));
$page = max(0, optional_param('page', 0, PARAM_INT));
$perpage = 1000; // In practice the whole role; more would be too many fields for one form (max_input_vars).

$base = new moodle_url('/local/editorial/writers.php');
$url = new moodle_url($base, array_filter(['role' => $roleid, 'search' => $search], fn($value) => $value !== 0 && $value !== ''));
$pageurl = new moodle_url($url, $page ? ['page' => $page] : []);
admin_externalpage_setup('local_editorial_writers', '', null, $pageurl);
if (!post::can_manage()) {
    throw new moodle_exception('error_adminonly', 'local_editorial');
}

if (optional_param('save', 0, PARAM_BOOL)) {
    require_sesskey();
    writer_list::save(optional_param_array('shown', [], PARAM_INT), optional_param_array('writers', [], PARAM_INT));
    redirect($pageurl, get_string('writers_saved', 'local_editorial'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($remove = optional_param('remove', 0, PARAM_INT)) {
    require_sesskey();
    writer_list::save([$remove], []);
    redirect($pageurl, get_string('writers_removed', 'local_editorial'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$roles = [writer_list::CURRENT => get_string('writers_current', 'local_editorial', count(writer_list::current()))] + writer_list::roles();
$chosen = isset($roles[$roleid]);
[$users, $total] = $chosen ? writer_list::users($roleid, $search, $page * $perpage, $perpage) : [[], 0];
$writers = post::writers();
$editors = editor_role::userids(); // They write because of their role, which is taken away on Assign system roles.
$rows = [];
foreach ($users as $user) {
    $admin = is_siteadmin($user->id);
    $byrole = $admin || in_array((int) $user->id, $editors, true);
    $canwrite = $byrole || in_array((int) $user->id, $writers, true);
    $rows[] = ['id' => (int) $user->id, 'name' => fullname($user), 'email' => $user->email, 'byrole' => $byrole,
        'rolename' => $byrole ? get_string($admin ? 'administrator' : 'role_feededitor', $admin ? '' : 'local_editorial') : '',
        'checked' => $canwrite, 'canremove' => $canwrite && !$byrole,
        'status' => get_string($canwrite ? 'writers_yes' : 'writers_no', 'local_editorial')];
}
$select = new single_select($base, 'role', $roles, $chosen ? $roleid : '',
    ['' => get_string('writers_chooserole', 'local_editorial')], 'led-writers-role');
$select->set_label(get_string('role'));
$toggle = new \core\output\checkbox_toggleall('led-writers', true, ['id' => 'led-writers-all', 'name' => 'led-writers-all',
    'label' => get_string('selectall'), 'labelclasses' => 'visually-hidden', 'selectall' => get_string('selectall'),
    'deselectall' => get_string('deselectall')]);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('writers', 'local_editorial'));
echo $OUTPUT->render_from_template('local_editorial/writers', [
    'roleselect' => $OUTPUT->render($select),
    'chosen' => $chosen,
    'role' => $roleid,
    'search' => $search,
    'users' => $rows,
    'hasusers' => (bool) $rows,
    'total' => $total,
    'toggleall' => $rows ? $OUTPUT->render($toggle) : '',
    'baseurl' => $base->out(false),
    'saveurl' => $pageurl->out(false),
    'sesskey' => sesskey(),
    'manageurl' => (new moodle_url('/local/editorial/manage.php'))->out(false),
]);
echo $OUTPUT->paging_bar($total, $page, $perpage, $url);
echo $OUTPUT->footer();
