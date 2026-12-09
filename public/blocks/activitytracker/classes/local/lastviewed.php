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

use moodle_url;

/**
 * What a user last viewed in each of some courses: the section, and the activity in it, with links to both.
 *
 * Activities come from block_recentlyaccesseditems (the newest one the user can still open); sections opened on
 * their own page from the \core\event\section_viewed log entries. Whichever is newer wins: an activity shows with its
 * section, a section alone when it was opened after the last activity. theme_eadtraining shows it under each course
 * in "Courses you teach".
 *
 * @package    block_activitytracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lastviewed {

    /**
     * The last viewed section and activity per course.
     *
     * @param int $userid
     * @param int[] $courseids
     * @return array Course id => [sectionname, sectionurl, hasactivity, name, url, iconurl, modname, time, date]; courses
     *     with nothing viewed are left out.
     */
    public static function for_courses(int $userid, array $courseids): array {
        global $CFG;

        if (!$courseids) {
            return [];
        }
        require_once($CFG->dirroot . '/course/lib.php');
        $activities = self::last_activities($userid, $courseids);
        $sections = self::last_sections($userid, $courseids);

        $result = [];
        foreach ($courseids as $courseid) {
            $activity = $activities[$courseid] ?? null;
            $section = $sections[$courseid] ?? null;
            try {
                $modinfo = get_fast_modinfo($courseid, $userid);
            } catch (\moodle_exception $e) {
                continue;
            }
            if ($activity && (!$section || $activity['time'] >= $section['time'])) {
                $cm = $activity['cm'];
                $sectioninfo = $modinfo->get_section_info($cm->sectionnum);
                $result[$courseid] = self::section($modinfo, $sectioninfo) + [
                    'hasactivity' => true,
                    'name' => $cm->get_formatted_name(),
                    'url' => $cm->url->out(false),
                    'iconurl' => $cm->get_icon_url()->out(false),
                    'modname' => (string) ($cm->get_module_type_name() ?? get_string('modulename', $cm->modname)),
                ] + self::when($activity['time']);
            } else if ($section) {
                $sectioninfo = $modinfo->get_section_info_by_id($section['sectionid']);
                if (!$sectioninfo || !$sectioninfo->uservisible) {
                    continue;
                }
                $result[$courseid] = self::section($modinfo, $sectioninfo) + [
                    'hasactivity' => false,
                    'name' => '',
                    'url' => '',
                    'iconurl' => '',
                    'modname' => '',
                ] + self::when($section['time']);
            }
        }
        return $result;
    }

    /**
     * The newest activity per course that the user can still open.
     *
     * @param int $userid
     * @param int[] $courseids
     * @return array Course id => [cm, time].
     */
    protected static function last_activities(int $userid, array $courseids): array {
        global $DB;

        if (!$DB->get_manager()->table_exists('block_recentlyaccesseditems')) {
            return [];
        }
        [$coursesql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'crs');
        $params['userid'] = $userid;
        $rs = $DB->get_recordset_select('block_recentlyaccesseditems', "userid = :userid AND courseid $coursesql",
            $params, 'timeaccess DESC, id DESC', 'id, courseid, cmid, timeaccess');
        $found = [];
        foreach ($rs as $record) {
            if (isset($found[$record->courseid])) {
                continue;
            }
            try {
                $cm = get_fast_modinfo($record->courseid, $userid)->get_cm($record->cmid);
            } catch (\moodle_exception $e) {
                continue; // Deleted since.
            }
            if ($cm->uservisible && $cm->url) {
                $found[$record->courseid] = ['cm' => $cm, 'time' => (int) $record->timeaccess];
                if (count($found) === count($courseids)) {
                    break;
                }
            }
        }
        $rs->close();
        return $found;
    }

    /**
     * The newest section opened on its own page, per course.
     *
     * @param int $userid
     * @param int[] $courseids
     * @return array Course id => [sectionid, time].
     */
    protected static function last_sections(int $userid, array $courseids): array {
        global $DB;

        [$coursesql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'crs');
        $params += [
            'userid' => $userid,
            'level' => CONTEXT_COURSE,
            'eventname' => '\\core\\event\\section_viewed',
        ];
        $rs = $DB->get_recordset_sql(
            "SELECT l.id, l.courseid, l.objectid, l.timecreated
               FROM {logstore_standard_log} l
              WHERE l.userid = :userid AND l.contextlevel = :level AND l.eventname = :eventname
                    AND l.courseid $coursesql AND l.realuserid IS NULL
           ORDER BY l.timecreated DESC, l.id DESC", $params);
        $found = [];
        foreach ($rs as $record) {
            if (!isset($found[$record->courseid])) {
                $found[$record->courseid] = ['sectionid' => (int) $record->objectid, 'time' => (int) $record->timecreated];
                if (count($found) === count($courseids)) {
                    break;
                }
            }
        }
        $rs->close();
        return $found;
    }

    /**
     * Section name and link.
     *
     * @param \course_modinfo $modinfo
     * @param \section_info $section
     * @return array
     */
    protected static function section(\course_modinfo $modinfo, \section_info $section): array {
        return [
            'sectionname' => get_section_name($modinfo->get_course(), $section),
            'sectionurl' => (new moodle_url('/course/section.php', ['id' => $section->id]))->out(false),
        ];
    }

    /**
     * When, in the user's format.
     *
     * @param int $time
     * @return array
     */
    protected static function when(int $time): array {
        return [
            'time' => $time,
            'date' => userdate($time, get_string('strftimedatetimeshort', 'langconfig')),
        ];
    }
}
