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

namespace local_rolerequest;

/**
 * The extra teacher roles of this site (Practitioner, Psychologist, Psychiatrist).
 *
 * Each is a copy of the site's Teacher role (editingteacher archetype, so everything that looks for teachers treats it
 * as one): same permissions, same context levels, and whoever may assign, override, switch to or view Teacher may do
 * the same with it. Admins enrol people in courses with it, like with Teacher; it can be changed later in Define roles.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teacher_roles {

    /** @var string Archetype and short name of the role they copy. */
    const SOURCE = 'editingteacher';

    /** @var string[] Short names of the roles; names and descriptions are the strings role_<shortname>[_desc]. */
    const ROLES = ['practitioner', 'psychologist', 'psychiatrist'];

    /** @var string[] Tables of who may do what with a role: table => column holding the target role. */
    const ALLOWS = [
        'role_allow_assign' => 'allowassign',
        'role_allow_override' => 'allowoverride',
        'role_allow_switch' => 'allowswitch',
        'role_allow_view' => 'allowview',
    ];

    /**
     * Creates the roles that do not exist yet. Existing ones (also ones an admin changed) are left alone.
     *
     * @return int[] Ids of the roles created.
     */
    public static function ensure(): array {
        global $DB;

        $source = $DB->get_record('role', ['shortname' => self::SOURCE])
            ?: $DB->get_record('role', ['archetype' => self::SOURCE], '*', IGNORE_MULTIPLE);
        $created = [];
        foreach (self::ROLES as $shortname) {
            if ($DB->record_exists('role', ['shortname' => $shortname])) {
                continue;
            }
            $roleid = create_role(get_string('role_' . $shortname, 'local_rolerequest'), $shortname,
                get_string('role_' . $shortname . '_desc', 'local_rolerequest'), self::SOURCE);

            if ($source) {
                role_cap_duplicate($source, $roleid);
                set_role_contextlevels($roleid, get_role_contextlevels($source->id) ?: get_default_contextlevels(self::SOURCE));
                self::copy_allows($source->id, $roleid);
            } else {
                // No Teacher role on this site: start from the archetype's defaults.
                reset_role_capabilities($roleid);
                set_role_contextlevels($roleid, get_default_contextlevels(self::SOURCE));
            }
            $created[] = $roleid;
        }
        return $created;
    }

    /**
     * Gives a new role the same allow-lists as the source role, in both directions.
     *
     * @param int $sourceid
     * @param int $roleid
     * @return void
     */
    protected static function copy_allows(int $sourceid, int $roleid): void {
        global $DB;
        foreach (self::ALLOWS as $table => $column) {
            // Roles that may assign (override, ...) Teacher may do the same with the new role.
            foreach ($DB->get_fieldset_select($table, 'roleid', "{$column} = ?", [$sourceid]) as $fromid) {
                self::allow($table, $column, (int) $fromid, $roleid);
            }
            // The new role may assign (override, ...) what Teacher may, itself included if Teacher may assign Teacher.
            foreach ($DB->get_fieldset_select($table, $column, 'roleid = ?', [$sourceid]) as $targetid) {
                self::allow($table, $column, $roleid, (int) $targetid == $sourceid ? $roleid : (int) $targetid);
            }
        }
    }

    /**
     * Adds one row to an allow table, unless it is there.
     *
     * @param string $table
     * @param string $column
     * @param int $fromid
     * @param int $targetid
     * @return void
     */
    protected static function allow(string $table, string $column, int $fromid, int $targetid): void {
        global $DB;
        if (!$DB->record_exists($table, ['roleid' => $fromid, $column => $targetid])) {
            $DB->insert_record($table, (object) ['roleid' => $fromid, $column => $targetid]);
        }
    }
}
