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

use theme_eadtraining\local\home_feed;
use theme_eadtraining\local\important;

/**
 * Course updates and system updates are for administrators and people in a course only.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_eadtraining\local\home_feed
 * @covers     \theme_eadtraining\local\important
 */
final class home_feed_test extends \advanced_testcase {

    public function test_who_gets_updates(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertTrue(home_feed::sees_updates());

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        foreach (['blog', 'news', 'update'] as $kind) {
            $DB->insert_record(important::TABLE, (object) ['userid' => $user->id, 'itemkey' => $kind, 'kind' => $kind,
                'typelabel' => $kind, 'title' => $kind, 'url' => '/', 'timecreated' => time()]);
        }
        // In no course yet.
        $this->assertTrue(home_feed::sees_updates());
        $this->assertCount(3, important::cards());

        // In Feeds only.
        $feeds = $this->getDataGenerator()->create_course(['idnumber' => \local_editorial\system_updates::FEEDS_IDNUMBER]);
        $this->getDataGenerator()->enrol_user($user->id, $feeds->id);
        $this->assertFalse(home_feed::sees_updates());
        $this->assertEquals(['blog'], array_column(important::cards(), 'key'));

        $this->getDataGenerator()->enrol_user($user->id, $this->getDataGenerator()->create_course()->id);
        $this->assertTrue(home_feed::sees_updates());
        $this->assertCount(3, important::cards());
    }
}
