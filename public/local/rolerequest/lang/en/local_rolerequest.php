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
 * Strings.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['adminrole'] = 'Role for approved Admin requests';
$string['adminrole_desc'] = 'Assigned in the system context when a site admin approves an Admin request. Manager gives site-wide administration of courses and users, but not full site administrator rights.';
$string['alreadydecided'] = 'This request has already been approved or rejected.';
$string['approve'] = 'Approve';
$string['approved_body'] = 'Hello {$a->name},

Your request for the {$a->role} role has been approved. Log in to start using it.';
$string['approved_subject'] = 'Your {$a->role} account has been approved';
$string['approvedmsg'] = 'Request approved and role assigned.';
$string['facultyrole'] = 'Role for approved Faculty requests';
$string['facultyrole_desc'] = 'Assigned in the system context when a site admin approves a Faculty request. Course creator lets faculty create courses and teach in them.';
$string['intro'] = 'People who chose Faculty or Admin when they signed up. Their account works as a normal (student) account until you approve the request. Approving assigns <strong>{$a->faculty}</strong> for Faculty and <strong>{$a->admin}</strong> for Admin (<a href="{$a->settings}">change</a>).';
$string['messageprovider:decision'] = 'Decision on your role request';
$string['messageprovider:newrequest'] = 'New Faculty or Admin role request at signup';
$string['newrequest_body'] = '{$a->name} ({$a->email}) signed up and asked for the {$a->role} role.

Approve or reject the request: {$a->url}';
$string['newrequest_subject'] = 'Role request: {$a->name} wants the {$a->role} role';
$string['norequests'] = 'There are no role requests.';
$string['norolemapped'] = 'No role is set for this request type. Choose one in the Role requests settings.';
$string['notconfirmed'] = 'Email not confirmed';
$string['pluginname'] = 'Role requests';
$string['privacy:metadata:local_rolerequest'] = 'Roles that users asked for when they signed up, and the decision of a site admin.';
$string['privacy:metadata:local_rolerequest:reviewerid'] = 'The site admin who approved or rejected the request.';
$string['privacy:metadata:local_rolerequest:role'] = 'The requested role (Faculty or Admin).';
$string['privacy:metadata:local_rolerequest:status'] = 'Pending, approved or rejected.';
$string['privacy:metadata:local_rolerequest:timecreated'] = 'When the request was made.';
$string['privacy:metadata:local_rolerequest:timereviewed'] = 'When the request was decided.';
$string['privacy:metadata:local_rolerequest:userid'] = 'The user who asked for the role.';
$string['profilecategory'] = 'Account type';
$string['profilefield'] = 'I am signing up as';
$string['profilefield_desc'] = '<p>Faculty and Admin accounts are checked by a site administrator first. Until then your account works as a student account.</p>';
$string['reject'] = 'Reject';
$string['rejected_body'] = 'Hello {$a->name},

Your request for the {$a->role} role was not approved. Your account stays a student account. Contact the site administrator if you think this is a mistake.';
$string['rejected_subject'] = 'Your {$a->role} role request';
$string['rejectedmsg'] = 'Request rejected.';
$string['requested'] = 'Requested';
$string['requestedrole'] = 'Requested role';
$string['role_admin'] = 'Admin';
$string['role_faculty'] = 'Faculty';
$string['role_practitioner'] = 'Practitioner';
$string['role_practitioner_desc'] = 'Teaches in the courses they are enrolled in, with the same permissions as Teacher.';
$string['role_psychologist'] = 'Psychologist';
$string['role_psychologist_desc'] = 'Teaches in the courses they are enrolled in, with the same permissions as Teacher.';
$string['role_psychiatrist'] = 'Psychiatrist';
$string['role_psychiatrist_desc'] = 'Teaches in the courses they are enrolled in, with the same permissions as Teacher.';
$string['settings'] = 'Role request settings';
$string['signupnote'] = 'Faculty and Admin accounts are checked by a site administrator first. Until then your account works as a student account.';
$string['status_approved'] = 'Approved';
$string['status_pending'] = 'Pending';
$string['status_rejected'] = 'Rejected';
