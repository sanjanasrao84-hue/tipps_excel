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

namespace block_course_announcements\external;

use core_external\external_api;

/**
 * Tests for the block_course_announcements_get_announcements web service.
 *
 * @package    block_course_announcements
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_course_announcements\external\get_announcements
 * @covers     \block_course_announcements\local\announcements
 */
final class get_announcements_test extends \core_external\tests\externallib_testcase {

    /** @var \stdClass First course. */
    private $course1;

    /** @var \stdClass Second course. */
    private $course2;

    /** @var \stdClass Announcement forum of course 1. */
    private $forum1;

    /** @var \stdClass Teacher of course 1. */
    private $teacher;

    /**
     * Two courses, each with an announcement forum and one announcement.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();

        $this->course1 = $gen->create_course(['fullname' => 'Course one']);
        $this->course2 = $gen->create_course(['fullname' => 'Course two']);
        $this->teacher = $gen->create_and_enrol($this->course1, 'editingteacher');
        $this->forum1 = $gen->create_module('forum', ['course' => $this->course1->id, 'type' => 'news']);
        $forum2 = $gen->create_module('forum', ['course' => $this->course2->id, 'type' => 'news']);

        $this->add_announcement($this->forum1, 'Course one news', time() - HOURSECS);
        $this->add_announcement($forum2, 'Course two news', time() - HOURSECS);
    }

    /**
     * Posts an announcement.
     *
     * @param \stdClass $forum
     * @param string $title
     * @param int $time
     * @param int $groupid
     * @return \stdClass
     */
    private function add_announcement(\stdClass $forum, string $title, int $time, int $groupid = -1): \stdClass {
        $admin = get_admin();
        return $this->getDataGenerator()->get_plugin_generator('mod_forum')->create_discussion([
            'course' => $forum->course,
            'forum' => $forum->id,
            'userid' => $admin->id,
            'name' => $title,
            'message' => "<p>Message of {$title}</p>",
            'timemodified' => $time,
            'groupid' => $groupid,
        ]);
    }

    /**
     * Calls the web service as the current user.
     *
     * @param int $limit
     * @param int $offset
     * @return array
     */
    private function call(int $limit = 10, int $offset = 0): array {
        $result = get_announcements::execute($limit, $offset);
        return external_api::clean_returnvalue(get_announcements::execute_returns(), $result);
    }

    /**
     * Titles of the returned announcements.
     *
     * @param array $result
     * @return string[]
     */
    private function titles(array $result): array {
        return array_column($result['announcements'], 'title');
    }

    public function test_enrolled_student_sees_only_their_course(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course1, 'student');
        $this->setUser($student);

        $result = $this->call();

        $this->assertSame(['Course one news'], $this->titles($result));
        $this->assertSame(1, $result['total']);
        $announcement = $result['announcements'][0];
        $this->assertSame('Course one', $announcement['coursename']);
        $this->assertSame(fullname(get_admin()), $announcement['author']);
        $this->assertStringContainsString('Message of Course one news', $announcement['message']);
        $this->assertTrue($announcement['isnew']);
    }

    public function test_unrelated_user_sees_nothing(): void {
        $this->setUser($this->getDataGenerator()->create_user());

        $result = $this->call();

        $this->assertSame([], $result['announcements']);
        $this->assertSame(0, $result['total']);
    }

    public function test_unauthenticated_request_is_rejected(): void {
        $this->setUser(null);

        $this->expectException(\require_login_exception::class);
        get_announcements::execute();
    }

    public function test_guest_sees_nothing(): void {
        $this->setGuestUser();

        $this->assertSame([], $this->call()['announcements']);
    }

    public function test_teacher_sees_the_course_they_teach(): void {
        $this->setUser($this->teacher);

        $this->assertSame(['Course one news'], $this->titles($this->call()));
    }

    public function test_admin_sees_all_courses(): void {
        $this->setAdminUser();

        $titles = $this->titles($this->call());

        sort($titles);
        $this->assertSame(['Course one news', 'Course two news'], $titles);
    }

    public function test_suspended_enrolment_sees_nothing(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course1, 'student', null, 'manual', 0, 0,
            ENROL_USER_SUSPENDED);
        $this->setUser($student);

        $this->assertSame([], $this->call()['announcements']);
    }

    public function test_hidden_forum_is_not_shown_to_students(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course1, 'student');
        set_coursemodule_visible($this->forum1->cmid, 0);
        $this->setUser($student);

        $this->assertSame([], $this->call()['announcements']);
    }

    public function test_separate_groups_hide_other_groups(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->forum1->cmid]);
        rebuild_course_cache($this->course1->id, true);
        $groupa = $gen->create_group(['courseid' => $this->course1->id]);
        $groupb = $gen->create_group(['courseid' => $this->course1->id]);
        $student = $gen->create_and_enrol($this->course1, 'student');
        $gen->create_group_member(['groupid' => $groupa->id, 'userid' => $student->id]);
        $this->add_announcement($this->forum1, 'Group A news', time() - 60, $groupa->id);
        $this->add_announcement($this->forum1, 'Group B news', time() - 30, $groupb->id);
        $this->setUser($student);

        $titles = $this->titles($this->call());

        $this->assertSame(['Group A news', 'Course one news'], $titles);
    }

    public function test_newest_first_and_paging(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course1, 'student');
        $this->add_announcement($this->forum1, 'Older', time() - 3 * DAYSECS);
        $this->add_announcement($this->forum1, 'Newest', time() - 60);
        $this->setUser($student);

        $first = $this->call(2, 0);
        $second = $this->call(2, 2);

        $this->assertSame(['Newest', 'Course one news'], $this->titles($first));
        $this->assertTrue($first['hasmore']);
        $this->assertSame(['Older'], $this->titles($second));
        $this->assertFalse($second['hasmore']);
        $this->assertSame(3, $second['total']);
        $this->assertFalse($second['announcements'][0]['isnew']);
    }

    public function test_query_count_does_not_grow_with_courses(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $student = $gen->create_and_enrol($this->course1, 'student');
        $this->setUser($student);
        $this->call(); // Warm the caches.
        $reads = $DB->perf_get_reads();
        $this->call();
        $onecourse = $DB->perf_get_reads() - $reads;

        foreach (range(1, 5) as $i) {
            $course = $gen->create_course();
            $forum = $gen->create_module('forum', ['course' => $course->id, 'type' => 'news']);
            $this->add_announcement($forum, "News {$i}", time() - $i * 60);
            $gen->enrol_user($student->id, $course->id, 'student');
        }
        $this->call(); // Warm the caches for the new courses.
        $reads = $DB->perf_get_reads();
        $result = $this->call();
        $sixcourses = $DB->perf_get_reads() - $reads;

        $this->assertSame(6, $result['total']);
        $this->assertSame($onecourse, $sixcourses);
    }

    public function test_site_announcements_are_included(): void {
        $gen = $this->getDataGenerator();
        $siteforum = $gen->create_module('forum', ['course' => SITEID, 'type' => 'news']);
        $this->add_announcement($siteforum, 'Site news', time() - MINSECS);

        // An enrolled student gets their course's and the site's, newest first; the site one is labelled.
        $this->setUser($gen->create_and_enrol($this->course1, 'student'));
        $result = $this->call();
        $this->assertSame(['Site news', 'Course one news'], $this->titles($result));
        $this->assertTrue($result['announcements'][0]['issite']);
        $this->assertSame(get_string('siteannouncement', 'block_course_announcements'),
            $result['announcements'][0]['coursename']);
        $this->assertFalse($result['announcements'][1]['issite']);

        // Someone in no course gets none: system updates are for people in a course (local_editorial\system_updates).
        $this->setUser($gen->create_user());
        $this->assertSame([], $this->titles($this->call()));
    }

    public function test_unread_until_opened(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        // Discussion views go to the standard log at once.
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);

        $gen = $this->getDataGenerator();
        // Forum tracking off (Moodle's default): still unread until opened.
        $student = $gen->create_and_enrol($this->course1, 'student', ['trackforums' => 0]);
        $this->setUser($student);
        $announcement = $this->call()['announcements'][0];
        $this->assertTrue($announcement['unread']);

        // Opening the discussion (discussion_viewed, as discuss.php logs it) makes it read.
        $cm = get_coursemodule_from_instance('forum', $this->forum1->id);
        \mod_forum\event\discussion_viewed::create([
            'context' => \context_module::instance($cm->id),
            'objectid' => $announcement['id'],
        ])->trigger();
        $this->assertFalse($this->call()['announcements'][0]['unread']);

        // Or a forum read record (read tracking on).
        $tracker = $gen->create_and_enrol($this->course1, 'student', ['trackforums' => 1]);
        $this->setUser($tracker);
        $this->assertTrue($this->call()['announcements'][0]['unread']);
        $discussion = $DB->get_record('forum_discussions', ['id' => $announcement['id']]);
        forum_tp_add_read_record($tracker->id, $discussion->firstpost);
        $this->assertFalse($this->call()['announcements'][0]['unread']);

        // The author's own announcements are never unread.
        $this->setAdminUser();
        $this->assertFalse($this->call()['announcements'][0]['unread']);
    }
}
