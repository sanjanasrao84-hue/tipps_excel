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
    return true;
}
