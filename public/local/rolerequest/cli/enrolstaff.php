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
 * Enrols the site administrators and site managers in every course (local_rolerequest\staff_enrolment), e.g. after
 * adding a site administrator. New courses and new site managers are handled on their own.
 *
 *   php local/rolerequest/cli/enrolstaff.php        (from public/, or: php tenants.php each public/local/...)
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params(['help' => false], ['h' => 'help']);
if ($options['help']) {
    cli_writeln("Enrols the site administrators and site managers in every course, with the Manager role.\n" .
        "Who is already in a course keeps their enrolment.\n\nphp local/rolerequest/cli/enrolstaff.php");
    exit(0);
}

\core\session\manager::set_user(get_admin());
$staff = \local_rolerequest\staff_enrolment::staff();
cli_writeln('Site staff: ' . count($staff) . ' (' . implode(', ', array_map(fn($id) => fullname(\core_user::get_user($id)), $staff)) . ')');
$count = \local_rolerequest\staff_enrolment::sync_all();
cli_writeln("Enrolments added: $count");
