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

namespace block_courseupdates\local;

/**
 * Tests of the updates feed: what each user may see.
 *
 * @package    block_courseupdates
 * @category   test
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_courseupdates\local\feed
 * @covers     \block_courseupdates\local\source\logstore
 * @covers     \block_courseupdates\local\source\calendar
 */
final class feed_test extends \advanced_testcase {

    /**
     * Logs to the standard log store at once.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);
    }

    /**
     * Titles of the user's updates (no cache).
     *
     * @param int $courseid
     * @return string[]
     */
    protected function titles(int $courseid = 0): array {
        \cache::make('block_courseupdates', 'feed')->purge();
        return array_map(fn($item) => strip_tags($item['title']), feed::fetch($courseid, 50)['items']);
    }

    /**
     * Updates written with "Add update": listed as such for learners and their author; only teachers can post them.
     */
    public function test_written_update(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $teacher = $gen->create_and_enrol($course, 'editingteacher');

        $this->setUser($teacher);
        $forumid = poster::forum_id(poster::UPDATE, $course);
        $this->assertSame($forumid, poster::forum_id(poster::UPDATE, $course));
        $discussion = (object) ['course' => $course->id, 'forum' => $forumid, 'name' => 'Week 2 is open',
            'message' => 'Text', 'messageformat' => FORMAT_HTML, 'messagetrust' => 0, 'mailnow' => 0, 'groupid' => -1];
        $discussion->id = forum_add_discussion($discussion);
        $cm = get_coursemodule_from_instance('forum', $forumid);
        $context = \context_module::instance($cm->id);
        \mod_forum\event\discussion_created::create(['context' => $context, 'objectid' => $discussion->id,
            'other' => ['forumid' => $forumid]])->trigger();

        $this->assertTrue(has_capability('mod/forum:startdiscussion', $context, $teacher));
        $this->assertFalse(has_capability('mod/forum:startdiscussion', $context, $student));
        foreach ([$teacher, $student] as $user) {
            $this->setUser($user);
            $this->assertSame(['Week 2 is open'], $this->titles());
            $this->assertSame('courseupdate', feed::fetch(0, 50)['items'][0]['type']);
        }

        // Only on the course page.
        display::save($discussion->id, ['course']);
        \cache::make('block_courseupdates', 'feed')->purge();
        $this->assertSame(0, feed::fetch(0, 50)['total']);
        $this->assertSame(1, feed::fetch((int) $course->id, 50, 0, false, null, 'course')['total']);
        $this->assertSame(['course'], display::get($discussion->id));
    }

    /**
     * Learners see new content of their own courses only, and not hidden activities; teachers do.
     */
    public function test_course_and_visibility(): void {
        $gen = $this->getDataGenerator();
        $course1 = $gen->create_course();
        $course2 = $gen->create_course();
        $student = $gen->create_and_enrol($course1, 'student');
        $teacher = $gen->create_and_enrol($course1, 'editingteacher');
        $this->setAdminUser();
        $gen->create_module('page', ['course' => $course1->id, 'name' => 'Visible page']);
        $gen->create_module('page', ['course' => $course1->id, 'name' => 'Hidden page', 'visible' => 0]);
        $gen->create_module('page', ['course' => $course2->id, 'name' => 'Other course page']);

        $this->setUser($student);
        $titles = $this->titles();
        $this->assertContains('Visible page', $titles);
        $this->assertNotContains('Hidden page', $titles);
        $this->assertNotContains('Other course page', $titles);
        $this->assertSame([], $this->titles((int) $course2->id));

        $this->setUser($teacher);
        $titles = $this->titles();
        $this->assertContains('Hidden page', $titles);
        $this->assertNotContains('Other course page', $titles);
    }

    /**
     * Updates the user made are left out.
     */
    public function test_own_actions_left_out(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $gen->create_module('page', ['course' => $course->id, 'name' => 'My page']);
        $this->assertNotContains('My page', $this->titles());
    }

    /**
     * Submissions are for those who grade them, within their groups (separate groups).
     */
    public function test_submissions_for_graders_in_their_groups(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');
        $grader = $gen->create_and_enrol($course, 'teacher'); // Non-editing: no moodle/site:accessallgroups.
        $group1 = $gen->create_group(['courseid' => $course->id]);
        $group2 = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $group1->id, 'userid' => $student1->id]);
        $gen->create_group_member(['groupid' => $group2->id, 'userid' => $student2->id]);
        $gen->create_group_member(['groupid' => $group1->id, 'userid' => $grader->id]);

        $this->setAdminUser();
        $assign = $gen->create_module('assign', ['course' => $course->id, 'name' => 'Essay']);
        $cm = get_coursemodule_from_instance('assign', $assign->id);
        $context = \context_module::instance($cm->id);
        foreach ([$student1, $student2] as $student) {
            $this->setUser($student);
            \mod_assign\event\assessable_submitted::create([
                'objectid' => $student->id,
                'context' => $context,
                'other' => ['submission_editable' => true],
            ])->trigger();
        }

        $this->setUser($grader);
        $items = array_filter(feed::fetch(0, 50)['items'], fn($item) => $item['type'] === 'submission');
        $this->assertCount(1, $items);
        $this->assertSame((int) $student1->id, reset($items)['actorid']);

        $this->setUser($student2);
        \cache::make('block_courseupdates', 'feed')->purge();
        $items = array_filter(feed::fetch(0, 50)['items'], fn($item) => $item['type'] === 'submission');
        $this->assertCount(0, $items);
    }

    /**
     * Learners see their own grades only, and not hidden ones.
     */
    public function test_grades(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');
        $this->setAdminUser();
        $visible = $gen->create_grade_item(['courseid' => $course->id, 'itemname' => 'Visible grade']);
        $hidden = $gen->create_grade_item(['courseid' => $course->id, 'itemname' => 'Hidden grade', 'hidden' => 1]);
        foreach ([$visible, $hidden] as $record) {
            $item = \grade_item::fetch(['id' => $record->id]);
            $item->update_final_grade($student1->id, 80, 'test');
        }

        $this->setUser($student1);
        $titles = $this->titles();
        $this->assertContains('Visible grade', $titles);
        $this->assertNotContains('Hidden grade', $titles);

        $this->setUser($student2);
        $this->assertNotContains('Visible grade', $this->titles());
    }

    /**
     * Deadlines coming up, for those who can submit.
     */
    public function test_deadlines(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $this->setAdminUser();
        $gen->create_module('assign', ['course' => $course->id, 'name' => 'Soon', 'duedate' => time() + 2 * DAYSECS]);
        $gen->create_module('assign', ['course' => $course->id, 'name' => 'Later', 'duedate' => time() + 30 * DAYSECS]);

        $this->setUser($student);
        \cache::make('block_courseupdates', 'feed')->purge();
        $deadlines = array_map(fn($item) => strip_tags($item['title']),
            array_filter(feed::fetch(0, 50)['items'], fn($item) => $item['type'] === 'deadline'));
        $this->assertSame(['Soon'], array_values($deadlines));
    }
}
