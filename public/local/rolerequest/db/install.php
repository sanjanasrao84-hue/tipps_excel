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
 * Install: the "I am signing up as" profile field and the default role mapping.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Creates the signup field and picks default roles for approved requests.
 *
 * @return bool
 */
function xmldb_local_rolerequest_install() {
    global $DB;

    \local_rolerequest\manager::ensure_profile_field();
    // Extra teacher roles: Practitioner and Psychologist, copies of Teacher.
    \local_rolerequest\teacher_roles::ensure();
    // The pages each role sees, to start with.
    \local_rolerequest\page_access::ensure();
    \local_rolerequest\article_writers::ensure_role();

    // Approved Faculty: Course creator (creates and teaches courses). Approved Admin: Manager (site-wide admin role).
    foreach (['facultyrole' => 'coursecreator', 'adminrole' => 'manager'] as $setting => $shortname) {
        if ($roleid = $DB->get_field('role', 'id', ['shortname' => $shortname])) {
            set_config($setting, $roleid, 'local_rolerequest');
        }
    }
    return true;
}
