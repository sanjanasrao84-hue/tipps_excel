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
 * Tests of the time spent estimate and the periods.
 *
 * @package    block_activitytracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_activitytracker\local\sessions
 * @covers     \block_activitytracker\local\period
 */
final class sessions_test extends \basic_testcase {

    /**
     * Gaps up to 30 minutes count in full; a longer gap ends the session and its last entry gets one minute.
     */
    public function test_credit(): void {
        $times = [0, 600, 1200, 1200 + 31 * MINSECS, 1200 + 31 * MINSECS + 120];
        $this->assertSame([600, 600, MINSECS, 120, MINSECS], sessions::credit($times));
        $this->assertSame(1200 + MINSECS + 120 + MINSECS, array_sum(sessions::credit($times)));
    }

    /**
     * One entry is a one-minute session; none is nothing.
     */
    public function test_credit_edges(): void {
        $this->assertSame([MINSECS], sessions::credit([1000]));
        $this->assertSame([], sessions::credit([]));
        // A gap of exactly 30 minutes still belongs to the session.
        $this->assertSame([30 * MINSECS, MINSECS], sessions::credit([0, 30 * MINSECS]));
    }

    /**
     * Durations in words.
     */
    public function test_format(): void {
        $this->assertSame('0 min', sessions::format(0));
        $this->assertSame('< 1 min', sessions::format(20));
        $this->assertSame('45 min', sessions::format(45 * MINSECS));
        $this->assertSame('2 h', sessions::format(2 * HOURSECS));
        $this->assertSame('2 h 15 min', sessions::format(2 * HOURSECS + 15 * MINSECS));
    }

    /**
     * The week runs Monday to Sunday in the user's timezone, and the month starts on the 1st.
     */
    public function test_period(): void {
        $tz = new \DateTimeZone('Asia/Kolkata');
        // Wednesday 9 December 2026, 10:00 in Kolkata.
        $now = (new \DateTime('2026-12-09 10:00', $tz))->getTimestamp();
        $period = new period($tz, $now);

        $this->assertSame((new \DateTime('2026-12-07 00:00', $tz))->getTimestamp(), $period->weekstart);
        $this->assertSame((new \DateTime('2026-12-01 00:00', $tz))->getTimestamp(), $period->monthstart);
        $this->assertSame((new \DateTime('2026-12-09 00:00', $tz))->getTimestamp(), $period->today);
        $this->assertSame($period->monthstart, $period->since);
        $this->assertCount(7, $period->weekdays);
        $this->assertSame(2, $period->weekindex($now));
        $this->assertNull($period->weekindex($period->weekstart - 1));
        $this->assertSame(6, $period->weekindex($period->weekdays[6] + 3600));
        $this->assertSame(3, $period->weekday($now));
        $this->assertSame('2026-12-09', $period->day($now));
        // Day numbers match FLOOR((time + offset) / 86400) and change at local midnight.
        $this->assertSame($period->daynumber($period->today), $period->daynumber($period->today + DAYSECS - 1));
        $this->assertSame($period->daynumber($period->today) + 1, $period->daynumber($period->today + DAYSECS));
    }

    /**
     * Early in a month that starts mid-week, the logs read start on Monday of the previous month.
     */
    public function test_period_week_before_month(): void {
        $tz = new \DateTimeZone('Europe/London');
        // Thursday 3 December 2026.
        $period = new period($tz, (new \DateTime('2026-12-03 12:00', $tz))->getTimestamp());
        $this->assertSame((new \DateTime('2026-11-30 00:00', $tz))->getTimestamp(), $period->weekstart);
        $this->assertSame($period->weekstart, $period->since);
    }
}
