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

use cm_info;
use context;
use context_course;
use course_modinfo;
use stdClass;

/**
 * What the current user may see in one course: the activities (from the course cache, so hidden activities and
 * sections, restricted access and moodle/course:viewhiddenactivities are already applied), capabilities and
 * groups.
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class viewer {

    /** @var stdClass The course. */
    public stdClass $course;

    /** @var context_course Its context. */
    public context_course $context;

    /** @var int The user. */
    public int $userid;

    /** @var course_modinfo|null Loaded on first use. */
    protected ?course_modinfo $modinfo = null;

    /** @var string[] Role archetypes of admins (Manager) and faculty (Teacher, Practitioner, Psychologist...). */
    const FACULTY_ARCHETYPES = ['manager', 'editingteacher', 'teacher'];

    /** @var bool|null Loaded on first use, see is_admin_or_faculty(). */
    protected ?bool $adminorfaculty = null;

    /** @var array|null The user's groups, by grouping (0: all). */
    protected ?array $groups = null;

    /**
     * Constructor.
     *
     * @param stdClass $course Course record (id, fullname, shortname, visible at least).
     * @param int $userid
     */
    public function __construct(stdClass $course, int $userid) {
        $this->course = $course;
        $this->context = context_course::instance($course->id);
        $this->userid = $userid;
    }

    /**
     * The course cache, for this user.
     *
     * @return course_modinfo
     */
    public function modinfo(): course_modinfo {
        if ($this->modinfo === null) {
            $this->modinfo = get_fast_modinfo($this->course->id, $this->userid);
        }
        return $this->modinfo;
    }

    /**
     * An activity the user can see (and open), or null.
     *
     * @param int $cmid
     * @return cm_info|null
     */
    public function cm(int $cmid): ?cm_info {
        $cm = $this->modinfo()->cms[$cmid] ?? null;
        return $cm && $cm->uservisible && !$cm->deletioninprogress ? $cm : null;
    }

    /**
     * An activity the user can see, by module and instance id, or null.
     *
     * @param string $modname
     * @param int $instance
     * @return cm_info|null
     */
    public function instance(string $modname, int $instance): ?cm_info {
        $cm = $this->modinfo()->instances[$modname][$instance] ?? null;
        return $cm ? $this->cm((int) $cm->id) : null;
    }

    /**
     * Capability check for the user.
     *
     * @param string $capability
     * @param context|null $context Course context when null.
     * @return bool
     */
    public function can(string $capability, ?context $context = null): bool {
        return has_capability($capability, $context ?? $this->context, $this->userid);
    }

    /**
     * Whether the user teaches or manages the course (sees what learners do). Only narrows the log query: each
     * item still checks its own capability.
     *
     * @return bool
     */
    public function is_staff(): bool {
        return $this->can('moodle/grade:viewall') || $this->can('moodle/course:update');
    }

    /**
     * Whether the user is an admin or faculty of the course by role, whatever other roles are allowed to do: a site
     * admin, or someone with a Manager or Teacher role (Practitioner, Psychologist and Psychiatrist are Teacher roles)
     * in the course, its category or the site.
     *
     * @return bool
     */
    public function is_admin_or_faculty(): bool {
        if ($this->adminorfaculty === null) {
            $this->adminorfaculty = is_siteadmin($this->userid);
            if (!$this->adminorfaculty) {
                $roles = get_all_roles();
                foreach (get_user_roles($this->context, $this->userid) as $assignment) {
                    if (in_array($roles[$assignment->roleid]->archetype ?? '', self::FACULTY_ARCHETYPES, true)) {
                        $this->adminorfaculty = true;
                        break;
                    }
                }
            }
        }
        return $this->adminorfaculty;
    }

    /**
     * The user's groups in the course for an activity's grouping.
     *
     * @param int $groupingid
     * @return int[]
     */
    protected function my_groups(int $groupingid): array {
        if ($this->groups === null) {
            $this->groups = groups_get_user_groups($this->course->id, $this->userid);
        }
        return $this->groups[$groupingid] ?? [];
    }

    /**
     * The people of the course the user may see when its groups are separate.
     *
     * @return array|null User id => true; null: everyone.
     */
    public function visible_members(): ?array {
        if (groups_get_course_groupmode($this->course) != SEPARATEGROUPS || $this->can('moodle/site:accessallgroups')) {
            return null;
        }
        $members = [];
        foreach ($this->my_groups(0) as $groupid) {
            $members += array_fill_keys(array_keys(groups_get_members($groupid, 'u.id')), true);
        }
        return $members;
    }

    /**
     * Whether separate groups hide another user's work in an activity from this user.
     *
     * @param cm_info $cm
     * @param int $otheruserid
     * @return bool True when the user may see it.
     */
    public function sees_user(cm_info $cm, int $otheruserid): bool {
        if (groups_get_activity_groupmode($cm, $this->course) != SEPARATEGROUPS
                || $this->can('moodle/site:accessallgroups', $cm->context)) {
            return true;
        }
        $theirs = groups_get_user_groups($this->course->id, $otheruserid)[$cm->groupingid ?: 0] ?? [];
        return (bool) array_intersect($this->my_groups((int) $cm->groupingid), $theirs);
    }

    /**
     * Whether separate groups hide a forum discussion of a group from this user.
     *
     * @param cm_info $cm
     * @param int $groupid The discussion's group (-1: all participants).
     * @return bool True when the user may see it.
     */
    public function sees_group(cm_info $cm, int $groupid): bool {
        if ($groupid <= 0 || groups_get_activity_groupmode($cm, $this->course) != SEPARATEGROUPS
                || $this->can('moodle/site:accessallgroups', $cm->context)) {
            return true;
        }
        return in_array($groupid, $this->my_groups((int) $cm->groupingid));
    }
}
