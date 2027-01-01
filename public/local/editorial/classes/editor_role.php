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

namespace local_editorial;

/**
 * The role Feed editor: whoever has it on the site writes in the Featured Feed and changes or deletes every post of it.
 *
 * It has no permissions of its own: the feed's pages ask for the role itself (post::can_edit_all()). It is given on Site
 * administration > Users > Permissions > Assign system roles. No other role may assign it, so only administrators see it there.
 * It is an addition to what someone is (a student, a practitioner), so it does not count as the role of their account when they
 * buy a plan (local_lmssub\account_role) or for the pages they see (local_rolerequest\page_access).
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class editor_role {

    /** @var string Short name of the role. */
    const SHORTNAME = 'feededitor';

    /**
     * Creates the role if the site does not have it. One that an administrator changed is left alone.
     *
     * @return int The role's id
     */
    public static function ensure(): int {
        if ($id = self::id()) {
            return $id;
        }
        $id = (int) create_role(get_string('role_feededitor', 'local_editorial'), self::SHORTNAME,
            get_string('role_feededitor_desc', 'local_editorial'));
        set_role_contextlevels($id, [CONTEXT_SYSTEM]);
        return $id;
    }

    /**
     * The role's id.
     *
     * @return int 0: the site does not have it.
     */
    public static function id(): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => self::SHORTNAME]);
    }

    /**
     * Whether a user has the role on the site.
     *
     * @param int $userid
     * @return bool
     */
    public static function has(int $userid): bool {
        $id = self::id();
        return $id && user_has_role_assignment($userid, $id, \context_system::instance()->id);
    }

    /**
     * Everyone who has the role on the site.
     *
     * @return int[] User ids
     */
    public static function userids(): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select('role_assignments', 'DISTINCT userid', 'roleid = ? AND contextid = ?',
            [self::id(), \context_system::instance()->id]));
    }
}
