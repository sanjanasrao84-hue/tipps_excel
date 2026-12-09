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

namespace block_course_announcements\external;

use block_course_announcements\local\announcements;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Web service: the announcements of the courses the logged-in user is linked to, newest first.
 *
 * The user is the session user: there is no user id parameter. validate_context() requires a login, so
 * anonymous requests fail with require_login_exception.
 *
 * @package    block_course_announcements
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_announcements extends external_api {

    /** @var int Default page size. */
    const DEFAULT_LIMIT = 10;

    /** @var int Largest page size. */
    const MAX_LIMIT = 50;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'limit' => new external_value(PARAM_INT, 'How many announcements to return (1-' . self::MAX_LIMIT . ')',
                VALUE_DEFAULT, self::DEFAULT_LIMIT),
            'offset' => new external_value(PARAM_INT, 'How many announcements to skip', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Returns a page of announcements.
     *
     * @param int $limit
     * @param int $offset
     * @return array
     */
    public static function execute(int $limit = self::DEFAULT_LIMIT, int $offset = 0): array {
        ['limit' => $limit, 'offset' => $offset] = self::validate_parameters(self::execute_parameters(),
            ['limit' => $limit, 'offset' => $offset]);
        self::validate_context(context_system::instance());

        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $offset = max(0, $offset);
        $result = announcements::fetch($limit, $offset);
        return [
            'announcements' => $result['items'],
            'total' => $result['total'],
            'hasmore' => $offset + count($result['items']) < $result['total'],
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'announcements' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Discussion id'),
                'title' => new external_value(PARAM_TEXT, 'Title'),
                'message' => new external_value(PARAM_RAW, 'Message, formatted HTML'),
                'excerpt' => new external_value(PARAM_TEXT, 'Plain text preview of the message'),
                'courseid' => new external_value(PARAM_INT, 'Course id'),
                'coursename' => new external_value(PARAM_TEXT, 'Course name'),
                'courseurl' => new external_value(PARAM_URL, 'Course URL'),
                'author' => new external_value(PARAM_TEXT, 'Author full name'),
                'timecreated' => new external_value(PARAM_INT, 'When it was posted (or its start time if timed)'),
                'date' => new external_value(PARAM_TEXT, 'Date in the user\'s format'),
                'isodate' => new external_value(PARAM_RAW, 'Date in ISO 8601'),
                'url' => new external_value(PARAM_URL, 'Full announcement URL'),
                'pinned' => new external_value(PARAM_BOOL, 'Pinned'),
                'isnew' => new external_value(PARAM_BOOL, 'Posted in the last 48 hours'),
                'unread' => new external_value(PARAM_BOOL, 'Not opened yet (forum read tracking)'),
                'issite' => new external_value(PARAM_BOOL, 'A site announcement (front page), not a course one'),
            ])),
            'total' => new external_value(PARAM_INT, 'Number of announcements the user can see'),
            'hasmore' => new external_value(PARAM_BOOL, 'More after this page'),
        ]);
    }
}
