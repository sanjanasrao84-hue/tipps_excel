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

use stdClass;

/**
 * Where an announcement or an update shows: on the Dashboard, on the course page, on the landing page (any of them),
 * ticked in the form it is written with (hook_callbacks) and stored per forum discussion (block_courseupdates_display).
 *
 * Posts without a choice (older ones, or written elsewhere, such as the mobile app) show where they did before there
 * was one. Wherever it shows, a post can always be read in its forum.
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class display {

    /** @var string[] The places; their columns are on<place>. */
    const PLACES = ['dashboard', 'course', 'landing'];

    /** @var string[][] Type (poster::*) => places ticked in a new post. Updates are not made public unasked. */
    const DEFAULTS = [
        poster::ANNOUNCEMENT => ['dashboard', 'course', 'landing'],
        poster::UPDATE => ['dashboard', 'course'],
    ];

    /** @var string Table. */
    const TABLE = 'block_courseupdates_display';

    /** @var int The version that added the table. */
    const SINCE = 2026121801;

    /**
     * Whether the table is there: other components' pages may run before the upgrade did.
     *
     * @return bool
     */
    public static function is_ready(): bool {
        return (int) get_config('block_courseupdates', 'version') >= self::SINCE;
    }

    /**
     * SQL condition (to AND) that leaves out the discussions whose author unticked a place.
     *
     * @param string $field Discussion id in the query, such as "d.id".
     * @param string $place
     * @return string
     */
    public static function sql_not_hidden(string $field, string $place): string {
        if (!self::is_ready() || !in_array($place, self::PLACES)) {
            return '1 = 1';
        }
        return "NOT EXISTS (SELECT 1 FROM {" . self::TABLE . "} bcud WHERE bcud.discussionid = $field AND bcud.on$place = 0)";
    }

    /**
     * What a forum's discussions are.
     *
     * @param int $forumid
     * @return string|null poster::ANNOUNCEMENT, poster::UPDATE, or null: not a forum these choices are for.
     */
    public static function forum_type(int $forumid): ?string {
        global $DB;
        $forum = $DB->get_record_sql(
            "SELECT f.id, f.type, cm.idnumber
               FROM {forum} f
               JOIN {modules} m ON m.name = :forum
               JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = f.id
              WHERE f.id = :id AND f.course <> :site", ['forum' => 'forum', 'id' => $forumid, 'site' => SITEID]);
        if (!$forum) {
            return null;
        }
        if ($forum->type === 'news') {
            return poster::ANNOUNCEMENT;
        }
        return $forum->idnumber === poster::IDNUMBER ? poster::UPDATE : null;
    }

    /**
     * The places stored for a discussion.
     *
     * @param int $discussionid
     * @return string[]|null Null: nothing stored.
     */
    public static function get(int $discussionid): ?array {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['discussionid' => $discussionid]);
        return $record ? self::places($record) : null;
    }

    /**
     * The places of a record.
     *
     * @param stdClass $record
     * @return string[]
     */
    public static function places(stdClass $record): array {
        return array_values(array_filter(self::PLACES, fn($place) => !empty($record->{'on' . $place})));
    }

    /**
     * Stores the places of a discussion.
     *
     * @param int $discussionid
     * @param string[] $places
     * @return void
     */
    public static function save(int $discussionid, array $places): void {
        global $DB;
        $record = (object) ['discussionid' => $discussionid];
        foreach (self::PLACES as $place) {
            $record->{'on' . $place} = (int) in_array($place, $places);
        }
        $id = $DB->get_field(self::TABLE, 'id', ['discussionid' => $discussionid]);
        if ($id) {
            $record->id = $id;
            $DB->update_record(self::TABLE, $record);
        } else {
            $DB->insert_record(self::TABLE, $record);
        }
    }

    /**
     * The places ticked in the submitted form.
     *
     * @return string[]|null Null when the form did not have the checkboxes.
     */
    public static function submitted(): ?array {
        if (!optional_param('bcu_display', 0, PARAM_BOOL)) {
            return null;
        }
        return array_values(array_intersect(self::PLACES, optional_param_array('bcu_places', [], PARAM_ALPHA)));
    }
}
