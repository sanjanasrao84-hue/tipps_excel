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
 * Upgrade steps for local_lmssub.
 *
 * @package    local_lmssub
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrades the plugin database.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_lmssub_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026110200) {
        // Bundles the learner builds from single courses are kept as plans marked with their sorted course ids.
        $table = new xmldb_table('local_lmssub_plan');
        $field = new xmldb_field('bundlekey', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'timemodified');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('bundlekey', XMLDB_INDEX_NOTUNIQUE, ['bundlekey']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026110200, 'local', 'lmssub');
    }

    if ($oldversion < 2026113001) {
        // A plan can give its subscribers its own role (empty: the default role of its plan type).
        $table = new xmldb_table('local_lmssub_plan');
        $field = new xmldb_field('roleid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'bundlekey');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026113001, 'local', 'lmssub');
    }

    if ($oldversion < 2026113002) {
        // A plan can give several roles: roleid (one role) becomes roleids (comma separated), keeping the set role.
        $table = new xmldb_table('local_lmssub_plan');
        $field = new xmldb_field('roleids', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'bundlekey');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $old = new xmldb_field('roleid');
        if ($dbman->field_exists($table, $old)) {
            $DB->execute('UPDATE {local_lmssub_plan} SET roleids = ' . $DB->sql_cast_to_char('roleid') .
                ' WHERE roleid IS NOT NULL AND roleid > 0');
            $dbman->drop_field($table, $old);
        }
        upgrade_plugin_savepoint(true, 2026113002, 'local', 'lmssub');
    }

    if ($oldversion < 2027010100) {
        // A plan can include the Featured Feed. No plan has it after this step, so the feed stays open to everyone.
        $table = new xmldb_table('local_lmssub_plan');
        $field = new xmldb_field('feed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'roleids');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2027010100, 'local', 'lmssub');
    }

    return true;
}
