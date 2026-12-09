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
 * Tests of the extra teacher roles.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_rolerequest\teacher_roles
 */
final class teacher_roles_test extends \advanced_testcase {

    /**
     * The install made both roles as copies of Teacher, assignable in courses by those who may assign Teacher.
     */
    public function test_roles_copy_teacher(): void {
        global $DB;
        $this->resetAfterTest();

        $teacher = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        $manager = $DB->get_record('role', ['shortname' => 'manager'], '*', MUST_EXIST);
        $system = \context_system::instance();
        foreach (teacher_roles::ROLES as $shortname) {
            $role = $DB->get_record('role', ['shortname' => $shortname], '*', MUST_EXIST);
            $this->assertSame('editingteacher', $role->archetype);
            $this->assertEquals(get_role_contextlevels($teacher->id), get_role_contextlevels($role->id));
            $this->assertEquals(
                $DB->get_records_menu('role_capabilities', ['roleid' => $teacher->id, 'contextid' => $system->id],
                    'capability', 'capability, permission'),
                $DB->get_records_menu('role_capabilities', ['roleid' => $role->id, 'contextid' => $system->id],
                    'capability', 'capability, permission'));
            $this->assertTrue($DB->record_exists('role_allow_assign',
                ['roleid' => $manager->id, 'allowassign' => $role->id]));
        }

        // Running it again changes nothing.
        $this->assertSame([], teacher_roles::ensure());
    }

    /**
     * Someone enrolled with the role can edit the course, like a teacher.
     */
    public function test_role_teaches(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'psychologist');
        $context = \context_course::instance($course->id);
        $this->assertTrue(has_capability('moodle/course:update', $context, $user));
        $this->assertTrue(has_capability('moodle/grade:viewall', $context, $user));
        $this->assertFalse(has_capability('moodle/course:update',
            \context_course::instance($this->getDataGenerator()->create_course()->id), $user));
    }
}
