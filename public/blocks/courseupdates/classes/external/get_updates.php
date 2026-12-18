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

namespace block_courseupdates\external;

use block_courseupdates\local\feed;
use context_course;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Web service: a page of the logged-in user's course updates, newest first.
 *
 * There is no user id parameter: it is always the session user. validate_context() requires a login (and, for a
 * course, access to it); feed::courses() then keeps only courses the user is enrolled in or may edit.
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_updates extends external_api {

    /** @var int Largest page. */
    const MAX_LIMIT = 50;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Only this course (0: all the user\'s courses)', VALUE_DEFAULT, 0),
            'limit' => new external_value(PARAM_INT, 'How many (1-' . self::MAX_LIMIT . ')', VALUE_DEFAULT, 10),
            'offset' => new external_value(PARAM_INT, 'How many to skip', VALUE_DEFAULT, 0),
            'mixed' => new external_value(PARAM_BOOL, 'Short list: different kinds of update first', VALUE_DEFAULT, false),
            'seen' => new external_value(PARAM_INT,
                'Updates after this time are unread (-1: after the user\'s last visit to each course)', VALUE_DEFAULT, -1),
            'place' => new external_value(PARAM_ALPHA, 'Where they show: dashboard, course (its page) or all',
                VALUE_DEFAULT, 'dashboard'),
        ]);
    }

    /**
     * A page of updates.
     *
     * @param int $courseid
     * @param int $limit
     * @param int $offset
     * @param bool $mixed
     * @param int $seen
     * @param string $place
     * @return array
     */
    public static function execute(int $courseid = 0, int $limit = 10, int $offset = 0, bool $mixed = false,
            int $seen = -1, string $place = 'dashboard'): array {
        $params = self::validate_parameters(self::execute_parameters(),
            ['courseid' => $courseid, 'limit' => $limit, 'offset' => $offset, 'mixed' => $mixed, 'seen' => $seen,
                'place' => $place]);
        if (!in_array($params['place'], ['dashboard', 'course', 'all'])) {
            throw new \invalid_parameter_exception('Unknown place');
        }
        $courseid = $params['courseid'];
        self::validate_context($courseid ? context_course::instance($courseid) : context_system::instance());

        $limit = max(1, min(self::MAX_LIMIT, $params['limit']));
        $offset = max(0, $params['offset']);
        $result = feed::fetch($courseid, $limit, $offset, $params['mixed'],
            $params['seen'] >= 0 ? $params['seen'] : null, $params['place']);
        return [
            'items' => $result['items'],
            'total' => $result['total'],
            'hasmore' => $offset + count($result['items']) < $result['total'],
            'courses' => $result['courses'],
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'items' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Unique key'),
                'type' => new external_value(PARAM_ALPHA, 'Update type'),
                'typelabel' => new external_value(PARAM_TEXT, 'Update type, in words'),
                'icon' => new external_value(PARAM_ALPHANUMEXT, 'Font Awesome icon'),
                'title' => new external_value(PARAM_RAW, 'Title (formatted HTML)'),
                'description' => new external_value(PARAM_RAW, 'Short description (escaped HTML)'),
                'url' => new external_value(PARAM_URL, 'Link to the activity, post or page'),
                'courseid' => new external_value(PARAM_INT, 'Course id'),
                'coursename' => new external_value(PARAM_RAW, 'Course name (formatted HTML)'),
                'courseurl' => new external_value(PARAM_URL, 'Course URL'),
                'actorid' => new external_value(PARAM_INT, 'Who did it (0: nobody)'),
                'actorname' => new external_value(PARAM_TEXT, 'Their name'),
                'hasactor' => new external_value(PARAM_BOOL, 'Whether there is a name'),
                'time' => new external_value(PARAM_INT, 'Time shown (a due date for deadlines)'),
                'sorttime' => new external_value(PARAM_INT, 'When it happened'),
                'date' => new external_value(PARAM_TEXT, 'Time shown, in the user\'s format'),
                'isodate' => new external_value(PARAM_RAW, 'Time shown, ISO 8601'),
                'relative' => new external_value(PARAM_TEXT, '"2 hours ago" / "in 3 days"'),
                'isnew' => new external_value(PARAM_BOOL, 'Happened in the last 24 hours'),
                'unread' => new external_value(PARAM_BOOL, 'Happened after the user last opened the course'),
            ])),
            'total' => new external_value(PARAM_INT, 'Number of updates'),
            'hasmore' => new external_value(PARAM_BOOL, 'More after this page'),
            'courses' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Course id'),
                'name' => new external_value(PARAM_RAW, 'Course name (formatted HTML)'),
            ]), 'Courses that have updates (for the course filter)'),
        ]);
    }
}
