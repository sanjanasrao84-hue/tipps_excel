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

namespace block_courseupdates\local\source;

use block_courseupdates\local\display;
use block_courseupdates\local\feed;
use block_courseupdates\local\poster;
use block_courseupdates\local\types;
use block_courseupdates\local\viewer;
use core\event\base as event;
use moodle_url;

/**
 * Updates from the site log, read through the log manager's SQL reader (logstore_standard by default), so no
 * log table is queried directly. One indexed query (course, time) for all the user's courses; then each event
 * becomes an item only if this user may see it.
 *
 * Without an SQL log reader (log store turned off) this source gives nothing; the calendar source still works.
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class logstore {

    /** @var int Events read at most (newest first); items are filtered from these. */
    const CANDIDATES = 600;

    /** @var array Event => the update types it can give. */
    const EVENTS = [
        '\core\event\course_module_created' => ['newactivity', 'newresource'],
        '\core\event\course_module_updated' => ['contentupdated'],
        '\mod_forum\event\discussion_created' => ['announcement', 'courseupdate', 'forumpost'],
        '\mod_forum\event\post_created' => ['forumpost'],
        '\core\event\user_graded' => ['gradeposted'],
        '\mod_assign\event\assessable_submitted' => ['submission'],
        '\mod_quiz\event\attempt_submitted' => ['quizattempt'],
        '\core\event\user_enrolment_created' => ['enrolment'],
        '\core\event\course_updated' => ['coursechanged'],
        '\core\event\course_section_updated' => ['coursechanged'],
    ];

    /** @var string[] Events only staff can get updates from (see viewer::is_staff()). */
    const STAFF_EVENTS = [
        '\mod_assign\event\assessable_submitted',
        '\mod_quiz\event\attempt_submitted',
        '\core\event\user_enrolment_created',
        '\core\event\course_updated',
        '\core\event\course_section_updated',
    ];

    /** @var string[] Modules that are not "updates" (text on the course page, containers). */
    const SKIP_MODULES = ['label', 'subsection', 'qbank'];

    /**
     * Items for the user.
     *
     * @param viewer[] $viewers By course id.
     * @param int $since
     * @param string $place dashboard, course or all (feed::fetch()).
     * @param bool $onecourse Updates of one course only.
     * @return array
     */
    public static function collect(array $viewers, int $since, string $place = 'dashboard', bool $onecourse = false): array {
        $events = self::read($viewers, $since);
        if (!$events) {
            return [];
        }
        $forum = self::load_forum_data($events);
        $grades = self::load_grade_data($events);
        // Activities added in the period: their "added" item wins over their "updated" ones.
        $created = [];
        foreach ($events as $event) {
            if ($event->eventname === '\core\event\course_module_created') {
                $created[$event->objectid] = true;
            }
        }

        $items = [];
        foreach ($events as $event) {
            $viewer = $viewers[$event->courseid] ?? null;
            if (!$viewer) {
                continue;
            }
            $item = null;
            switch ($event->eventname) {
                case '\core\event\course_module_created':
                case '\core\event\course_module_updated':
                    $item = self::module_item($event, $viewer, $created);
                    break;
                case '\mod_forum\event\discussion_created':
                case '\mod_forum\event\post_created':
                    $item = self::forum_item($event, $viewer, $forum);
                    break;
                case '\core\event\user_graded':
                    $item = self::grade_item($event, $viewer, $grades);
                    break;
                case '\mod_assign\event\assessable_submitted':
                    $item = self::work_item($event, $viewer, 'assign', 'mod/assign:grade', 'submission',
                        (int) $event->userid, new moodle_url('/mod/assign/view.php',
                        ['id' => $event->contextinstanceid, 'action' => 'grader', 'userid' => $event->userid]));
                    break;
                case '\mod_quiz\event\attempt_submitted':
                    $item = self::work_item($event, $viewer, 'quiz', 'mod/quiz:viewreports', 'quizattempt',
                        (int) $event->relateduserid, new moodle_url('/mod/quiz/review.php', ['attempt' => $event->objectid]));
                    break;
                case '\core\event\user_enrolment_created':
                    $item = self::enrolment_item($event, $viewer);
                    break;
                case '\core\event\course_updated':
                case '\core\event\course_section_updated':
                    $item = self::course_item($event, $viewer);
                    break;
            }
            if ($item && self::shows($item, $place, $onecourse)) {
                unset($item['places']);
                $items[] = $item;
            }
        }
        return $items;
    }

    /**
     * Whether an item is listed: its kind is shown on this site and, for an announcement or update whose author chose
     * where it shows, it is for this place.
     *
     * @param array $item With 'places' when the author chose.
     * @param string $place
     * @param bool $onecourse
     * @return bool
     */
    protected static function shows(array $item, string $place, bool $onecourse): bool {
        $enabled = types::is_enabled($item['type']);
        if (!isset($item['places'])) {
            return $enabled;
        }
        $ondashboard = $place !== 'course' && in_array('dashboard', $item['places']);
        $oncourse = $place !== 'dashboard' && in_array('course', $item['places']);
        if ($item['type'] === 'announcement') {
            // On the course page also when the site does not list this kind (the default, as the Dashboard has a section
            // of its own for announcements): it was ticked.
            return ($oncourse && $onecourse) || ($enabled && ($ondashboard || $oncourse));
        }
        return $enabled && ($ondashboard || $oncourse);
    }

    /**
     * The candidate events, newest first.
     *
     * @param viewer[] $viewers
     * @param int $since
     * @return event[]
     */
    protected static function read(array $viewers, int $since): array {
        global $DB, $USER;

        $readers = get_log_manager()->get_readers('\core\log\sql_reader');
        $reader = $readers['logstore_standard'] ?? reset($readers);
        if (!$reader) {
            return [];
        }

        $enabled = array_flip(types::enabled());
        $eventnames = [];
        foreach (self::EVENTS as $name => $gives) {
            if (array_intersect_key(array_flip($gives), $enabled)) {
                $eventnames[] = $name;
            }
        }
        if (!$eventnames) {
            return [];
        }

        $staffcourses = [];
        foreach ($viewers as $courseid => $viewer) {
            if ($viewer->is_staff()) {
                $staffcourses[] = $courseid;
            }
        }

        [$coursesql, $params] = $DB->get_in_or_equal(array_keys($viewers), SQL_PARAMS_NAMED, 'cu');
        [$eventsql, $eventparams] = $DB->get_in_or_equal($eventnames, SQL_PARAMS_NAMED, 'ev');
        $params += $eventparams;
        $where = "courseid $coursesql AND anonymous = 0 AND timecreated >= :since AND eventname $eventsql";
        $params['since'] = $since;

        // Not the user's own actions, except the grades they received and the announcements and updates they wrote (so
        // that they see them posted); other people's grades never.
        $ownupdates = '';
        $forums = $DB->get_fieldset_sql(
            "SELECT cm.id
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = :forum
               JOIN {forum} f ON f.id = cm.instance
              WHERE cm.course $coursesql AND (f.type = :news OR cm.idnumber = :updatesforum)",
            array_diff_key($params, $eventparams, ['since' => 0])
                + ['forum' => 'forum', 'news' => 'news', 'updatesforum' => poster::IDNUMBER]);
        if ($forums) {
            [$forumsql, $forumparams] = $DB->get_in_or_equal($forums, SQL_PARAMS_NAMED, 'uf');
            $ownupdates = " OR (eventname = :ownupdate AND contextlevel = :modulelevel AND contextinstanceid $forumsql)";
            $params += $forumparams + ['ownupdate' => '\mod_forum\event\discussion_created',
                'modulelevel' => CONTEXT_MODULE];
        }
        $where .= " AND ((eventname = :graded AND relateduserid = :me1) OR (eventname <> :graded2 AND userid <> :me2)
                         $ownupdates)";
        $params += ['graded' => '\core\event\user_graded', 'graded2' => '\core\event\user_graded',
            'me1' => $USER->id, 'me2' => $USER->id];

        // What learners do only in the courses the user teaches or manages.
        $staffevents = array_values(array_intersect(self::STAFF_EVENTS, $eventnames));
        if ($staffevents) {
            [$staffsql, $staffparams] = $DB->get_in_or_equal($staffevents, SQL_PARAMS_NAMED, 'se', false);
            $params += $staffparams;
            if ($staffcourses) {
                [$staffcoursesql, $staffcourseparams] = $DB->get_in_or_equal($staffcourses, SQL_PARAMS_NAMED, 'sc');
                $params += $staffcourseparams;
                $where .= " AND (eventname $staffsql OR courseid $staffcoursesql)";
            } else {
                $where .= " AND eventname $staffsql";
            }
        }

        return array_values($reader->get_events_select($where, $params, 'timecreated DESC, id DESC', 0, self::CANDIDATES));
    }

    /**
     * Activity added or changed.
     *
     * @param event $event
     * @param viewer $viewer
     * @param array $created Ids of the activities added in the period.
     * @return array|null
     */
    protected static function module_item(event $event, viewer $viewer, array $created): ?array {
        $cm = $viewer->cm((int) $event->objectid);
        // The Updates forum itself is no update: what is posted in it is.
        if (!$cm || in_array($cm->modname, self::SKIP_MODULES) || $cm->idnumber === poster::IDNUMBER) {
            return null;
        }
        $isnew = $event->eventname === '\core\event\course_module_created';
        if (!$isnew && isset($created[$cm->id])) {
            return null;
        }
        if ($isnew) {
            $archetype = plugin_supports('mod', $cm->modname, FEATURE_MOD_ARCHETYPE, MOD_ARCHETYPE_OTHER);
            $type = $archetype == MOD_ARCHETYPE_RESOURCE ? 'newresource' : 'newactivity';
        } else {
            $type = 'contentupdated';
        }
        $a = (object) [
            'module' => get_string('modulename', $cm->modname),
            'section' => get_section_name($viewer->course, $cm->sectionnum),
        ];
        return feed::item('cm' . $cm->id, $type, $viewer, (int) $event->timecreated, $cm->get_formatted_name(),
            get_string($isnew ? 'desc_added' : 'desc_updated', 'block_courseupdates', $a), $cm->url,
            (int) $event->userid);
    }

    /**
     * Forum discussions and replies the user can read (mod_forum's rules: forum visible, mod/forum:viewdiscussion,
     * separate groups, timed posts, private replies).
     *
     * @param event $event
     * @param viewer $viewer
     * @param array $data From load_forum_data().
     * @return array|null
     */
    protected static function forum_item(event $event, viewer $viewer, array $data): ?array {
        global $CFG;

        $isdiscussion = $event->eventname === '\mod_forum\event\discussion_created';
        $discussion = $isdiscussion ? ($data['discussions'][$event->objectid] ?? null)
            : ($data['discussions'][$event->other['discussionid'] ?? 0] ?? null);
        $post = $isdiscussion ? ($data['posts'][$discussion->firstpost ?? 0] ?? null) : ($data['posts'][$event->objectid] ?? null);
        $cm = $viewer->cm((int) $event->contextinstanceid);
        if (!$discussion || !$post || !$cm || !empty($post->deleted)) {
            return null;
        }
        $context = $cm->context;
        if (!$viewer->can('mod/forum:viewdiscussion', $context) || !$viewer->sees_group($cm, (int) $discussion->groupid)) {
            return null;
        }
        $now = time();
        if (!empty($CFG->forum_enabletimedposts) && $discussion->userid != $viewer->userid
                && ($discussion->timestart > $now || ($discussion->timeend && $discussion->timeend < $now))
                && !$viewer->can('mod/forum:viewhiddentimedposts', $context)) {
            return null;
        }
        if (!empty($post->privatereplyto) && $post->privatereplyto != $viewer->userid
                && !$viewer->can('mod/forum:readprivatereplies', $context)) {
            return null;
        }

        $forumtype = $data['forums'][$discussion->forum]->type ?? '';
        $type = 'forumpost';
        if ($isdiscussion && $forumtype === 'news') {
            $type = 'announcement';
        } else if ($isdiscussion && $cm->idnumber === poster::IDNUMBER) {
            $type = 'courseupdate';
        }
        $url = new moodle_url('/mod/forum/discuss.php', ['d' => $discussion->id]);
        if (!$isdiscussion) {
            $url->set_anchor('p' . $post->id);
        }
        $sorttime = max((int) $event->timecreated, (int) $discussion->timestart);
        $item = feed::item('post' . $post->id, $type, $viewer, $sorttime,
            format_string($discussion->name, true, ['context' => $context]),
            s(feed::excerpt((string) $post->message, (int) $post->messageformat, $context)), $url, (int) $event->userid);
        if ($type !== 'forumpost' && isset($data['display'][$discussion->id])) {
            $item['places'] = display::places($data['display'][$discussion->id]);
        }
        return $item;
    }

    /**
     * A grade the user received, unless it or its item is hidden from them.
     *
     * @param event $event
     * @param viewer $viewer
     * @param array $data From load_grade_data().
     * @return array|null
     */
    protected static function grade_item(event $event, viewer $viewer, array $data): ?array {
        if ($event->relateduserid != $viewer->userid || !$viewer->can('moodle/grade:view')) {
            return null;
        }
        $grade = $data[$event->objectid] ?? null;
        if (!$grade || $grade->finalgrade === null) {
            return null;
        }
        $item = $grade->grade_item;
        if (($grade->is_hidden() || $item->is_hidden()) && !$viewer->can('moodle/grade:viewhidden')) {
            return null;
        }
        $url = new moodle_url('/grade/report/user/index.php', ['id' => $viewer->course->id]);
        $title = $item->get_name(); // Formatted, escaped.
        if ($item->itemtype === 'mod') {
            $cm = $viewer->instance($item->itemmodule, (int) $item->iteminstance);
            if (!$cm) {
                return null;
            }
            $url = $cm->url ?? $url;
        } else if ($item->itemtype === 'course') {
            $title = get_string('coursetotal', 'grades');
        }
        return feed::item('grade' . $item->id, 'gradeposted', $viewer, (int) $event->timecreated, $title,
            get_string('desc_graded', 'block_courseupdates', s(grade_format_gradevalue($grade->finalgrade, $item))),
            $url, (int) $event->userid);
    }

    /**
     * A learner's submission or quiz attempt, for those who grade it, within their groups.
     *
     * @param event $event
     * @param viewer $viewer
     * @param string $modname
     * @param string $capability
     * @param string $type
     * @param int $learnerid
     * @param moodle_url $url
     * @return array|null
     */
    protected static function work_item(event $event, viewer $viewer, string $modname, string $capability, string $type,
            int $learnerid, moodle_url $url): ?array {
        $cm = $viewer->cm((int) $event->contextinstanceid);
        if (!$cm || $cm->modname !== $modname || !$viewer->can($capability, $cm->context)
                || !$learnerid || !$viewer->sees_user($cm, $learnerid)) {
            return null;
        }
        return feed::item($type . $cm->id . '_' . $learnerid, $type, $viewer, (int) $event->timecreated,
            $cm->get_formatted_name(), get_string('desc_' . $type, 'block_courseupdates'), $url, $learnerid);
    }

    /**
     * Someone joined the course, for those who may review enrolments.
     *
     * @param event $event
     * @param viewer $viewer
     * @return array|null
     */
    protected static function enrolment_item(event $event, viewer $viewer): ?array {
        $userid = (int) $event->relateduserid;
        if (!$userid || $userid == $viewer->userid || !$viewer->can('moodle/course:enrolreview')) {
            return null;
        }
        return feed::item('enrol' . $userid, 'enrolment', $viewer, (int) $event->timecreated,
            get_string('title_enrolment', 'block_courseupdates'), get_string('desc_enrolment', 'block_courseupdates'),
            new moodle_url('/user/index.php', ['id' => $viewer->course->id]), $userid);
    }

    /**
     * Course settings or a section changed, for those who may edit the course.
     *
     * @param event $event
     * @param viewer $viewer
     * @return array|null
     */
    protected static function course_item(event $event, viewer $viewer): ?array {
        if (!$viewer->can('moodle/course:update')) {
            return null;
        }
        if ($event->eventname === '\core\event\course_updated') {
            return feed::item('course', 'coursechanged', $viewer, (int) $event->timecreated,
                get_string('title_coursesettings', 'block_courseupdates'), get_string('desc_coursesettings', 'block_courseupdates'),
                new moodle_url('/course/edit.php', ['id' => $viewer->course->id]), (int) $event->userid);
        }
        $sectionnum = (int) ($event->other['sectionnum'] ?? 0);
        $section = $viewer->modinfo()->get_section_info($sectionnum);
        if (!$section) {
            return null;
        }
        return feed::item('section' . $section->id, 'coursechanged', $viewer, (int) $event->timecreated,
            get_section_name($viewer->course, $section), get_string('desc_section', 'block_courseupdates'),
            new moodle_url('/course/section.php', ['id' => $section->id]), (int) $event->userid);
    }

    /**
     * The forums, discussions and posts the forum events refer to, and where they show, in four queries.
     *
     * @param event[] $events
     * @return array ['forums' => by id, 'discussions' => by id, 'posts' => by id, 'display' => by discussion id]
     */
    protected static function load_forum_data(array $events): array {
        global $DB;

        $discussionids = [];
        $postids = [];
        foreach ($events as $event) {
            if ($event->eventname === '\mod_forum\event\discussion_created') {
                $discussionids[] = (int) $event->objectid;
            } else if ($event->eventname === '\mod_forum\event\post_created') {
                $postids[] = (int) $event->objectid;
                $discussionids[] = (int) ($event->other['discussionid'] ?? 0);
            }
        }
        $data = ['forums' => [], 'discussions' => [], 'posts' => [], 'display' => []];
        $discussionids = array_unique(array_filter($discussionids));
        if (!$discussionids) {
            return $data;
        }
        $data['discussions'] = $DB->get_records_list('forum_discussions', 'id', $discussionids, '',
            'id, forum, name, firstpost, userid, groupid, timestart, timeend');
        foreach ($data['discussions'] as $discussion) {
            $postids[] = (int) $discussion->firstpost;
        }
        $postids = array_unique(array_filter($postids));
        if ($postids) {
            $data['posts'] = $DB->get_records_list('forum_posts', 'id', $postids, '',
                'id, discussion, message, messageformat, privatereplyto, deleted');
        }
        $forumids = array_unique(array_column($data['discussions'], 'forum'));
        if ($forumids) {
            $data['forums'] = $DB->get_records_list('forum', 'id', $forumids, '', 'id, type');
        }
        if (display::is_ready()) {
            $data['display'] = $DB->get_records_list(display::TABLE, 'discussionid', $discussionids, '',
                'discussionid, ondashboard, oncourse, onlanding');
        }
        return $data;
    }

    /**
     * The grades the grade events refer to, with their grade items, in two queries.
     *
     * @param event[] $events
     * @return \grade_grade[] By grade id.
     */
    protected static function load_grade_data(array $events): array {
        global $CFG, $DB;

        $gradeids = [];
        foreach ($events as $event) {
            if ($event->eventname === '\core\event\user_graded') {
                $gradeids[] = (int) $event->objectid;
            }
        }
        if (!$gradeids) {
            return [];
        }
        require_once($CFG->libdir . '/gradelib.php');
        $records = $DB->get_records_list('grade_grades', 'id', array_unique($gradeids));
        $itemids = array_unique(array_column($records, 'itemid'));
        $items = [];
        foreach ($itemids ? $DB->get_records_list('grade_items', 'id', $itemids) : [] as $record) {
            $items[$record->id] = new \grade_item($record, false);
        }
        $grades = [];
        foreach ($records as $record) {
            if (!isset($items[$record->itemid])) {
                continue;
            }
            $grade = new \grade_grade($record, false);
            $grade->grade_item = $items[$record->itemid];
            $grades[$record->id] = $grade;
        }
        return $grades;
    }
}
