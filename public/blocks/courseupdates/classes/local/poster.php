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

use context_course;
use context_module;
use stdClass;

/**
 * Where announcements and updates written by teachers and admins go.
 *
 * Announcements: the course's Announcements (news) forum. Updates: a forum of the course recognised by its ID number
 * (IDNUMBER), created with the first update. Only those who may post announcements can post in it, nobody is
 * subscribed by default (no emails), and the feed lists its discussions as "Update" (source\logstore).
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class poster {

    /** @var string Post to the Announcements forum. */
    const ANNOUNCEMENT = 'announcement';

    /** @var string Post to the Updates forum. */
    const UPDATE = 'update';

    /** @var string ID number of the course module of a course's Updates forum. */
    const IDNUMBER = 'courseupdates';

    /** @var array Type => capabilities needed in the course. The Updates forum may have to be created. */
    const CAPABILITIES = [
        self::ANNOUNCEMENT => ['mod/forum:addnews'],
        self::UPDATE => ['mod/forum:addnews', 'mod/forum:addinstance', 'moodle/course:manageactivities'],
    ];

    /**
     * Whether the current user may add this type of post.
     *
     * @param string $type
     * @param context_course $context
     * @return bool
     */
    public static function can_add(string $type, context_course $context): bool {
        return $context->instanceid != SITEID && isset(self::CAPABILITIES[$type])
            && has_all_capabilities(self::CAPABILITIES[$type], $context);
    }

    /**
     * Throws an exception when the current user may not add this type of post.
     *
     * @param string $type
     * @param context_course $context
     * @return void
     */
    public static function require_can_add(string $type, context_course $context): void {
        if ($context->instanceid == SITEID || !isset(self::CAPABILITIES[$type])) {
            throw new \moodle_exception('invalidparameter', 'debug');
        }
        foreach (self::CAPABILITIES[$type] as $capability) {
            require_capability($capability, $context);
        }
    }

    /**
     * The forum to post in, created when the course does not have it yet.
     *
     * @param string $type
     * @param stdClass $course
     * @return int Forum id.
     */
    public static function forum_id(string $type, stdClass $course): int {
        global $CFG;
        require_once($CFG->dirroot . '/mod/forum/lib.php');

        if ($type === self::ANNOUNCEMENT) {
            return (int) forum_get_course_forum($course->id, 'news')->id;
        }
        $forum = self::find($course->id) ?? self::create($course);
        self::restrict(context_module::instance($forum->cmid));
        return (int) $forum->id;
    }

    /**
     * The course's Updates forum.
     *
     * @param int $courseid
     * @return stdClass|null id, cmid
     */
    protected static function find(int $courseid): ?stdClass {
        global $DB;
        $forums = $DB->get_records_sql(
            "SELECT cm.instance AS id, cm.id AS cmid
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = :forum
              WHERE cm.course = :courseid AND cm.idnumber = :idnumber AND cm.deletioninprogress = 0
           ORDER BY cm.id", ['forum' => 'forum', 'courseid' => $courseid, 'idnumber' => self::IDNUMBER], 0, 1);
        return reset($forums) ?: null;
    }

    /**
     * Creates the course's Updates forum in its first section, next to Announcements.
     *
     * @param stdClass $course
     * @return stdClass id, cmid
     */
    protected static function create(stdClass $course): stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/filelib.php');

        $info = create_module((object) [
            'modulename' => 'forum',
            'course' => $course->id,
            'section' => 0,
            'visible' => 1,
            'cmidnumber' => self::IDNUMBER,
            'name' => get_string('updatesforum', 'block_courseupdates'),
            'introeditor' => [
                'text' => get_string('updatesforum_intro', 'block_courseupdates'),
                'format' => FORMAT_HTML,
                'itemid' => IGNORE_FILE_MERGE, // No files.
            ],
            'type' => 'general',
            'forcesubscribe' => FORUM_CHOOSESUBSCRIBE,
            'maxbytes' => $CFG->forum_announcementmaxbytes ?? 0,
            'maxattachments' => $CFG->forum_announcementmaxattachments ?? 1,
            'grade_forum' => 0,
        ]);
        return (object) ['id' => $info->instance, 'cmid' => $info->coursemodule];
    }

    /**
     * Only roles that may post announcements can post in the Updates forum. Checked at every use: a restored or
     * copied course may have the forum without these overrides.
     *
     * @param context_module $context
     * @return void
     */
    protected static function restrict(context_module $context): void {
        $posters = get_roles_with_capability('mod/forum:addnews', CAP_ALLOW, $context);
        foreach (['mod/forum:startdiscussion', 'mod/forum:replypost'] as $capability) {
            foreach (array_diff_key(get_roles_with_capability($capability, CAP_ALLOW, $context), $posters) as $role) {
                assign_capability($capability, CAP_PREVENT, $role->id, $context, true);
            }
        }
    }
}
