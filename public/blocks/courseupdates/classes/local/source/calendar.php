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

use block_courseupdates\local\feed;
use block_courseupdates\local\types;
use block_courseupdates\local\viewer;

/**
 * Updates from the calendar, for those who take part in the activity: an assignment or quiz deadline coming up
 * (it appears DEADLINE_WINDOW before the date and goes once the date has passed) and a quiz that opened.
 *
 * Only the activity's own dates: user and group overrides (events with a priority) are not read, so someone
 * with an extension still sees the original date.
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calendar {

    /** @var int How long before a deadline it shows. */
    const DEADLINE_WINDOW = 7 * DAYSECS;

    /** @var array Module => [event type => [update type, capability]]. */
    const DATES = [
        'assign' => [
            'due' => ['deadline', 'mod/assign:submit'],
        ],
        'quiz' => [
            'close' => ['deadline', 'mod/quiz:attempt'],
            'open' => ['quizopened', 'mod/quiz:attempt'],
        ],
    ];

    /**
     * Items for the user.
     *
     * @param viewer[] $viewers By course id.
     * @param int $since
     * @return array
     */
    public static function collect(array $viewers, int $since): array {
        global $DB;

        $deadlines = types::is_enabled('deadline');
        $openings = types::is_enabled('quizopened');
        if (!$deadlines && !$openings) {
            return [];
        }
        $now = time();
        [$coursesql, $params] = $DB->get_in_or_equal(array_keys($viewers), SQL_PARAMS_NAMED, 'cu');
        [$modsql, $modparams] = $DB->get_in_or_equal(array_keys(self::DATES), SQL_PARAMS_NAMED, 'mo');
        $params += $modparams + ['from' => $since, 'to' => $now + self::DEADLINE_WINDOW];
        $events = $DB->get_records_select('event',
            "courseid $coursesql AND modulename $modsql AND visible = 1 AND priority IS NULL
             AND eventtype IN ('due', 'close', 'open') AND timestart >= :from AND timestart <= :to",
            $params, 'timestart DESC', 'id, courseid, modulename, instance, eventtype, timestart');

        $items = [];
        foreach ($events as $event) {
            [$type, $capability] = self::DATES[$event->modulename][$event->eventtype] ?? [null, null];
            $viewer = $viewers[$event->courseid] ?? null;
            if (!$type || !$viewer || !types::is_enabled($type)) {
                continue;
            }
            $start = (int) $event->timestart;
            // Deadlines: still to come. Openings: already open.
            if (($type === 'deadline' && $start <= $now) || ($type === 'quizopened' && $start > $now)) {
                continue;
            }
            $cm = $viewer->instance($event->modulename, (int) $event->instance);
            if (!$cm || !$viewer->can($capability, $cm->context)) {
                continue;
            }
            $date = userdate($start, get_string('strftimedatetimeshort', 'langconfig'));
            if ($type === 'deadline') {
                $items[] = feed::item('due' . $cm->id, 'deadline', $viewer, max($start - self::DEADLINE_WINDOW, $since),
                    $cm->get_formatted_name(), get_string('desc_due', 'block_courseupdates', $date), $cm->url, 0, $start);
            } else {
                $items[] = feed::item('open' . $cm->id, 'quizopened', $viewer, $start, $cm->get_formatted_name(),
                    get_string('desc_opened', 'block_courseupdates', $date), $cm->url);
            }
        }
        return $items;
    }
}
