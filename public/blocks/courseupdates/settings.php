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

/**
 * Site settings.
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configmulticheckbox('block_courseupdates/types',
        get_string('settypes', 'block_courseupdates'), get_string('settypes_desc', 'block_courseupdates'),
        array_fill_keys(\block_courseupdates\local\types::defaults(), 1),
        \block_courseupdates\local\types::choices()));
    $settings->add(new admin_setting_configcheckbox('block_courseupdates/newparticipants',
        get_string('setnewparticipants', 'block_courseupdates'), get_string('setnewparticipants_desc', 'block_courseupdates'), 1));
    $settings->add(new admin_setting_configtext('block_courseupdates/days',
        get_string('setdays', 'block_courseupdates'), get_string('setdays_desc', 'block_courseupdates'),
        \block_courseupdates\local\feed::DEFAULT_DAYS, PARAM_INT));
    $settings->add(new admin_setting_configtext('block_courseupdates/maxcourses',
        get_string('setmaxcourses', 'block_courseupdates'), get_string('setmaxcourses_desc', 'block_courseupdates'),
        \block_courseupdates\local\feed::DEFAULT_MAXCOURSES, PARAM_INT));
    $settings->add(new admin_setting_configcheckbox('block_courseupdates/coursepagetop',
        get_string('setcoursepagetop', 'block_courseupdates'), get_string('setcoursepagetop_desc', 'block_courseupdates'), 1));
    $settings->add(new admin_setting_configselect('block_courseupdates/courseitems',
        get_string('setcourseitems', 'block_courseupdates'), '', 5,
        array_combine([3, 5, 10], [3, 5, 10])));
}
