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

namespace block_activitytracker\local;

use context_course;
use context_system;

/**
 * The courses each view covers, for the session user.
 *
 *  - Own activity: the courses they are enrolled in, with an active enrolment (enrol_get_my_courses()).
 *  - My students: the courses they teach (a role with the Teacher or Non-editing teacher archetype in the course,
 *    with an active enrolment) where they have block/activitytracker:viewstudents.
 *  - Overview: the courses where they have block/activitytracker:viewoverview.
 *
 * With a course id (the block on a course page), each is that one course or nothing.
 *
 * @package    block_activitytracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scope {

    /** @var string[] Role archetypes that count as teaching. */
    const TEACHER_ARCHETYPES = ['editingteacher', 'teacher'];

    /** @var string */
    const CAP_STUDENTS = 'block/activitytracker:viewstudents';

    /** @var string */
    const CAP_OVERVIEW = 'block/activitytracker:viewoverview';

    /**
     * The session user's courses with an active enrolment.
     *
     * @param int $courseid 0 for all.
     * @return \stdClass[] Courses by id, by name.
     */
    public static function learner_courses(int $courseid = 0): array {
        $courses = enrol_get_my_courses(['enablecompletion', 'summary', 'summaryformat'], 'fullname ASC');
        if ($courseid) {
            return isset($courses[$courseid]) ? [$courseid => $courses[$courseid]] : [];
        }
        return $courses;
    }

    /**
     * Ids of the courses the user teaches and may see the students' activity of.
     *
     * @param int $userid
     * @param \stdClass[] $enrolled The user's courses with an active enrolment, by id.
     * @return int[]
     */
    public static function taught_course_ids(int $userid, array $enrolled): array {
        global $DB;

        if (!$enrolled) {
            return [];
        }
        [$archsql, $params] = $DB->get_in_or_equal(self::TEACHER_ARCHETYPES, SQL_PARAMS_NAMED, 'arch');
        [$coursesql, $courseparams] = $DB->get_in_or_equal(array_keys($enrolled), SQL_PARAMS_NAMED, 'crs');
        $params += $courseparams + ['userid' => $userid, 'courselevel' => CONTEXT_COURSE];
        $ids = $DB->get_fieldset_sql(
            "SELECT DISTINCT ctx.instanceid
               FROM {role_assignments} ra
               JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :courselevel
               JOIN {role} r ON r.id = ra.roleid
              WHERE ra.userid = :userid AND r.archetype $archsql AND ctx.instanceid $coursesql", $params);
        return array_values(array_filter(array_map('intval', $ids),
            fn(int $id) => has_capability(self::CAP_STUDENTS, context_course::instance($id), $userid)));
    }

    /**
     * Courses the overview covers.
     *
     * @param int $userid
     * @param int $courseid 0 for all.
     * @return int[]|null Course ids, or null for every course of the site.
     */
    public static function overview_course_ids(int $userid, int $courseid = 0): ?array {
        if ($courseid) {
            return has_capability(self::CAP_OVERVIEW, context_course::instance($courseid), $userid) ? [$courseid] : [];
        }
        if (has_capability(self::CAP_OVERVIEW, context_system::instance(), $userid)) {
            return null;
        }
        $courses = get_user_capability_course(self::CAP_OVERVIEW, $userid, true, '', 'id ASC') ?: [];
        return array_values(array_filter(array_map(fn($c) => (int) $c->id, $courses), fn(int $id) => $id != SITEID));
    }

    /**
     * SQL condition on a course id column: one of the courses, or any course but the site when $ids is null.
     *
     * @param string $field Column, e.g. l.courseid.
     * @param int[]|null $ids
     * @param string $prefix Parameter name prefix, unique in the query.
     * @return array [sql, params]
     */
    public static function course_condition(string $field, ?array $ids, string $prefix): array {
        global $DB;
        if ($ids === null) {
            return ["$field > :{$prefix}site", [$prefix . 'site' => SITEID]];
        }
        [$sql, $params] = $DB->get_in_or_equal($ids ?: [0], SQL_PARAMS_NAMED, $prefix);
        return ["$field $sql", $params];
    }
}
