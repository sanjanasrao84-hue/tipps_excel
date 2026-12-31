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
 * System updates: news about the site itself (maintenance, new features), kept in the site announcements forum.
 *
 * Only administrators post them. They are for administrators and for people who are in a course (an active enrolment);
 * visitors and people without a course do not see them, on Home, in lists or by their address (hook_callbacks). The course
 * Feeds (seedfeedscourse.php) does not count: to its subscribers it is updates, not a course.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class system_updates {

    /** @var string ID number of the course Feeds (seedfeedscourse.php). */
    const FEEDS_IDNUMBER = 'feeds-course';

    /**
     * The site announcements forum.
     *
     * @return \stdClass|null Null: the site has none yet.
     */
    public static function forum(): ?\stdClass {
        global $DB;
        return $DB->get_record('forum', ['course' => SITEID, 'type' => 'news'], '*', IGNORE_MULTIPLE) ?: null;
    }

    /**
     * Whether the current user may read system updates.
     *
     * @return bool
     */
    public static function can_see(): bool {
        global $USER;
        if (!isloggedin() || isguestuser()) {
            return false;
        }
        return is_siteadmin() || (bool) array_diff(self::course_ids((int) $USER->id), [self::feeds_id()]);
    }

    /**
     * Whether Feeds is the only course a user is in: they get Home with the feed, without Dashboard and My courses
     * (local_rolerequest\page_access).
     *
     * @param int $userid
     * @return bool
     */
    public static function only_feeds(int $userid): bool {
        $feeds = self::feeds_id();
        return $feeds && self::course_ids($userid) === [$feeds];
    }

    /**
     * The courses a user has an active enrolment in.
     *
     * @param int $userid
     * @return int[]
     */
    private static function course_ids(int $userid): array {
        return array_map('intval', array_keys(enrol_get_all_users_courses($userid, true, 'id')));
    }

    /**
     * The course Feeds.
     *
     * @return int 0: the site has none.
     */
    private static function feeds_id(): int {
        global $DB;
        return (int) $DB->get_field('course', 'id', ['idnumber' => self::FEEDS_IDNUMBER], IGNORE_MULTIPLE);
    }

    /**
     * Takes the permission to start site announcements from every role, in that forum only. Administrators need none.
     * Run again it does nothing, unless the forum was made anew.
     *
     * @return void
     */
    public static function restrict_posting(): void {
        $forum = self::forum();
        $cm = $forum ? get_coursemodule_from_instance('forum', $forum->id, SITEID) : false;
        if (!$cm || (int) get_config('local_editorial', 'restrictedcm') === (int) $cm->id) {
            return;
        }
        $context = \context_module::instance($cm->id);
        foreach (get_all_roles() as $role) {
            assign_capability('mod/forum:addnews', CAP_PREVENT, $role->id, $context->id, true);
        }
        set_config('restrictedcm', $cm->id, 'local_editorial');
    }

    /**
     * Where an administrator writes one (system.php).
     *
     * @return string Empty for everyone else.
     */
    public static function write_url(): string {
        if (!is_siteadmin()) {
            return '';
        }
        self::restrict_posting();
        return (new \moodle_url('/local/editorial/system.php'))->out(false);
    }

    /**
     * The forum to write in; made now when the site has none.
     *
     * @return \stdClass
     */
    public static function forum_to_write(): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        $forum = self::forum() ?? forum_get_course_forum(SITEID, 'news');
        if (!$forum) {
            throw new \moodle_exception('couldnotadd', 'forum');
        }
        self::restrict_posting();
        return $forum;
    }

    /**
     * Posts a system update, as the forum's own page does.
     *
     * @param \stdClass $data From form\system_form: title, message (text, format, itemid), and optionally picture, topics, pinned
     * @param \moodleform|null $form The form, for its picture
     * @return int The discussion's id
     */
    public static function add(\stdClass $data, ?\moodleform $form = null): int {
        global $DB;
        if (!is_siteadmin()) {
            throw new \moodle_exception('error_systemadminonly', 'local_editorial');
        }
        $forum = self::forum_to_write();
        $context = \context_module::instance(get_coursemodule_from_instance('forum', $forum->id, SITEID, false, MUST_EXIST)->id);
        $id = forum_add_discussion((object) [
            'course' => SITEID,
            'forum' => $forum->id,
            'name' => $data->title,
            'message' => $data->message['text'],
            'messageformat' => $data->message['format'],
            'messagetrust' => trusttext_trusted($context),
            'itemid' => $data->message['itemid'] ?? 0,
            'attachments' => $data->picture ?? null,
            'tags' => $data->topics ?? [],
            'pinned' => empty($data->pinned) ? FORUM_DISCUSSION_UNPINNED : FORUM_DISCUSSION_PINNED,
            'mailnow' => 0,
            'groupid' => -1,
            'timestart' => 0,
            'timeend' => 0,
        ], $form);
        $event = \mod_forum\event\discussion_created::create(['context' => $context, 'objectid' => $id,
            'other' => ['forumid' => $forum->id]]);
        $event->add_record_snapshot('forum_discussions', $DB->get_record('forum_discussions', ['id' => $id], '*', MUST_EXIST));
        $event->trigger();
        return $id;
    }
}
