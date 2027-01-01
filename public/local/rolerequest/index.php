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
 * Site admins approve or reject the Faculty / Admin roles asked for at signup.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_rolerequest\manager;

admin_externalpage_setup('local_rolerequest');   // Site admins only (moodle/site:config).

$url = new moodle_url('/local/rolerequest/index.php');
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    $requestid = required_param('id', PARAM_INT);
    if ($action === 'approve') {
        manager::approve($requestid, $USER->id);
        redirect($url, get_string('approvedmsg', 'local_rolerequest'), null, \core\output\notification::NOTIFY_SUCCESS);
    } else if ($action === 'reject') {
        manager::reject($requestid, $USER->id);
        redirect($url, get_string('rejectedmsg', 'local_rolerequest'), null, \core\output\notification::NOTIFY_INFO);
    }
    throw new moodle_exception('invalidaction', 'error');
}

$namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
$requests = $DB->get_records_sql(
    "SELECT r.*, u.email, u.confirmed, u.deleted, $namefields
       FROM {local_rolerequest} r
       JOIN {user} u ON u.id = r.userid
      ORDER BY CASE WHEN r.status = :pending THEN 0 ELSE 1 END, r.timecreated DESC",
    ['pending' => manager::PENDING], 0, 200);

$roles = role_fix_names(get_all_roles());
$choices = manager::signup_choices(array_column($requests, 'userid'));
$button = function(stdClass $request, string $action, string $type) use ($url, $OUTPUT): string {
    return $OUTPUT->render(new single_button(
        new moodle_url($url, ['action' => $action, 'id' => $request->id, 'sesskey' => sesskey()]),
        get_string($action, 'local_rolerequest'), 'post', $type));
};

$table = new html_table();
$table->head = [get_string('user'), get_string('requestedrole', 'local_rolerequest'),
    get_string('requested', 'local_rolerequest'), get_string('status'), get_string('actions')];
$table->attributes['class'] = 'generaltable align-middle';
foreach ($requests as $request) {
    $name = html_writer::link(new moodle_url('/user/profile.php', ['id' => $request->userid]), fullname($request),
        ['class' => 'fw-bold']);
    if (!$request->confirmed) {
        $name .= ' ' . html_writer::span(get_string('notconfirmed', 'local_rolerequest'), 'badge bg-warning text-dark');
    }
    $name .= html_writer::div(s($request->email), 'small text-body-secondary');
    if ((int) $request->status === manager::PENDING) {
        $status = html_writer::span(get_string('status_pending', 'local_rolerequest'), 'badge bg-info text-dark');
        $actions = $request->deleted ? '' : $button($request, 'approve', 'primary') . $button($request, 'reject', 'secondary');
    } else {
        $approved = (int) $request->status === manager::APPROVED;
        $status = html_writer::span(get_string($approved ? 'status_approved' : 'status_rejected', 'local_rolerequest'),
            'badge ' . ($approved ? 'bg-success' : 'bg-secondary'));
        if ($approved && isset($roles[$request->roleid])) {
            $status .= ' ' . html_writer::span($roles[$request->roleid]->localname, 'text-muted small');
        }
        $actions = userdate($request->timereviewed, get_string('strftimedatetimeshort', 'core_langconfig'));
    }
    $table->data[] = [$name,
        s(manager::request_name($request->role, (string) ($choices[$request->userid] ?? ''))),
        userdate($request->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')), $status,
        html_writer::div($actions, 'd-flex flex-wrap gap-2')];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'local_rolerequest'));
$a = (object) [
    'faculty' => ($roles[get_config('local_rolerequest', 'facultyrole')] ?? null)?->localname ?? '-',
    'admin' => ($roles[get_config('local_rolerequest', 'adminrole')] ?? null)?->localname ?? '-',
    'settings' => (new moodle_url('/admin/settings.php', ['section' => 'local_rolerequest_settings']))->out(false),
];
echo html_writer::tag('p', get_string('intro', 'local_rolerequest', $a));
echo $requests ? \theme_eadtraining\local\lists::table($table) : $OUTPUT->notification(get_string('norequests', 'local_rolerequest'), 'info', false);
echo $OUTPUT->footer();
