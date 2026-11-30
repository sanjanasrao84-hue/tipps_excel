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

namespace theme_eadtraining\local;

/**
 * Teachers' Dashboard: someone who teaches sees only the courses they teach.
 *
 * A course is taught when the user has an active enrolment in it and a Teacher or Non-editing teacher role there
 * (any role with the editingteacher or teacher archetype, given by hand, by an enrolment method or by a subscription
 * plan). On the Dashboard such users get the teaching overview (output\glass_dashboard) and the learner course
 * blocks are not shown.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teaching {

    /** @var string[] Role archetypes that count as teaching. */
    const ARCHETYPES = ['editingteacher', 'teacher'];

    /** @var string[] Dashboard blocks listing the user's own learning, hidden for teachers (except while editing). */
    const LEARNER_BLOCKS = ['myoverview', 'timeline', 'recentlyaccesseditems', 'recentlyaccessedcourses', 'starredcourses'];

    /** @var array userid => course ids, for this request. */
    private static array $cache = [];

    /**
     * Courses the user teaches (see the class comment).
     *
     * @param int $userid
     * @return int[] Course ids.
     */
    public static function course_ids(int $userid): array {
        global $DB;

        if (isset(self::$cache[$userid])) {
            return self::$cache[$userid];
        }
        if (!$userid || isguestuser($userid)) {
            return self::$cache[$userid] = [];
        }
        [$insql, $params] = $DB->get_in_or_equal(self::ARCHETYPES, SQL_PARAMS_NAMED);
        $params += ['userid' => $userid, 'courselevel' => CONTEXT_COURSE, 'siteid' => SITEID];
        $withrole = $DB->get_fieldset_sql(
            "SELECT DISTINCT ctx.instanceid
               FROM {role_assignments} ra
               JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :courselevel
               JOIN {role} r ON r.id = ra.roleid
              WHERE ra.userid = :userid AND r.archetype $insql AND ctx.instanceid <> :siteid", $params);
        if (!$withrole) {
            return self::$cache[$userid] = [];
        }
        // Only courses with an active enrolment: an expired or suspended one keeps its role but gives no access.
        $active = array_keys(enrol_get_all_users_courses($userid, true, 'id'));
        return self::$cache[$userid] = array_values(array_intersect(array_map('intval', $withrole), $active));
    }

    /**
     * Whether the user teaches at least one course.
     *
     * @param int $userid
     * @return bool
     */
    public static function is_teacher(int $userid): bool {
        return (bool) self::course_ids($userid);
    }

    /**
     * Whether a block is left out of a teacher's Dashboard: the learner course blocks, unless they edit the page.
     *
     * Only the Dashboard (layout mydashboard): "My courses" (my/courses.php) has the same page type, my-index,
     * and its Course overview block must stay.
     *
     * @param \moodle_page $page
     * @param string $blockname
     * @return bool
     */
    public static function hides_block(\moodle_page $page, string $blockname): bool {
        global $USER;
        return $page->pagetype === 'my-index' && $page->pagelayout === 'mydashboard'
            && in_array($blockname, self::LEARNER_BLOCKS, true)
            && !$page->user_is_editing()
            && isloggedin() && !isguestuser()
            && self::is_teacher((int) $USER->id);
    }
}
