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

    /**
     * The id of the Manager role.
     *
     * @return int
     */
    private function manager_role(): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
    }

    public function test_system_updates_need_a_course(): void {
        $this->assertTrue(system_updates::can_see());
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->assertFalse(system_updates::can_see());
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->assertTrue(system_updates::can_see());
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

    public function test_delete(): void {
        global $DB;
        $id = $this->post(['topics' => ['Sleep']]);
        post::delete($id);
        $this->assertNull(post::get($id));
        $this->assertFalse($DB->record_exists('tag_instance', ['component' => 'local_editorial', 'itemid' => $id]));
    }
}
