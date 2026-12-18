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

namespace block_courseupdates;

use block_courseupdates\local\display;

/**
 * Keeps where announcements and updates show (local\display) in step with their forum discussions.
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {

    /**
     * A discussion was added, or a post changed: stores the places ticked in the form (mod/forum/post.php has checked
     * the session key and that the user may write the post).
     *
     * @param \core\event\base $event discussion_created or post_updated
     * @return void
     */
    public static function saved(\core\event\base $event): void {
        global $DB;

        if (!display::is_ready() || !display::forum_type((int) ($event->other['forumid'] ?? 0))) {
            return;
        }
        $places = display::submitted();
        if ($places !== null) {
            if ($event instanceof \mod_forum\event\discussion_created) {
                display::save((int) $event->objectid, $places);
            } else if ($DB->record_exists('forum_discussions',
                    ['id' => $event->other['discussionid'], 'firstpost' => $event->objectid])) {
                display::save((int) $event->other['discussionid'], $places);
            }
        }
        // Posted now: shown now, not when the cached lists expire.
        \cache::make('block_courseupdates', 'feed')->purge();
    }

    /**
     * A discussion was deleted.
     *
     * @param \mod_forum\event\discussion_deleted $event
     * @return void
     */
    public static function deleted(\mod_forum\event\discussion_deleted $event): void {
        global $DB;
        if (display::is_ready()) {
            $DB->delete_records(display::TABLE, ['discussionid' => $event->objectid]);
        }
    }

    /**
     * A forum or a course was deleted, with its discussions.
     *
     * @param \core\event\base $event
     * @return void
     */
    public static function cleanup(\core\event\base $event): void {
        global $DB;
        if (!display::is_ready() || ($event instanceof \core\event\course_module_deleted
                && ($event->other['modulename'] ?? '') !== 'forum')) {
            return;
        }
        $DB->delete_records_select(display::TABLE, 'discussionid NOT IN (SELECT id FROM {forum_discussions})');
    }
}
