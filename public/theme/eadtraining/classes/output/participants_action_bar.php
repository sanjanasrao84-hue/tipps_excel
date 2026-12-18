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

namespace theme_eadtraining\output;

/**
 * The dropdown of the Participants page of a course, with other names for two of its pages: the list of the enrolled users
 * is called "Enrolment methods", and the page that sets the methods up "Manage enrolment methods".
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class participants_action_bar extends \core\output\participants_action_bar {

    #[\Override]
    protected function get_content_for_select(): array {
        $names = [
            '/user/index.php' => get_string('participants_enrolledusers', 'theme_eadtraining'),
            '/enrol/instances.php' => get_string('participants_methods', 'theme_eadtraining'),
        ];
        $content = parent::get_content_for_select();
        foreach ($content as &$groups) {
            foreach ($groups as &$items) {
                if (!is_array($items)) {
                    continue;
                }
                foreach ($items as $url => &$name) {
                    foreach ($names as $path => $newname) {
                        if (is_string($name) && str_contains($url, $path)) {
                            $name = $newname;
                        }
                    }
                }
                unset($name);
            }
            unset($items);
        }
        unset($groups);
        return $content;
    }
}
