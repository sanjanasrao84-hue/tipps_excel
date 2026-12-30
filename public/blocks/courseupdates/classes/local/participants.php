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

use core_user\fields;
use moodle_url;
use renderer_base;

/**
 * What changed lately among the participants of the user's courses, by course: the "New participants" section under
 * Latest updates. Added (from the enrolments), edited (their enrolment or course role was changed) and removed
 * (unenrolled, or their account was deleted), the last two from the standard log. Only here, never in Latest updates.
 *
 * Only for admins and faculty of a course (viewer::is_admin_or_faculty()) who may review its enrolments. Separate
 * groups are respected, and email addresses follow the site's "Show user identity" setting and its capability.
 * It has a setting of its own (block_courseupdates/newparticipants, on unless an admin unticks it), apart from the kinds
 * listed in Latest updates; how far back it looks is the block's "Days to look back".
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class participants {

    /** @var string[] Kinds of change, in the order they are counted. */
    const KINDS = ['added', 'edited', 'removed'];

    /** @var int Log entries read at most, of each group (enrolments, roles), the newest first. */
    const MAX_LOGS = 2000;

    /** @var int Seconds after joining in which a change is part of joining (the role that comes with the enrolment). */
    const JOINING = MINSECS;

    /** @var int People listed per course, at most; the course's Participants page has them all. */
    const PER_COURSE = 50;

    /**
     * Template data.
     *
     * @param renderer_base $output
     * @param int $courseid One course, or 0 for all the user's courses.
     * @param int $max Courses listed, at most (0: all).
     * @return array|null Null when the user is not an admin or faculty of any of the courses, or the site turned it off.
     */
    public static function export(renderer_base $output, int $courseid = 0, int $max = 0): ?array {
        global $USER;

        // Not set yet (false) counts as on.
        if (!isloggedin() || isguestuser() || get_config('block_courseupdates', 'newparticipants') === '0') {
            return null;
        }
        $viewers = [];
        foreach (feed::courses($courseid) as $course) {
            $viewer = new viewer($course, (int) $USER->id);
            if ($viewer->is_admin_or_faculty() && $viewer->can('moodle/course:enrolreview')) {
                $viewers[$course->id] = $viewer;
            }
        }
        if (!$viewers) {
            return null;
        }

        $days = (int) get_config('block_courseupdates', 'days') ?: feed::DEFAULT_DAYS;
        $changes = self::changes($viewers, time() - $days * DAYSECS);
        $total = count($changes);
        if ($max) {
            $changes = array_slice($changes, 0, $max, true);
        }

        $courses = [];
        foreach ($changes as $id => $rows) {
            $courses[] = self::export_course($output, $viewers[$id], $rows);
        }
        return [
            'courses' => $courses,
            'hascourses' => (bool) $courses,
            'days' => $days,
            'viewallurl' => $total > count($courses)
                ? (new moodle_url('/blocks/courseupdates/all.php', [], 'bcu-participants'))->out(false) : '',
        ];
    }

    /**
     * The changes among the participants of the courses since a time.
     *
     * @param viewer[] $viewers By course id.
     * @param int $since
     * @return array Course id => rows ['userid', 'kind', 'time', 'events' => [[event, role id], ...]], the newest first;
     *     the course with the newest change first.
     */
    protected static function changes(array $viewers, int $since): array {
        $changes = [];
        foreach (self::joined($viewers, $since) as $id => $times) {
            foreach ($times as $userid => $time) {
                $changes[$id][] = ['userid' => $userid, 'kind' => 'added', 'time' => $time, 'events' => []];
            }
        }
        foreach (self::logged($viewers, $since) as $id => $rows) {
            $changes[$id] = array_merge($changes[$id] ?? [], $rows);
        }
        foreach ($changes as $id => $rows) {
            // Separate groups: only the people of the user's own groups, as on the Participants page.
            $visible = $viewers[$id]->visible_members();
            if ($visible !== null) {
                $rows = array_filter($rows, fn($row) => isset($visible[$row['userid']]));
            }
            usort($rows, fn($a, $b) => [$b['time'], $b['userid']] <=> [$a['time'], $a['userid']]);
            $changes[$id] = $rows;
        }
        $changes = array_filter($changes);
        uasort($changes, fn($a, $b) => $b[0]['time'] <=> $a[0]['time']);
        return $changes;
    }

    /**
     * People edited in or removed from the courses since a time, from the standard log (nothing without it).
     *
     * @param viewer[] $viewers By course id.
     * @param int $since
     * @return array Course id => rows, as in changes().
     */
    protected static function logged(array $viewers, int $since): array {
        global $DB, $USER;

        $readers = get_log_manager()->get_readers('\core\log\sql_internal_table_reader');
        if (!$reader = reset($readers)) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($viewers), SQL_PARAMS_NAMED, 'crs');
        $params += ['since' => $since, 'me' => $USER->id, 'level' => CONTEXT_COURSE];
        $logs = [];
        // Apart, so that many new roles (each new participant has one) do not push the others out.
        foreach ([['user_enrolment_updated', 'user_enrolment_deleted'], ['role_assigned', 'role_unassigned']] as $names) {
            [$eventsql, $eventparams] = $DB->get_in_or_equal(array_map(fn($name) => '\core\event\\' . $name, $names),
                SQL_PARAMS_NAMED, 'evt');
            $logs += $DB->get_records_sql(
                "SELECT l.id, l.eventname, l.courseid, l.relateduserid, l.objectid, l.timecreated
                   FROM {" . $reader->get_internal_log_table_name() . "} l
                  WHERE l.courseid $insql AND l.anonymous = 0 AND l.timecreated >= :since AND l.eventname $eventsql
                        AND l.contextlevel = :level AND l.relateduserid <> :me
               ORDER BY l.timecreated DESC, l.id DESC", $params + $eventparams, 0, self::MAX_LOGS);
        }
        if (!$logs) {
            return [];
        }
        krsort($logs);

        // Who of them is in the course now, and since when (each enrolment).
        [$usersql, $userparams] = $DB->get_in_or_equal(array_unique(array_column($logs, 'relateduserid')), SQL_PARAMS_NAMED, 'usr');
        $enrolled = [];
        $rows = $DB->get_recordset_sql(
            "SELECT ue.id, e.courseid, ue.userid, ue.timecreated
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid $insql AND ue.userid $usersql",
            array_diff_key($params, ['since' => 0, 'me' => 0, 'level' => 0]) + $userparams);
        foreach ($rows as $row) {
            $enrolled[$row->courseid][$row->userid][] = (int) $row->timecreated;
        }
        $rows->close();

        // One row per person: removed when they are no longer in the course, else edited; the newest time.
        $found = $left = [];
        foreach ($logs as $log) {
            $id = (int) $log->courseid;
            $userid = (int) $log->relateduserid;
            $time = (int) $log->timecreated;
            $event = substr($log->eventname, strlen('\core\event\\'));
            $joined = $enrolled[$id][$userid] ?? null;
            if ($joined === null) {
                // Their enrolment must have ended in the period: a role can also be given and taken without one.
                $left[$id][$userid] = !empty($left[$id][$userid]) || $event === 'user_enrolment_deleted';
            } else if ($event === 'user_enrolment_deleted'
                    || array_filter($joined, fn($start) => $time >= $start && $time - $start <= self::JOINING)
                    || $time < min($joined)) {
                continue;   // Still in the course another way, part of joining, or before they joined (again).
            }
            $found[$id][$userid] ??= ['userid' => $userid, 'kind' => $joined === null ? 'removed' : 'edited',
                'time' => $time, 'events' => []];
            $found[$id][$userid]['events'][] = [$event, (int) $log->objectid];
        }
        foreach ($left as $id => $people) {
            foreach (array_keys(array_filter($people, fn($ended) => !$ended)) as $userid) {
                unset($found[$id][$userid]);
            }
        }
        return array_map('array_values', $found);
    }

    /**
     * Who joined the courses since a time, and when.
     *
     * @param viewer[] $viewers By course id.
     * @param int $since
     * @return array Course id => [user id => time], the newest first.
     */
    protected static function joined(array $viewers, int $since): array {
        global $DB, $USER;

        [$insql, $params] = $DB->get_in_or_equal(array_keys($viewers), SQL_PARAMS_NAMED);
        $now = time();
        $params += ['since' => $since, 'me' => $USER->id, 'active' => ENROL_USER_ACTIVE,
            'enabled' => ENROL_INSTANCE_ENABLED, 'now1' => $now, 'now2' => $now];
        $rows = $DB->get_recordset_sql(
            "SELECT e.courseid, ue.userid, MAX(ue.timecreated) AS timejoined
               FROM {enrol} e
               JOIN {user_enrolments} ue ON ue.enrolid = e.id
               JOIN {user} u ON u.id = ue.userid AND u.deleted = 0 AND u.suspended = 0
              WHERE e.courseid $insql AND e.status = :enabled AND ue.status = :active AND ue.timecreated >= :since
                    AND ue.timestart <= :now1 AND (ue.timeend = 0 OR ue.timeend > :now2) AND ue.userid <> :me
           GROUP BY e.courseid, ue.userid
           ORDER BY timejoined DESC, ue.userid DESC", $params);
        $joined = [];
        foreach ($rows as $row) {
            $joined[(int) $row->courseid][(int) $row->userid] = (int) $row->timejoined;
        }
        $rows->close();

        return $joined;
    }

    /**
     * Template data of a course and the changes among its participants.
     *
     * @param renderer_base $output
     * @param viewer $viewer
     * @param array $changes Rows of changes(), the newest first.
     * @return array
     */
    protected static function export_course(renderer_base $output, viewer $viewer, array $changes): array {
        global $DB;

        $id = (int) $viewer->course->id;
        $context = $viewer->context;
        $listed = array_slice($changes, 0, self::PER_COURSE);
        $userids = array_unique(array_column($listed, 'userid'));

        $selects = fields::for_userpic()->get_sql('', false, '', '', false)->selects;
        $users = $DB->get_records_list('user', 'id', $userids, '', $selects . ', deleted');
        $rolenames = role_fix_names(get_all_roles($context), $context, ROLENAME_ALIAS, true);
        $assignments = get_users_roles($context, $userids, false);
        $showemail = in_array('email', fields::get_identity_fields($context, false));
        // Someone who left is no longer the course's to show: only for those who may see it on the whole site.
        $showleftemail = in_array('email', fields::get_identity_fields(\context_system::instance(), false));
        $seesprofiles = has_capability('moodle/user:viewdetails', \context_system::instance());
        $fullnames = $viewer->can('moodle/site:viewfullnames');

        $people = [];
        foreach ($listed as $change) {
            $user = $users[$change['userid']] ?? null;
            if (!$user) {
                continue;
            }
            $removed = $change['kind'] === 'removed';
            $roles = [];
            if ($removed) {
                // The roles they lost when they left.
                foreach ($change['events'] as [$event, $roleid]) {
                    if ($event === 'role_unassigned') {
                        $roles[$roleid] = $rolenames[$roleid] ?? '';
                    }
                }
            } else {
                foreach ($assignments[$user->id] ?? [] as $assignment) {
                    $roles[$assignment->roleid] = $rolenames[$assignment->roleid] ?? '';
                }
            }
            $url = '';
            if (!$removed) {
                $url = (new moodle_url('/user/view.php', ['id' => $user->id, 'course' => $id]))->out(false);
            } else if (!$user->deleted && $seesprofiles) {
                $url = (new moodle_url('/user/profile.php', ['id' => $user->id]))->out(false);
            }
            $people[] = [
                'number' => count($people) + 1,
                'name' => fullname($user, $fullnames),
                'picture' => $output->user_picture($user, ['size' => 35, 'courseid' => $id, 'link' => false, 'alttext' => false]),
                // A deleted account's email address is replaced by Moodle.
                'email' => !$user->deleted && ($removed ? $showemail && $showleftemail : $showemail) ? $user->email : '',
                'roles' => implode(', ', array_filter($roles)),
                'kind' => $change['kind'],
                'kindlabel' => get_string('participant_' . $change['kind'], 'block_courseupdates'),
                'details' => self::details($change, (bool) $user->deleted, $rolenames),
                'date' => userdate($change['time'], get_string('strftimedatetimeshort', 'langconfig')),
                'isodate' => date('c', $change['time']),
                'url' => $url,
            ];
        }
        $counts = array_count_values(array_column($changes, 'kind'));
        $labels = [];
        foreach (self::KINDS as $kind) {
            if ($count = $counts[$kind] ?? 0) {
                $labels[] = $kind === 'added' && $count === 1 ? get_string('newparticipant', 'block_courseupdates')
                    : get_string($kind === 'added' ? 'newparticipantscount' : "participants_{$kind}", 'block_courseupdates', $count);
            }
        }
        return [
            'id' => \html_writer::random_id('bcuj'),
            'showemail' => $showemail,
            'coursename' => format_string($viewer->course->fullname, true, ['context' => $context]),
            'countlabel' => implode(' · ', $labels),
            'people' => $people,
            'participantsurl' => (new moodle_url('/user/index.php', ['id' => $id]))->out(false),
        ];
    }

    /**
     * What was changed, in words: "Role added: Teacher", "Enrolment changed", "Account deleted".
     *
     * @param array $change A row of changes().
     * @param bool $deleted The account was deleted.
     * @param string[] $rolenames By role id.
     * @return string HTML: role names are formatted.
     */
    protected static function details(array $change, bool $deleted, array $rolenames): string {
        if ($change['kind'] === 'removed') {
            return $deleted ? get_string('participant_accountdeleted', 'block_courseupdates') : '';
        }
        $details = [];
        foreach ($change['events'] as [$event, $roleid]) {
            $details[] = $event === 'user_enrolment_updated' ? get_string('participant_enrolmentchanged', 'block_courseupdates')
                : get_string('participant_' . $event, 'block_courseupdates', $rolenames[$roleid] ?? '?');
        }
        return implode(', ', array_unique($details));
    }
}
