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
 * Upgrade steps.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_rolerequest_upgrade($oldversion) {
    global $CFG, $DB;

    if ($oldversion < 2026113001) {
        // The signup form only shows visible profile fields: make "I am signing up as" visible to the user.
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $DB->set_field('user_info_field', 'visible', PROFILE_VISIBLE_PRIVATE,
            ['shortname' => \local_rolerequest\manager::FIELD, 'visible' => PROFILE_VISIBLE_NONE]);
        upgrade_plugin_savepoint(true, 2026113001, 'local', 'rolerequest');
    }

    if ($oldversion < 2026120800) {
        // New teacher roles: Practitioner and Psychologist, copies of Teacher.
        \local_rolerequest\teacher_roles::ensure();
        upgrade_plugin_savepoint(true, 2026120800, 'local', 'rolerequest');
    }

    if ($oldversion < 2026120900) {
        // One more teacher role: Psychiatrist (the existing ones are left as they are).
        \local_rolerequest\teacher_roles::ensure();
        upgrade_plugin_savepoint(true, 2026120900, 'local', 'rolerequest');
    }

    if ($oldversion < 2026121700) {
        // "I am signing up as": Practitioner and Psychologist added to the options (profile only, no request).
        \local_rolerequest\manager::ensure_profile_field();
        upgrade_plugin_savepoint(true, 2026121700, 'local', 'rolerequest');
    }

    if ($oldversion < 2026122200) {
        // Site administrators and site managers enrolled in every course (new courses: db/events.php).
        \local_rolerequest\staff_enrolment::sync_all();
        upgrade_plugin_savepoint(true, 2026122200, 'local', 'rolerequest');
    }

    if ($oldversion < 2026122300) {
        // Page access by role: the starting choices (pageaccess.php).
        \local_rolerequest\page_access::ensure();
        upgrade_plugin_savepoint(true, 2026122300, 'local', 'rolerequest');
    }

    if ($oldversion < 2026122302) {
        // The role behind "Write an article" on Page access by role. No role is switched on yet.
        \local_rolerequest\article_writers::ensure_role();
        upgrade_plugin_savepoint(true, 2026122302, 'local', 'rolerequest');
    }

    if ($oldversion < 2026122800) {
        // "I am signing up as": Other added to the options (a student account).
        \local_rolerequest\manager::ensure_profile_field();
        upgrade_plugin_savepoint(true, 2026122800, 'local', 'rolerequest');
    }

    return true;
}
