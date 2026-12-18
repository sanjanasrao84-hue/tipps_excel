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
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_block_courseupdates_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026120900) {
        // Announcements have their own section on the Dashboard (block_course_announcements): no longer also listed
        // under Latest updates. An admin can tick them again in the block settings.
        $types = get_config('block_courseupdates', 'types');
        if ($types !== false) {
            $kept = array_diff(array_filter(explode(',', (string) $types)), ['announcement']);
            set_config('types', implode(',', $kept), 'block_courseupdates');
        }
        upgrade_block_savepoint(true, 2026120900, 'courseupdates');
    }
    if ($oldversion < 2026121800) {
        // New kind: updates written by teachers and admins ("Add update" on the course page). Shown on existing sites
        // too, unless the admin turned every kind off.
        $types = (string) get_config('block_courseupdates', 'types');
        if ($types !== '') {
            $types = array_unique(array_merge(explode(',', $types), ['courseupdate']));
            set_config('types', implode(',', $types), 'block_courseupdates');
        }
        upgrade_block_savepoint(true, 2026121800, 'courseupdates');
    }
    if ($oldversion < 2026121801) {
        // Where each announcement or update shows (local\display).
        $table = new xmldb_table('block_courseupdates_display');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('discussionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('ondashboard', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('oncourse', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('onlanding', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('discussionid', XMLDB_KEY_FOREIGN_UNIQUE, ['discussionid'], 'forum_discussions', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_block_savepoint(true, 2026121801, 'courseupdates');
    }
    return true;
}
