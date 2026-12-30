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
$string['facultyrole_desc'] = 'Assigned in the system context when a site admin approves a Faculty request (also made by those who sign up as Practitioner or Psychologist). Course creator lets faculty create courses and teach in them.';
$string['intro'] = 'People who chose Practitioner, Psychologist, Faculty or Admin when they signed up. Practitioner and Psychologist are faculty. Their account works as a normal (student) account until you approve the request. Approving assigns <strong>{$a->faculty}</strong> for Faculty and <strong>{$a->admin}</strong> for Admin (<a href="{$a->settings}">change</a>).';
$string['messageprovider:decision'] = 'Decision on your role request';
$string['messageprovider:newrequest'] = 'New Faculty or Admin role request at signup';
$string['newrequest_body'] = '{$a->name} ({$a->email}) signed up and asked for the {$a->role} role.

Approve or reject the request: {$a->url}';
$string['newrequest_subject'] = 'Role request: {$a->name} wants the {$a->role} role';
$string['norequests'] = 'There are no role requests.';
$string['norolemapped'] = 'No role is set for this request type. Choose one in the Role requests settings.';
$string['notconfirmed'] = 'Email not confirmed';
$string['page_mysubscriptions'] = 'My subscriptions';
$string['page_plans'] = 'Subscription plans';
$string['pageaccess'] = 'Page access by role';
$string['pageaccess_add'] = 'Add a page';
$string['pageaccess_add_desc'] = 'Any page of this site can be added to the list above. Open it, copy its address and paste it here, or pick a common one. Every role sees it until you switch it off.';
$string['pageaccess_added'] = 'Page added. Every role sees it until you switch it off.';
$string['pageaccess_address'] = 'Address';
$string['pageaccess_after'] = 'After joining a course';
$string['pageaccess_all'] = 'Turn all on';
$string['pageaccess_badaddress'] = 'This address cannot be added. It must be a page of this site, and not a course, an activity, a payment, login or administration page: those are always controlled elsewhere.';
$string['pageaccess_before'] = 'Before joining a course';
$string['pageaccess_check'] = 'Check a person';
$string['pageaccess_check_desc'] = 'See which pages someone gets, and which side and role each choice comes from.';
$string['pageaccess_checkbutton'] = 'Check';
$string['pageaccess_everything'] = 'Can change this page, so sees every page.';
$string['pageaccess_exists'] = 'This page is already in the list.';
$string['pageaccess_intro'] = 'Choose a role, then switch its pages on or off. Changes are saved at once. "After joining a course" applies while someone has an active subscription or enrolment. A page that is off is not in the menu, and its address opens a page that is on. Someone with two roles sees the pages of both. Administrators and Managers see every page. Access to courses does not change here.';
$string['pageaccess_needslanding'] = 'Not saved: at least one of Home, Dashboard and My courses must stay on.';
$string['pageaccess_noname'] = 'Give the page a name.';
$string['pageaccess_notfound'] = 'There is nobody with this username or email address.';
$string['pageaccess_notset'] = 'never set, so every page';
$string['pageaccess_people'] = 'People with this role';
$string['pageaccess_person'] = 'Username or email address';
$string['pageaccess_preview'] = 'They see';
$string['pageaccess_removed'] = 'Page removed from the list. Everyone sees it again.';
$string['pageaccess_write'] = 'Write an article';
$string['pageaccess_write_desc'] = 'Shows the button on Home and lets them post. Everyone who logs in sees the articles, without approval. Administrators and Managers can always write.';
$string['pageaccess_write_label'] = 'Can write articles on Home';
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
$string['profilefield_desc'] = '<p>Practitioner, Psychologist, Faculty and Admin accounts are checked by a site administrator first. Until then your account works as a student account.</p>';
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
$string['role_articlewriter'] = 'Article writer';
$string['role_articlewriter_desc'] = 'Can post in the site announcements (Write an article on Home). Given and taken back automatically: choose the roles on Users > Accounts > Page access by role.';
$string['rolerequest:managepages'] = 'Choose the pages each role sees and which roles write articles';
$string['settings'] = 'Role request settings';
$string['signupnote'] = 'Practitioner, Psychologist, Faculty and Admin accounts are checked by a site administrator first. Until then your account works as a student account.';
$string['status_approved'] = 'Approved';
$string['status_pending'] = 'Pending';
$string['status_rejected'] = 'Rejected';
