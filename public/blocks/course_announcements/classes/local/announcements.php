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

namespace block_course_announcements\local;

use context_helper;
use context_module;
use moodle_url;

/**
 * Announcements (posts of the "news" forums) of the courses the current user is linked to.
 *
 * Which courses: the ones the user is enrolled in; for someone who teaches, only the courses they teach (with
 * theme_eadtraining installed, see its local\teaching); site admins get every course.
 * Inside those courses the forum rules of mod_forum apply, as in forum_get_discussions(): the forum must be
 * visible to the user (hidden, availability), they need mod/forum:viewdiscussion, separate groups hide the
 * discussions of other groups (unless moodle/site:accessallgroups), and timed posts are hidden outside their
 * dates (unless mod/forum:viewhiddentimedposts or the user wrote them).
 *
 * The user is always the session user ($USER): nothing here takes a user id.
 *
 * Queries: the enrolled courses, the news forums, then one query for the page and one for the total. Forum
 * visibility and groups come from the course and group caches (get_fast_modinfo, groups_get_user_groups).
 *
 * @package    block_course_announcements
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class announcements {

    /** @var int Length of the message preview, in characters. */
    const EXCERPT_LENGTH = 220;

    /** @var int Announcements younger than this (seconds) are flagged as new. */
    const NEW_PERIOD = 2 * DAYSECS;

    /**
     * Newest announcements first.
     *
     * @param int $limit How many to return; 0 for all.
     * @param int $offset How many to skip.
     * @return array ['items' => template data per announcement, 'total' => int]
     */
    public static function fetch(int $limit = 10, int $offset = 0): array {
        global $DB;

        $empty = ['items' => [], 'total' => 0];
        if (!isloggedin() || isguestuser()) {
            return $empty;
        }
        $filter = self::access_filter();
        if (!$filter) {
            return $empty;
        }
        [$where, $params] = $filter;
        // Not the ones written for other places only (block_courseupdates, "Where should this show?").
        $display = '\block_courseupdates\local\display';
        if (class_exists($display)) {
            $where = "($where) AND " . $display::sql_not_hidden('d.id', 'dashboard');
        }

        $ctxfields = context_helper::get_preload_record_columns_sql('ctx');
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        // When the discussion is timed, it is announced at its start time.
        $sorttime = "CASE WHEN d.timestart > p.created THEN d.timestart ELSE p.created END";
        $from = "FROM {forum_discussions} d
                 JOIN {forum} f ON f.id = d.forum
                 JOIN {forum_posts} p ON p.id = d.firstpost
                 JOIN {user} u ON u.id = p.userid
                 JOIN {course} c ON c.id = f.course
                 JOIN {course_modules} cm ON cm.instance = f.id AND cm.module = :forummodule
                 JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :ctxlevel
                WHERE $where";
        $params['forummodule'] = $DB->get_field('modules', 'id', ['name' => 'forum'], MUST_EXIST);
        $params['ctxlevel'] = CONTEXT_MODULE;

        $total = $DB->count_records_sql("SELECT COUNT(1) $from", $params);
        if (!$total) {
            return $empty;
        }
        $rows = $DB->get_records_sql(
            "SELECT d.id AS discussionid, d.name, d.pinned, d.timestart, p.id AS postid, p.message, p.messageformat,
                    p.created, p.modified, p.userid, u.deleted AS userdeleted, $namefields, c.id AS courseid,
                    c.fullname AS coursename, f.id AS forumid, $sorttime AS sorttime, $ctxfields
               $from
           ORDER BY sorttime DESC, d.id DESC",
            $params, $offset, $limit);

        $unread = self::unread_posts($rows);
        $items = [];
        foreach ($rows as $row) {
            $cmid = (int) $row->ctxinstance;
            context_helper::preload_from_record($row); // Removes the ctx* fields from $row.
            $items[] = self::export($row, $cmid, isset($unread[$row->postid]));
        }
        return ['items' => $items, 'total' => $total];
    }

    /**
     * Which of the announcements are unread: the user has not opened them yet. Opened means a "discussion viewed"
     * entry of theirs in the standard log (whatever their forum tracking preference: with tracking off, which is
     * Moodle's default, mod_forum records no reads) or a forum read record (forum read tracking). Their own posts,
     * and posts older than the site's "Read tracking: days old" setting (as in mod_forum), count as read.
     * At most two queries, whatever the number of announcements.
     *
     * @param \stdClass[] $rows The page of announcements (before context_helper::preload_from_record()).
     * @return array Post id => true for the unread ones.
     */
    private static function unread_posts(array $rows): array {
        global $CFG, $DB, $USER;

        if (!$rows || !isloggedin() || isguestuser()) {
            return [];
        }
        $cutoff = time() - ((int) ($CFG->forum_oldpostdays ?? 14)) * DAYSECS;
        $candidates = []; // Discussion id => post id.
        $cmids = [];
        foreach ($rows as $row) {
            if ((int) $row->userid !== (int) $USER->id && (int) $row->modified >= $cutoff) {
                $candidates[(int) $row->discussionid] = (int) $row->postid;
                $cmids[(int) $row->ctxinstance] = true;
            }
        }
        if (!$candidates) {
            return [];
        }

        // Opened, by the log (the user-module index: userid, contextlevel, contextinstanceid, crud).
        $stores = explode(',', (string) get_config('tool_log', 'enabled_stores'));
        if (in_array('logstore_standard', $stores)) {
            [$cmsql, $params] = $DB->get_in_or_equal(array_keys($cmids), SQL_PARAMS_NAMED, 'lc');
            [$dsql, $dparams] = $DB->get_in_or_equal(array_keys($candidates), SQL_PARAMS_NAMED, 'ld');
            $viewed = $DB->get_fieldset_sql(
                "SELECT DISTINCT objectid
                   FROM {logstore_standard_log}
                  WHERE userid = :userid AND contextlevel = :ctxlevel AND contextinstanceid $cmsql AND crud = 'r'
                        AND eventname = :eventname AND objectid $dsql",
                $params + $dparams + ['userid' => $USER->id, 'ctxlevel' => CONTEXT_MODULE,
                    'eventname' => '\mod_forum\event\discussion_viewed']);
            $candidates = array_diff_key($candidates, array_flip(array_map('intval', $viewed)));
        }
        if (!$candidates) {
            return [];
        }

        // Opened, by forum read tracking (when the user has it on).
        [$insql, $params] = $DB->get_in_or_equal(array_values($candidates), SQL_PARAMS_NAMED, 'rp');
        $read = $DB->get_fieldset_select('forum_read', 'postid', "userid = :userid AND postid $insql",
            $params + ['userid' => $USER->id]);
        return array_flip(array_diff(array_values($candidates), array_map('intval', $read)));
    }

    /**
     * SQL condition on d (forum_discussions) for what the user may see, or null when they may see nothing.
     *
     * @return array|null [sql, params]
     */
    private static function access_filter(): ?array {
        global $CFG, $DB, $USER;

        $now = (int) (floor(time() / 60) * 60);
        $timed = !empty($CFG->forum_enabletimedposts);

        if (is_siteadmin()) {
            // Admins: every course and the site announcements, every group, every timed post.
            return ["f.type = 'news'", []];
        }

        $courses = enrol_get_my_courses(['id']);
        unset($courses[SITEID]);
        // Someone who teaches sees the announcements of the courses they teach only, like the rest of their
        // Dashboard (theme_eadtraining\local\teaching, when that theme is installed).
        $teaching = '\theme_eadtraining\local\teaching';
        if (class_exists($teaching) && ($taught = $teaching::course_ids((int) $USER->id))) {
            $courses = array_intersect_key($courses, array_flip($taught));
        }
        // Plus the site announcements (the front page's news forum), unless their only course is Feeds (system updates
        // of local_editorial, when installed): the checks below (visibility, mod/forum:viewdiscussion in that forum) apply
        // to it as to any course's.
        $courseids = array_keys($courses);
        $system = '\\local_editorial\\system_updates';
        if (!class_exists($system) || $system::can_see()) {
            $courseids[] = SITEID;
        }
        if (!$courseids) {
            return null;
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $forums = $DB->get_records_select('forum', "type = 'news' AND course $insql", $params, '', 'id, course');

        $open = [];          // Forums where the user sees every discussion.
        $bygroup = [];       // Forum id => groups whose discussions the user sees (separate groups).
        $alltimed = [];      // Forums where the user also sees timed posts outside their dates.
        foreach ($forums as $forum) {
            $cm = get_fast_modinfo($forum->course)->instances['forum'][$forum->id] ?? null;
            if (!$cm || !$cm->uservisible) {
                continue;
            }
            $context = context_module::instance($cm->id);
            if (!has_capability('mod/forum:viewdiscussion', $context)) {
                continue;
            }
            if ($timed && has_capability('mod/forum:viewhiddentimedposts', $context)) {
                $alltimed[] = $forum->id;
            }
            if (groups_get_activity_groupmode($cm) == SEPARATEGROUPS
                    && !has_capability('moodle/site:accessallgroups', $context)) {
                $usergroups = groups_get_user_groups($forum->course, $USER->id);
                $bygroup[$forum->id] = $usergroups[$cm->groupingid ?: 0] ?? [];
            } else {
                $open[] = $forum->id;
            }
        }
        if (!$open && !$bygroup) {
            return null;
        }

        $or = [];
        $params = [];
        if ($open) {
            [$insql, $inparams] = $DB->get_in_or_equal($open, SQL_PARAMS_NAMED, 'open');
            $or[] = "d.forum $insql";
            $params += $inparams;
        }
        foreach ($bygroup as $forumid => $groupids) {
            // Discussions for all participants (groupid -1) plus the ones of the user's groups.
            [$gsql, $gparams] = $DB->get_in_or_equal(array_merge([-1], array_values($groupids)), SQL_PARAMS_NAMED, 'grp');
            $or[] = "(d.forum = :gforum{$forumid} AND d.groupid $gsql)";
            $params += $gparams + ["gforum{$forumid}" => $forumid];
        }
        $where = '(' . implode(' OR ', $or) . ')';

        if ($timed) {
            $timedsql = "(d.userid = :me OR (d.timestart <= :now1 AND (d.timeend = 0 OR d.timeend > :now2)))";
            $params += ['me' => $USER->id, 'now1' => $now, 'now2' => $now];
            if ($alltimed) {
                [$tsql, $tparams] = $DB->get_in_or_equal($alltimed, SQL_PARAMS_NAMED, 'alltimed');
                $timedsql = "(d.forum $tsql OR $timedsql)";
                $params += $tparams;
            }
            $where .= " AND $timedsql";
        }
        return [$where, $params];
    }

    /**
     * Template and web service data for one announcement.
     *
     * @param \stdClass $row
     * @param int $cmid Course module of the forum.
     * @param bool $unread Not opened yet (forum read tracking).
     * @return array
     */
    private static function export(\stdClass $row, int $cmid, bool $unread): array {
        global $CFG;
        // file_rewrite_pluginfile_urls(): not loaded on every page ("View all" crashed without it).
        require_once($CFG->libdir . '/filelib.php');
        $context = context_module::instance($cmid);
        $message = file_rewrite_pluginfile_urls($row->message, 'pluginfile.php', $context->id, 'mod_forum', 'post', $row->postid);
        $message = format_text($message, $row->messageformat, ['context' => $context]);
        $text = trim(preg_replace('/\s+/u', ' ', html_to_text($message, 0, false)));
        $time = (int) $row->sorttime;

        $user = (object) ['id' => $row->userid];
        foreach (\core_user\fields::get_name_fields() as $field) {
            $user->$field = $row->$field ?? '';
        }
        // SITEID is a string with MySQL.
        $issite = (int) $row->courseid === (int) SITEID;
        return [
            'id' => (int) $row->discussionid,
            'title' => format_string($row->name, true, ['context' => $context]),
            'message' => $message,
            'excerpt' => shorten_text($text, self::EXCERPT_LENGTH),
            'courseid' => (int) $row->courseid,
            // Site announcements are labelled as such, and link to the front page.
            'issite' => $issite,
            'coursename' => $issite ? get_string('siteannouncement', 'block_course_announcements')
                : format_string($row->coursename, true, ['context' => $context]),
            'courseurl' => $issite ? (new moodle_url('/', ['redirect' => 0]))->out(false)
                : (new moodle_url('/course/view.php', ['id' => $row->courseid]))->out(false),
            'author' => $row->userdeleted ? get_string('deleteduser', 'mod_forum') : fullname($user),
            'timecreated' => $time,
            'date' => userdate($time, get_string('strftimedatetimeshort', 'core_langconfig')),
            'isodate' => date('c', $time),
            'url' => (new moodle_url('/mod/forum/discuss.php', ['d' => $row->discussionid]))->out(false),
            'pinned' => !empty($row->pinned),
            'isnew' => $time > time() - self::NEW_PERIOD,
            'unread' => $unread,
        ];
    }
}
