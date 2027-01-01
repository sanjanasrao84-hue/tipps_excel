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

namespace local_editorial;

/**
 * Who writes and reads the feed and the system updates, and moving an old article.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_editorial\post
 * @covers     \local_editorial\system_updates
 * @covers     \local_editorial\writer_list
 * @covers     \local_editorial\importer
 */
final class editorial_test extends \advanced_testcase {

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * A post.
     *
     * @param array $data
     * @return int
     */
    private function post(array $data = []): int {
        return post::save((object) ($data + ['kind' => 'blog', 'title' => 'Post', 'content' => '<p>Text</p>',
            'contentformat' => FORMAT_HTML, 'published' => 1]));
    }

    public function test_only_published_posts_are_public(): void {
        $out = $this->post(['topics' => ['Sleep']]);
        $draft = $this->post(['published' => 0]);
        $later = $this->post(['timepublished' => time() + HOURSECS]);
        $video = $this->post(['kind' => 'video', 'timepublished' => time() - HOURSECS]);
        $this->assertEquals([$out, $video], array_keys(post::published(10)));
        $this->assertEquals([$video], array_keys(post::published(10, 0, ['video'])));
        $this->assertEquals(2, post::count());
        $this->assertNotNull(post::get($draft));
        $this->assertEquals('Sleep', post::cards([post::get($out)])[0]['topics'][0]['name']);

        $this->setUser(null);
        $this->assertNotNull(post::get($out));
        $this->assertNull(post::get($draft));
        $this->assertNull(post::get($later));
    }

    public function test_only_administrators_write(): void {
        $this->assertTrue(post::can_manage());
        $manager = $this->getDataGenerator()->create_user();
        role_assign($this->manager_role(), $manager->id, \context_system::instance());
        $forum = forum_get_course_forum(SITEID, 'news');
        $context = \context_module::instance(get_coursemodule_from_instance('forum', $forum->id, SITEID)->id);
        $this->assertTrue(has_capability('mod/forum:addnews', $context, $manager));
        system_updates::restrict_posting();
        $this->assertFalse(has_capability('mod/forum:addnews', $context, $manager));
        $this->assertTrue(has_capability('mod/forum:addnews', $context));
        $this->setUser($manager);
        $this->assertFalse(post::can_manage());
        $this->assertSame('', system_updates::write_url());
    }

    public function test_writers_get_the_permission_from_an_administrator(): void {
        $writer = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $theirs = $this->post(['published' => 0]);
        post::set_writers([$writer->id, guest_user()->id]);
        $this->assertSame([(int) $writer->id], post::writers());

        $this->setUser($writer);
        $this->assertTrue(post::can_write());
        $this->assertFalse(post::can_manage());
        $this->assertSame('', system_updates::write_url());
        $own = $this->post(['published' => 0]);
        $this->assertTrue(post::can_edit(post::get($own)));
        $this->assertNull(post::get($theirs));

        $this->setUser($other);
        $this->assertFalse(post::can_write());
        $this->assertNull(post::get($own));

        $this->setAdminUser();
        $this->assertTrue(post::can_edit(post::get($own)));
        post::set_writers([]);
        $this->setUser($writer);
        $this->assertFalse(post::can_write());
        $this->assertNull(post::get($own));
        $this->expectException(\moodle_exception::class);
        post::set_writers([$writer->id]);
    }

    public function test_feed_editors_change_every_post(): void {
        $editor = $this->getDataGenerator()->create_user();
        $manager = $this->getDataGenerator()->create_user();
        $theirs = $this->post(['published' => 0]);
        $roleid = editor_role::ensure();
        $this->assertSame($roleid, editor_role::ensure());
        role_assign($this->manager_role(), $manager->id, \context_system::instance());
        role_assign($roleid, $editor->id, \context_system::instance());
        $this->assertSame([(int) $editor->id], writer_list::current());
        $this->assertArrayHasKey($roleid, get_assignable_roles(\context_system::instance()));

        $this->setUser($editor);
        $this->assertTrue(post::can_write());
        $this->assertTrue(post::can_edit(post::get($theirs)));
        $this->assertFalse(post::can_manage());
        $this->assertSame('', system_updates::write_url());

        // Managers neither edit the feed nor give the role.
        $this->setUser($manager);
        $this->assertFalse(post::can_write());
        $this->assertArrayNotHasKey($roleid, get_assignable_roles(\context_system::instance()));

        role_unassign($roleid, $editor->id, \context_system::instance()->id);
        $this->setUser($editor);
        $this->assertFalse(post::can_write());
        $this->assertNull(post::get($theirs));
    }

    public function test_writers_are_picked_by_role(): void {
        $generator = $this->getDataGenerator();
        $manager = $generator->create_user(['firstname' => 'Asha']);
        $student = $generator->create_user();
        role_assign($this->manager_role(), $manager->id, \context_system::instance());
        $generator->enrol_user($student->id, $generator->create_course()->id, 'student');

        $this->assertArrayHasKey($this->manager_role(), writer_list::roles());
        [$users, $total] = writer_list::users($this->manager_role(), '', 0, 50);
        $this->assertEquals([[$manager->id], 1], [array_keys($users), $total]);
        $this->assertSame(0, writer_list::users($this->manager_role(), 'nobody', 0, 50)[1]);

        // Saving the managers' list leaves the student's permission alone.
        post::set_writers([$student->id]);
        writer_list::save([$manager->id], [$manager->id]);
        $this->assertEqualsCanonicalizing([$manager->id, $student->id], post::writers());
        // The role's list has everyone, with the permission or without.
        $second = $generator->create_user();
        role_assign($this->manager_role(), $second->id, \context_system::instance());
        $this->assertEqualsCanonicalizing([$manager->id, $second->id],
            array_keys(writer_list::users($this->manager_role(), '', 0, 50)[0]));
        $this->assertEquals(2, writer_list::users(writer_list::CURRENT, '', 0, 50)[1]);
        writer_list::save([$manager->id], []);
        $this->assertEquals([$student->id], post::writers());
    }

    /**
     * The id of the Manager role.
     *
     * @return int
     */
    private function manager_role(): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
    }

    public function test_who_sees_system_updates(): void {
        $this->assertTrue(system_updates::can_see());
        // In no course yet: they see them too.
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->assertTrue(system_updates::can_see());
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->assertTrue(system_updates::can_see());
        $this->assertFalse(system_updates::only_feeds($user->id));

        // Feeds is not a course to its subscribers.
        $subscriber = $this->getDataGenerator()->create_user();
        $feeds = $this->getDataGenerator()->create_course(['idnumber' => system_updates::FEEDS_IDNUMBER]);
        $this->getDataGenerator()->enrol_user($subscriber->id, $feeds->id);
        $this->setUser($subscriber);
        $this->assertFalse(system_updates::can_see());
        $this->assertTrue(system_updates::only_feeds($subscriber->id));
        $this->getDataGenerator()->enrol_user($subscriber->id, $course->id);
        $this->assertTrue(system_updates::can_see());
        $this->assertFalse(system_updates::only_feeds($subscriber->id));

        $this->setGuestUser();
        $this->assertFalse(system_updates::can_see());
        $this->setUser(null);
        $this->assertFalse(system_updates::can_see());
    }

    public function test_moving_an_article(): void {
        global $DB, $USER;
        $forum = forum_get_course_forum(SITEID, 'news');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_forum');
        $article = $generator->create_discussion(['course' => SITEID, 'forum' => $forum->id, 'userid' => $USER->id,
            'name' => 'Old article', 'message' => '<p>Hello</p>', 'tags' => ['Mood']]);
        $post = post::get(importer::move($article->id, 'casestudy'));
        $this->assertEquals(['Old article', 'casestudy', '<p>Hello</p>'], [$post->title, $post->kind, $post->content]);
        $this->assertEquals(['Mood'], array_values(\core_tag_tag::get_item_tags_array('local_editorial', post::TAGITEM, $post->id)));
        $this->assertFalse($DB->record_exists('forum_discussions', ['id' => $article->id]));

        $replied = $generator->create_discussion(['course' => SITEID, 'forum' => $forum->id, 'userid' => $USER->id]);
        $generator->create_post(['discussion' => $replied->id, 'userid' => $USER->id, 'parent' => $replied->firstpost]);
        $this->expectException(\invalid_parameter_exception::class);
        importer::move($replied->id);
    }

    public function test_administrators_write_system_updates(): void {
        global $DB;
        $this->setAdminUser();
        $this->assertStringContainsString('/local/editorial/system.php', system_updates::write_url());
        $data = (object) ['title' => 'Maintenance on Sunday', 'message' => ['text' => '<p>Two hours.</p>', 'format' => FORMAT_HTML],
            'pinned' => 1];
        $discussion = $DB->get_record('forum_discussions', ['id' => system_updates::add($data)], '*', MUST_EXIST);
        $this->assertSame('Maintenance on Sunday', $discussion->name);
        $this->assertEquals(system_updates::forum()->id, $discussion->forum);
        $this->assertEquals(1, $discussion->pinned);
        $this->assertSame('<p>Two hours.</p>', $DB->get_field('forum_posts', 'message', ['id' => $discussion->firstpost]));

        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\moodle_exception::class);
        system_updates::add($data);
    }

    public function test_media_on_the_card(): void {
        $media = fn(string $kind, string $url, string $image = '') => post::media((object) ['kind' => $kind, 'title' => 'T',
            'url' => $url], $image);
        foreach (['https://www.youtube.com/watch?v=XiCrniLQGYc', 'https://www.youtube.com/watch?t=5&v=XiCrniLQGYc',
                'https://youtu.be/XiCrniLQGYc?t=5', 'https://youtube.com/shorts/XiCrniLQGYc'] as $url) {
            $this->assertSame('https://www.youtube-nocookie.com/embed/XiCrniLQGYc', $media('video', $url)['frame'], $url);
        }
        $this->assertTrue($media('video', 'https://youtube.com/shorts/XiCrniLQGYc')['tall']);
        $this->assertSame('https://player.vimeo.com/video/76979871?dnt=1', $media('video', 'https://vimeo.com/76979871')['frame']);
        $this->assertArrayHasKey('file', $media('video', 'https://example.com/a.mp4?x=1'));
        $this->assertSame('example.com', $media('video', 'https://example.com/watch')['host']);
        $this->assertSame('www.who.int', $media('link', 'https://www.who.int/health-topics')['host']);
        $this->assertSame('/p.png', $media('image', '', '/p.png')['picture']);
        $this->assertNull($media('image', ''));
        $this->assertNull($media('blog', ''));
        $this->assertNull($media('link', 'javascript:alert(1)'));
    }

    public function test_the_feed_is_sold_with_a_plan(): void {
        global $DB;
        if (!class_exists('\local_lmssub\access_engine')) {
            $this->markTestSkipped('local_lmssub is not installed');
        }
        $id = $this->post();
        $reader = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $writer = $this->getDataGenerator()->create_user();
        post::set_writers([$writer->id]);
        $now = time();
        $plan = fn(int $feed) => (int) $DB->insert_record('local_lmssub_plan', ['name' => 'Plan', 'type' => 'course',
            'feed' => $feed, 'timecreated' => $now, 'timemodified' => $now]);
        $subscribe = fn(\stdClass $user, int $planid) => (int) $DB->insert_record('local_lmssub_sub', ['userid' => $user->id,
            'planid' => $planid, 'status' => 'active', 'timestart' => $now, 'timeend' => $now + DAYSECS,
            'timecreated' => $now, 'timemodified' => $now]);

        // No plan includes the feed: everybody reads it, visitors too.
        $subscribe($other, $plan(0));
        $this->setUser(null);
        $this->assertTrue(post::can_read());
        $this->assertNotNull(post::get($id));

        // A plan includes it: nothing for visitors and for subscribers of other plans.
        $sub = $subscribe($reader, $plan(1));
        $this->assertFalse(post::can_read());
        $this->assertSame([], post::published(10));
        $this->assertSame(0, post::count());
        $this->assertNull(post::get($id));
        $this->setUser($other);
        $this->assertFalse(post::can_read());

        // Its subscribers, the writers and the administrators read it.
        $this->setUser($reader);
        $this->assertTrue(post::can_read());
        $this->assertEquals([$id], array_keys(post::published(10)));
        $this->assertNotNull(post::get($id));
        $this->setUser($writer);
        $this->assertTrue(post::can_read());
        $this->setAdminUser();
        $this->assertTrue(post::can_read());

        // Over, or taken away: closed again on the next page.
        $this->setUser($reader);
        $DB->set_field('local_lmssub_sub', 'timeend', $now - DAYSECS, ['id' => $sub]);
        $this->assertFalse(post::can_read());
        $DB->update_record('local_lmssub_sub', ['id' => $sub, 'timeend' => $now + DAYSECS, 'status' => 'revoked']);
        $this->assertFalse(post::can_read());
        $DB->set_field('local_lmssub_sub', 'status', 'active', ['id' => $sub]);
        $this->assertTrue(post::can_read());
    }

    public function test_delete(): void {
        global $DB;
        $id = $this->post(['topics' => ['Sleep']]);
        post::delete($id);
        $this->assertNull(post::get($id));
        $this->assertFalse($DB->record_exists('tag_instance', ['component' => 'local_editorial', 'itemid' => $id]));
    }
}
