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
 * visitors and people without a course do not see them, on Home, in lists or by their address (hook_callbacks).
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class system_updates {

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
        return is_siteadmin() || (bool) enrol_get_all_users_courses($USER->id, true, 'id');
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
     * Where an administrator writes one; creates the forum when the site has none.
     *
     * @return string Empty for everyone else.
     */
    public static function write_url(): string {
        global $CFG;
        if (!is_siteadmin()) {
            return '';
        }
        $forum = self::forum();
        if (!$forum) {
            require_once($CFG->dirroot . '/mod/forum/lib.php');
            $forum = forum_get_course_forum(SITEID, 'news');
        }
        self::restrict_posting();
        return $forum ? (new \moodle_url('/mod/forum/post.php', ['forum' => $forum->id]))->out(false) : '';
    }
}
