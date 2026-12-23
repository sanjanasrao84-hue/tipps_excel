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
 * Page access by role: admins and Managers choose the pages each role sees, before and after joining a course. A switch
 * saves as it is changed (amd/src/pageaccess.js); pages are added and removed here.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use core\output\notification;
use local_rolerequest\article_writers;
use local_rolerequest\page_access;

admin_externalpage_setup('local_rolerequest_pageaccess');   // Checks local/rolerequest:managepages.

$url = new moodle_url('/local/rolerequest/pageaccess.php');
$action = optional_param('action', '', PARAM_ALPHA);
if ($action === 'add') {
    require_sesskey();
    $error = page_access::add_page(required_param('name', PARAM_TEXT), required_param('address', PARAM_RAW_TRIMMED));
    redirect($url, get_string($error ?? 'pageaccess_added', 'local_rolerequest'), null,
        $error ? notification::NOTIFY_ERROR : notification::NOTIFY_SUCCESS);
} else if ($action === 'remove') {
    require_sesskey();
    page_access::remove_page(required_param('key', PARAM_ALPHANUM));
    redirect($url, get_string('pageaccess_removed', 'local_rolerequest'), null, notification::NOTIFY_SUCCESS);
}

$allpages = page_access::pages();
$people = page_access::people();
$writers = article_writers::allowed();
$roles = [];
foreach (page_access::roles() as $role => $name) {
    $states = [];
    foreach (page_access::STATES as $state) {
        $seen = page_access::choice($role, $state);
        $pages = [];
        foreach ($allpages as $key => $page) {
            $pages[] = ['key' => $key, 'name' => format_string($page['name'], true, ['escape' => false]), 'path' => $page['path'],
                'on' => in_array($key, $seen, true)];
        }
        $states[] = ['role' => $role, 'state' => $state, 'pages' => $pages,
            'title' => get_string("pageaccess_{$state}", 'local_rolerequest')];
    }
    $roles[] = ['role' => $role, 'name' => $name, 'people' => $people[$role] ?? 0, 'active' => !$roles, 'states' => $states,
        'write' => in_array($role, $writers, true)];
}

$added = [];
foreach (page_access::added() as $key => $page) {
    $added[] = ['key' => $key, 'name' => format_string($page['name'], true, ['escape' => false]), 'path' => $page['path']];
}
$suggested = [];
foreach (page_access::SUGGESTED as $path => [$identifier, $component]) {
    if (!in_array($path, array_column($added, 'path'), true) && page_access::path_from_address($path)) {
        $suggested[] = ['path' => $path, 'name' => get_string($identifier, $component)];
    }
}

// Check a person: which pages they see, and why.
$check = optional_param('check', '', PARAM_RAW_TRIMMED);
$result = null;
if ($check !== '') {
    $user = $DB->get_record('user', ['username' => core_text::strtolower($check), 'deleted' => 0], '*', IGNORE_MULTIPLE)
        ?: $DB->get_record('user', ['email' => $check, 'deleted' => 0], '*', IGNORE_MULTIPLE);
    if ($user) {
        $names = fn(array $keys): string => implode(', ', array_map(
            fn($key) => format_string($allpages[$key]['name'], true, ['escape' => false]), $keys));
        $rolenames = array_column(role_fix_names(get_all_roles(), context_system::instance(), ROLENAME_ORIGINAL), 'localname', 'shortname');
        $why = page_access::explain((int) $user->id);
        $result = ['name' => fullname($user), 'everything' => $why['everything'],
            'write' => article_writers::can_write((int) $user->id), 'pages' => $names($why['pages']),
            'state' => get_string("pageaccess_{$why['state']}", 'local_rolerequest'),
            'roles' => array_map(fn($role) => ['name' => $rolenames[$role['role']] ?? $role['role'], 'set' => $role['set'],
                'pages' => $names($role['pages'])], $why['roles'])];
    }
}

$PAGE->requires->js_call_amd('local_rolerequest/pageaccess', 'init');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pageaccess', 'local_rolerequest'));
echo $OUTPUT->render_from_template('local_rolerequest/pageaccess', ['actionurl' => $url->out(false), 'sesskey' => sesskey(),
    'roles' => $roles, 'added' => $added, 'hasadded' => (bool) $added, 'suggested' => $suggested,
    'hassuggested' => (bool) $suggested, 'check' => $check, 'result' => $result, 'notfound' => $check !== '' && !$result]);
echo $OUTPUT->footer();
