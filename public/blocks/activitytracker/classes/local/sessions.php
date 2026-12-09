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

/**
 * Time spent, estimated from the times of a user's log entries.
 *
 * The entries are grouped into sessions: a new session starts after more than GAP seconds without an entry. Within
 * a session, the time up to the next entry is credited to the entry before it (so to its course, activity and day).
 * The last entry of a session gets TAIL seconds, the time spent reading the last page opened. A session of one page
 * view so counts one minute.
 *
 * @package    block_activitytracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sessions {

    /** @var int Inactivity, in seconds, after which a new session starts. */
    const GAP = 30 * MINSECS;

    /** @var int Seconds credited to the last entry of a session. */
    const TAIL = MINSECS;

    /**
     * The seconds credited to each entry.
     *
     * @param int[] $times Times of the entries, oldest first.
     * @param int $gap
     * @param int $tail
     * @return int[] Seconds for each entry, in the same order.
     */
    public static function credit(array $times, int $gap = self::GAP, int $tail = self::TAIL): array {
        $times = array_values($times);
        $seconds = [];
        $count = count($times);
        for ($i = 0; $i < $count; $i++) {
            $diff = $i + 1 < $count ? $times[$i + 1] - $times[$i] : null;
            $seconds[] = $diff !== null && $diff <= $gap ? max(0, $diff) : $tail;
        }
        return $seconds;
    }

    /**
     * Seconds as "2 h 15 min", "45 min" or "< 1 min".
     *
     * @param int $seconds
     * @return string
     */
    public static function format(int $seconds): string {
        if ($seconds <= 0) {
            return get_string('durationm', 'block_activitytracker', 0);
        }
        if ($seconds < MINSECS) {
            return get_string('durationlessthanmin', 'block_activitytracker');
        }
        $minutes = (int) round($seconds / MINSECS);
        $hours = intdiv($minutes, 60);
        $minutes %= 60;
        if (!$hours) {
            return get_string('durationm', 'block_activitytracker', $minutes);
        }
        return $minutes ? get_string('durationhm', 'block_activitytracker', ['h' => $hours, 'm' => $minutes])
            : get_string('durationh', 'block_activitytracker', $hours);
    }
}
