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
 * Tests for the signup role requests.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_rolerequest\manager
 * @covers     \local_rolerequest\observer
 */
final class manager_test extends \advanced_testcase {

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/user/profile/lib.php');
        manager::ensure_profile_field();
    }

    /**
     * Simulates a self-signup the way auth_email does it: user, then profile fields, then the event.
     *
     * @param string $choice Student, Practitioner, Psychologist, Faculty, Admin or Other.
     * @return \stdClass
     */
    private function signup(string $choice): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $fieldid = $DB->get_field('user_info_field', 'id', ['shortname' => manager::FIELD]);
        $DB->insert_record('user_info_data', (object) ['userid' => $user->id, 'fieldid' => $fieldid, 'data' => $choice]);
        \core\event\user_created::create_from_userid($user->id)->trigger();
        return $user;
    }

    public function test_profile_field_is_on_the_signup_form_and_locked(): void {
        global $DB;
        $field = $DB->get_record('user_info_field', ['shortname' => manager::FIELD], '*', MUST_EXIST);
        $this->assertEquals(1, $field->signup);
        $this->assertEquals(1, $field->locked);
        // Moodle only puts visible fields on the signup form.
        $this->assertEquals(PROFILE_VISIBLE_PRIVATE, $field->visible);
        $this->assertSame("Student\nPractitioner\nPsychologist\nFaculty\nAdmin\nOther", $field->param1);
        $this->assertSame('Student', $field->defaultdata);
        // Installing twice does not add a second field.
        manager::ensure_profile_field();
        $this->assertEquals(1, $DB->count_records('user_info_field', ['shortname' => manager::FIELD]));
    }

    public function test_existing_field_gets_the_new_options(): void {
        global $DB;
        // A field made before Practitioner and Psychologist, with an option an admin added.
        $DB->set_field('user_info_field', 'param1', "Student\nFaculty\nAdmin\nVisitor", ['shortname' => manager::FIELD]);
        manager::ensure_profile_field();
        $this->assertSame("Student\nPractitioner\nPsychologist\nFaculty\nAdmin\nOther\nVisitor",
            $DB->get_field('user_info_field', 'param1', ['shortname' => manager::FIELD]));
    }

    public function test_practitioner_and_psychologist_signup_request_faculty(): void {
        global $DB;
        $this->setUser(null);
        $sink = $this->redirectMessages();
        foreach (['Practitioner', 'Psychologist'] as $choice) {
            $user = $this->signup($choice);
            $request = $DB->get_record('local_rolerequest', ['userid' => $user->id], '*', MUST_EXIST);
            $this->assertSame('faculty', $request->role);
            $this->assertEquals(manager::PENDING, $request->status);
            // Nothing is granted before an admin approves it.
            $this->assertFalse($DB->record_exists('role_assignments', ['userid' => $user->id]));
            $this->assertSame("Faculty ({$choice})", manager::request_name('faculty', $choice));
        }
        $sink->close();
    }

    public function test_student_signup_makes_no_request(): void {
        global $DB;
        $this->setUser(null);
        $this->signup('Student');
        $this->assertEquals(0, $DB->count_records('local_rolerequest'));
    }

    public function test_other_signup_makes_no_request(): void {
        global $DB;
        $this->setUser(null);
        $this->signup('Other');
        $this->assertEquals(0, $DB->count_records('local_rolerequest'));
    }

    public function test_faculty_signup_makes_pending_request_and_tells_admins(): void {
        global $DB;
        $this->setUser(null);
        $sink = $this->redirectMessages();

        $user = $this->signup('Faculty');

        $request = $DB->get_record('local_rolerequest', ['userid' => $user->id], '*', MUST_EXIST);
        $this->assertSame('faculty', $request->role);
        $this->assertEquals(manager::PENDING, $request->status);
        $messages = $sink->get_messages_by_component('local_rolerequest');
        $this->assertCount(count(get_admins()), $messages);
        $this->assertSame('newrequest', $messages[0]->eventtype);
        // Nothing is granted before approval.
        $this->assertEmpty(get_user_roles(\context_system::instance(), $user->id, false));
    }

    public function test_account_created_by_admin_makes_no_request(): void {
        global $DB;
        $this->setAdminUser();
        $this->signup('Admin');
        $this->assertEquals(0, $DB->count_records('local_rolerequest'));
    }

    public function test_approve_assigns_the_configured_role(): void {
        global $DB;
        $this->setUser(null);
        $user = $this->signup('Admin');
        $request = $DB->get_record('local_rolerequest', ['userid' => $user->id]);
        $managerid = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        set_config('adminrole', $managerid, 'local_rolerequest');
        $sink = $this->redirectMessages();

        manager::approve($request->id, get_admin()->id);

        $this->assertTrue(user_has_role_assignment($user->id, $managerid, \context_system::instance()->id));
        $request = $DB->get_record('local_rolerequest', ['id' => $request->id]);
        $this->assertEquals(manager::APPROVED, $request->status);
        $this->assertEquals($managerid, $request->roleid);
        $messages = $sink->get_messages_by_component('local_rolerequest');
        $this->assertCount(1, $messages);
        $this->assertEquals($user->id, $messages[0]->useridto);
    }

    public function test_reject_assigns_nothing_and_cannot_be_decided_twice(): void {
        global $DB;
        $this->setUser(null);
        $user = $this->signup('Faculty');
        $request = $DB->get_record('local_rolerequest', ['userid' => $user->id]);

        manager::reject($request->id, get_admin()->id);

        $this->assertEquals(manager::REJECTED, $DB->get_field('local_rolerequest', 'status', ['id' => $request->id]));
        $this->assertEmpty(get_user_roles(\context_system::instance(), $user->id, false));
        $this->expectException(\moodle_exception::class);
        manager::approve($request->id, get_admin()->id);
    }

    public function test_approve_without_role_mapping_fails(): void {
        global $DB;
        $this->setUser(null);
        $user = $this->signup('Faculty');
        set_config('facultyrole', 0, 'local_rolerequest');

        $this->expectException(\moodle_exception::class);
        manager::approve($DB->get_field('local_rolerequest', 'id', ['userid' => $user->id]), get_admin()->id);
    }
}
