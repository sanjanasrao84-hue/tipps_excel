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
 * Site staff in every course: the site administrators and the users with a Manager role on the whole site are
 * enrolled (manual enrolment) in each course, with the course's Manager role, so My courses lists every course for them
 * with its Add content and Edit buttons. Done when a course is created, when someone gets the Manager role on the site,
 * by the upgrade that added this, and by cli/enrolstaff.php (for all existing courses, e.g. after adding a site admin).
 * Nobody is unenrolled: someone who is already in a course keeps their enrolment and role there.
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class staff_enrolment {

    /**
     * The course role given: the Manager role (short name manager, else the first role of the manager archetype).
     *
     * @return int 0 when the site has none.
     */
    public static function role_id(): int {
        global $DB;
        $id = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        if (!$id) {
            $ids = $DB->get_fieldset_select('role', 'id', 'archetype = ?', ['manager']);
            $id = $ids ? reset($ids) : 0;
        }
        return (int) $id;
    }

    /**
     * The site staff: site administrators and users with a manager archetype role in the system context.
     *
     * @return int[] User ids.
     */
    public static function staff(): array {
        global $DB;
        $ids = array_map('intval', array_keys(get_admins()));
        $sql = "SELECT DISTINCT ra.userid
                  FROM {role_assignments} ra
                  JOIN {role} r ON r.id = ra.roleid AND r.archetype = :archetype
                  JOIN {user} u ON u.id = ra.userid AND u.deleted = 0
                 WHERE ra.contextid = :contextid";
        foreach ($DB->get_fieldset_sql($sql, ['archetype' => 'manager', 'contextid' => \context_system::instance()->id]) as $id) {
            $ids[] = (int) $id;
        }
        return array_values(array_unique(array_filter($ids, fn($id) => $id && !isguestuser($id))));
    }

    /**
     * Enrols users in a course who are not in it yet.
     *
     * @param int $courseid
     * @param int[] $userids
     * @return int How many were enrolled.
     */
    public static function enrol(int $courseid, array $userids): int {
        global $DB;

        $roleid = self::role_id();
        $plugin = enrol_get_plugin('manual');
        if ($courseid == SITEID || !$roleid || !$plugin || !$userids) {
            return 0;
        }
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course) {
            return 0;
        }
        $context = \context_course::instance($courseid);
        $todo = array_filter($userids, fn($userid) => !is_enrolled($context, $userid));
        if (!$todo) {
            return 0;
        }
        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
        if (!$instance) {
            $instanceid = $plugin->add_default_instance($course) ?: $plugin->add_instance($course);
            $instance = $instanceid ? $DB->get_record('enrol', ['id' => $instanceid]) : null;
        }
        if (!$instance) {
            return 0;
        }
        foreach ($todo as $userid) {
            // An enrolment that was suspended or ended is made active again.
            $plugin->enrol_user($instance, $userid, $roleid, 0, 0, ENROL_USER_ACTIVE);
        }
        return count($todo);
    }

    /**
     * Every site staff member in every course.
     *
     * @return int How many enrolments were added.
     */
    public static function sync_all(): int {
        global $DB;
        $staff = self::staff();
        $count = 0;
        foreach ($DB->get_fieldset_select('course', 'id', 'id <> ?', [SITEID]) as $courseid) {
            $count += self::enrol((int) $courseid, $staff);
        }
        return $count;
    }

    /**
     * A new course: the site staff join it.
     *
     * @param \core\event\course_created $event
     * @return void
     */
    public static function course_created(\core\event\course_created $event): void {
        self::enrol((int) $event->objectid, self::staff());
    }

    /**
     * Someone got a Manager role on the whole site: they join every course.
     *
     * @param \core\event\role_assigned $event
     * @return void
     */
    public static function role_assigned(\core\event\role_assigned $event): void {
        global $DB;
        if ($event->contextlevel != CONTEXT_SYSTEM
                || $DB->get_field('role', 'archetype', ['id' => $event->objectid]) !== 'manager') {
            return;
        }
        foreach ($DB->get_fieldset_select('course', 'id', 'id <> ?', [SITEID]) as $courseid) {
            self::enrol((int) $courseid, [(int) $event->relateduserid]);
        }
    }
}
