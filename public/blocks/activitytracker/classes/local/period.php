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
 * The periods the stats cover, in the user's timezone: today, this week (Monday to Sunday) and this month.
 *
 * @package    block_activitytracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class period {

    /** @var int Now. */
    public int $now;

    /** @var int Midnight today. */
    public int $today;

    /** @var int Midnight on Monday of this week. */
    public int $weekstart;

    /** @var int Midnight on the first day of this month. */
    public int $monthstart;

    /** @var int Start of the earliest of this week and this month: the logs read for the personal stats. */
    public int $since;

    /** @var int[] Midnight of each day of this week, Monday first (7). */
    public array $weekdays = [];

    /** @var int The timezone's current offset from UTC, in seconds (for day numbers counted in SQL). */
    public int $offset;

    /** @var \DateTimeZone */
    protected \DateTimeZone $tz;

    /** @var \DateTime Reused to format timestamps. */
    protected \DateTime $formatter;

    /**
     * Constructor.
     *
     * @param \DateTimeZone $tz The user's timezone.
     * @param int|null $now Now (tests).
     */
    public function __construct(\DateTimeZone $tz, ?int $now = null) {
        $this->tz = $tz;
        $this->now = $now ?? time();
        $date = (new \DateTime('@' . $this->now))->setTimezone($tz);
        $this->offset = $tz->getOffset($date);
        $this->today = (clone $date)->setTime(0, 0)->getTimestamp();
        $this->monthstart = (clone $date)->modify('first day of this month')->setTime(0, 0)->getTimestamp();
        // ISO weekday: 1 is Monday. Stepped by calendar days, so a DST change keeps each day starting at midnight.
        $monday = (clone $date)->setTime(0, 0)->modify('-' . ((int) $date->format('N') - 1) . ' days');
        for ($i = 0; $i < 7; $i++) {
            $this->weekdays[] = (clone $monday)->modify("+$i days")->getTimestamp();
        }
        $this->weekstart = $this->weekdays[0];
        $this->since = min($this->weekstart, $this->monthstart);
        $this->formatter = new \DateTime('now', $tz);
    }

    /**
     * The day a time falls on, as Y-m-d in the user's timezone.
     *
     * @param int $time
     * @return string
     */
    public function day(int $time): string {
        return $this->formatter->setTimestamp($time)->format('Y-m-d');
    }

    /**
     * The ISO weekday (1 Monday ... 7 Sunday) a time falls on, in the user's timezone.
     *
     * @param int $time
     * @return int
     */
    public function weekday(int $time): int {
        return (int) $this->formatter->setTimestamp($time)->format('N');
    }

    /**
     * Which day of this week a time falls on: 0 (Monday) to 6 (Sunday), or null before this week.
     *
     * @param int $time
     * @return int|null
     */
    public function weekindex(int $time): ?int {
        if ($time < $this->weekstart) {
            return null;
        }
        for ($i = 6; $i > 0; $i--) {
            if ($time >= $this->weekdays[$i]) {
                return $i;
            }
        }
        return 0;
    }

    /**
     * Day number (days since 1 January 1970 in the user's timezone, at its current offset) of a time: the same
     * number as FLOOR((timecreated + offset) / 86400) in SQL.
     *
     * @param int $time
     * @return int
     */
    public function daynumber(int $time): int {
        return intdiv($time + $this->offset, DAYSECS);
    }
}
