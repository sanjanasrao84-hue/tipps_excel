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

namespace theme_eadtraining;

use theme_eadtraining\local\landing_plans;

/**
 * Which plans the landing page of the TIPPS sites shows.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_eadtraining\local\landing_plans
 */
final class landing_plans_test extends \basic_testcase {

    public function test_pick(): void {
        // Roles: 1 practitioner, 2 psychologist, 5 student, 6 PG.
        $given = [10 => [6, 2], 11 => [1, 2], 12 => [2, 1], 20 => [5], 21 => [2, 1], 22 => [1, 6], 23 => [6, 2], 30 => [5]];
        // The Feeds plan before one without a course; for each role the first plan without the other role.
        $this->assertSame([0 => 30, 1 => 22, 2 => 10], landing_plans::pick($given, [20 => 1, 30 => 0], [1, 2]));
        // Without a channel; plans that give both roles are not used twice.
        $this->assertSame([1 => 11, 2 => 12], landing_plans::pick([11 => [1, 2], 12 => [2, 1]], [], [1, 2]));
        // A plan for one role alone comes before one that also gives another.
        $this->assertSame([1 => 8, 2 => 9], landing_plans::pick([7 => [1, 6], 8 => [1], 9 => [2]], [], [1, 2]));
        // A role without a plan: nothing is picked, all plans show.
        $this->assertSame([], landing_plans::pick([11 => [1, 5], 30 => [5]], [30 => 0], [1, 2]));
    }
}
