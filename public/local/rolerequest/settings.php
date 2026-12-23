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
 * Admin pages: the request list (Users > Accounts) and the role mapping.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Page access by role: admins and Managers, on the main site only.
if (\local_rolerequest\page_access::available()) {
    $ADMIN->add('accounts', new admin_externalpage('local_rolerequest_pageaccess',
        new lang_string('pageaccess', 'local_rolerequest'), new moodle_url('/local/rolerequest/pageaccess.php'),
        'local/rolerequest:managepages'));
}

if ($hassiteconfig) {
    $pending = 0;
    if (!during_initial_install() && $DB->get_manager()->table_exists('local_rolerequest')) {
        $pending = $DB->count_records('local_rolerequest', ['status' => \local_rolerequest\manager::PENDING]);
    }
    $ADMIN->add('accounts', new admin_externalpage('local_rolerequest',
        get_string('pluginname', 'local_rolerequest') . ($pending ? " ({$pending})" : ''),
        new moodle_url('/local/rolerequest/index.php'), 'moodle/site:config'));

    $settings = new admin_settingpage('local_rolerequest_settings', get_string('settings', 'local_rolerequest'));
    if ($ADMIN->fulltree) {
        // Roles that can be given in the system context.
        $choices = [0 => get_string('none')];
        $systemroles = get_roles_for_contextlevels(CONTEXT_SYSTEM);
        foreach (role_fix_names(get_all_roles()) as $role) {
            if (in_array($role->id, $systemroles)) {
                $choices[$role->id] = $role->localname;
            }
        }
        $settings->add(new admin_setting_configselect('local_rolerequest/facultyrole',
            get_string('facultyrole', 'local_rolerequest'), get_string('facultyrole_desc', 'local_rolerequest'), 0, $choices));
        $settings->add(new admin_setting_configselect('local_rolerequest/adminrole',
            get_string('adminrole', 'local_rolerequest'), get_string('adminrole_desc', 'local_rolerequest'), 0, $choices));
    }
    $ADMIN->add('localplugins', $settings);
}
