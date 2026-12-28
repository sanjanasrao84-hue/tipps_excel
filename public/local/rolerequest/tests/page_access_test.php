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
 * Tests for the pages each role sees.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_rolerequest\page_access
 */
final class page_access_test extends \advanced_testcase {

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        manager::ensure_profile_field();
        page_access::ensure();
        page_access::reset();
    }

    public function test_student_before_and_after_joining(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->assertSame(['home', 'plans'], page_access::pages_for_user($user->id));

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        page_access::reset();
        $this->assertEqualsCanonicalizing(array_keys(page_access::PAGES), page_access::pages_for_user($user->id));
    }

    public function test_ended_enrolment_counts_as_before_joining(): void {
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student', 'manual', time() - WEEKSECS, time() - DAYSECS);
        $this->assertSame(['home', 'plans'], page_access::pages_for_user($user->id));
    }

    public function test_signup_choice_decides_without_a_role(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $fieldid = $DB->get_field('user_info_field', 'id', ['shortname' => manager::FIELD]);
        $DB->insert_record('user_info_data', (object) ['userid' => $user->id, 'fieldid' => $fieldid, 'data' => 'Psychologist']);
        // Nobody has set Psychologist: every page.
        $this->assertNull(page_access::pages_for_user($user->id));
    }

    public function test_signup_choice_other_is_a_student(): void {
        global $DB;
        // Even with a role of that name.
        create_role('Other', 'other', '');
        $user = $this->getDataGenerator()->create_user();
        $fieldid = $DB->get_field('user_info_field', 'id', ['shortname' => manager::FIELD]);
        $DB->insert_record('user_info_data', (object) ['userid' => $user->id, 'fieldid' => $fieldid, 'data' => 'Other']);
        $this->assertSame(['home', 'plans'], page_access::pages_for_user($user->id));
    }

    public function test_two_roles_add_up(): void {
        page_access::save('student', 'after', ['home']);
        page_access::save('practitioner', 'after', ['mycourses']);

        $user = $this->getDataGenerator()->create_user();
        foreach (['student', 'practitioner'] as $role) {
            $this->getDataGenerator()->enrol_user($user->id, $this->getDataGenerator()->create_course()->id, $role);
        }
        $this->assertEqualsCanonicalizing(['home', 'mycourses'], page_access::pages_for_user($user->id));
    }

    public function test_admins_managers_and_roles_not_set_see_everything(): void {
        $this->assertNull(page_access::pages_for_user((int) get_admin()->id));

        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id);
        $this->assertNull(page_access::pages_for_user($manager->id));

        $teacher = $this->getDataGenerator()->create_and_enrol($this->getDataGenerator()->create_course(), 'editingteacher');
        $this->assertNull(page_access::pages_for_user($teacher->id));
    }

    public function test_every_role_needs_a_page_to_land_on(): void {
        $this->assertFalse(page_access::save('student', 'before', ['plans']));
        $this->assertSame(['home', 'plans'], page_access::choice('student', 'before'));
    }

    public function test_a_new_role_is_listed_and_can_be_set(): void {
        $this->getDataGenerator()->create_role(['shortname' => 'intern', 'name' => 'Intern', 'archetype' => 'student']);
        $this->assertArrayHasKey('intern', page_access::roles());
        $this->assertArrayNotHasKey('manager', page_access::roles());
        $this->assertTrue(page_access::save('intern', 'after', ['home']));
        $user = $this->getDataGenerator()->create_and_enrol($this->getDataGenerator()->create_course(), 'intern');
        $this->assertSame(['home'], page_access::pages_for_user($user->id));
    }

    public function test_added_pages(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->assertNull(page_access::add_page('Calendar', '/calendar/view.php?view=month'));
        $key = array_key_first(page_access::added());
        $this->assertTrue(page_access::can_see($key));
        $this->assertNotContains('/calendar/view.php', page_access::hidden_scripts());

        page_access::save('student', 'before', ['home']);
        $this->assertContains('/calendar/view.php', page_access::hidden_scripts());

        $this->assertSame('pageaccess_exists', page_access::add_page('Again', '/calendar/view.php'));
        page_access::remove_page($key);
        $this->assertNotContains('/calendar/view.php', page_access::hidden_scripts());
    }

    public function test_pages_the_site_needs_cannot_be_added(): void {
        global $CFG;
        foreach (['/login/index.php', '/admin/', '/my/', '/course/view.php?id=2', '/user/edit.php', '/nothere.php', '/../config.php',
                'https://elsewhere.example.com/x.php', '/'] as $address) {
            $this->assertNull(page_access::path_from_address($address), $address);
        }
        $this->assertSame('/course/index.php', page_access::path_from_address($CFG->wwwroot . '/course/'));
    }

    public function test_a_plan_without_a_course_is_not_joining(): void {
        global $DB;
        $pm = '\local_lmssub\plan_manager';
        $user = $this->getDataGenerator()->create_user();
        $planid = $pm::save_plan((object) ['name' => 'Channel', 'type' => $pm::TYPE_COURSE, 'active' => 1, 'devicelimit' => 1,
            'gracedays' => 0, 'nocourse' => 1, 'prices' => [['durationdays' => 30, 'amount' => 200]]]);
        $this->assertArrayHasKey($planid, $pm::get_purchasable_plans());
        \local_lmssub\subscription_manager::grant($user->id, $planid, 30, 'Test');
        \local_lmssub\access_engine::sync_user($user->id);
        $this->assertFalse($DB->record_exists('user_enrolments', ['userid' => $user->id]));
        $this->assertSame(['home', 'plans'], page_access::pages_for_user($user->id));
    }

    public function test_explain_names_the_role_that_was_never_set(): void {
        $user = $this->getDataGenerator()->create_user();
        foreach (['student', 'practitioner'] as $role) {
            $this->getDataGenerator()->enrol_user($user->id, $this->getDataGenerator()->create_course()->id, $role);
        }
        page_access::save('student', 'after', ['home']);
        $why = page_access::explain($user->id);
        $this->assertSame('after', $why['state']);
        $this->assertEquals(['student' => true, 'practitioner' => false], array_column($why['roles'], 'set', 'role'));
        $this->assertContains('dashboard', $why['pages']);
    }

    public function test_tenants_show_every_page(): void {
        global $CFG;
        $CFG->tenantslug = 'acme';
        page_access::reset();
        $this->assertNull(page_access::pages_for_user($this->getDataGenerator()->create_user()->id));
    }

    public function test_article_writers(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        $context = \context_module::instance(
            get_coursemodule_from_instance('forum', forum_get_course_forum(SITEID, 'news')->id, SITEID)->id);
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'practitioner');
        $this->setUser($user);
        article_writers::sync();
        $this->assertFalse(has_capability('mod/forum:addnews', $context));

        article_writers::save('practitioner', true);
        article_writers::sync();
        $this->assertTrue(has_capability('mod/forum:addnews', $context));

        // Switched off: gone for everyone at once.
        article_writers::save('practitioner', false);
        $this->assertFalse(has_capability('mod/forum:addnews', $context));

        // Losing the role takes it back too.
        article_writers::save('practitioner', true);
        article_writers::sync();
        role_unassign_all(['userid' => $user->id, 'contextid' => \context_course::instance($course->id)->id]);
        $this->assertFalse(has_capability('mod/forum:addnews', $context));
    }

    public function test_signup_choice_does_not_let_anyone_write(): void {
        global $DB;
        article_writers::save('psychologist', true);
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('user_info_data', (object) ['userid' => $user->id, 'data' => 'Psychologist',
            'fieldid' => $DB->get_field('user_info_field', 'id', ['shortname' => manager::FIELD])]);
        $this->assertFalse(article_writers::has_chosen_role($user->id));
        article_writers::save('student', true);
        $this->assertTrue(article_writers::has_chosen_role($user->id));
    }

    public function test_nothing_set_up_hides_nothing(): void {
        unset_config(page_access::SETTING, 'local_rolerequest');
        page_access::reset();
        $this->assertNull(page_access::pages_for_user($this->getDataGenerator()->create_user()->id));
    }
}
