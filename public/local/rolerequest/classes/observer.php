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
 * Event observers.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {

    /**
     * After a self-signup (the profile fields are saved before this event), records a Faculty (also for Practitioner and
     * Psychologist) or Admin request.
     *
     * Accounts created by someone logged in (an admin, CSV upload...) are not self-signups and are ignored.
     *
     * @param \core\event\user_created $event
     * @return void
     */
    public static function user_created(\core\event\user_created $event): void {
        if ($event->userid && !isguestuser($event->userid)) {
            return;
        }
        if (manager::plan_wanted()) {
            return; // They subscribe: they get their role in the plan's courses, once it is paid.
        }
        if ($role = manager::requested_role((int) $event->objectid)) {
            manager::create_request((int) $event->objectid, $role);
        }
    }
}
