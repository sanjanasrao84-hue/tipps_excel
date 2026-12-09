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

namespace block_activitytracker\external;

use block_activitytracker\local\tracker;
use context_course;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Web service: the logged-in user's activity stats, as JSON.
 *
 * There is no user id parameter: it is always the session user. validate_context() requires a login (and, for a
 * course, access to it); local\scope then limits each view to the courses the user is enrolled in, teaches or
 * manages.
 *
 * @package    block_activitytracker
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_stats extends external_api {

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Only this course (0: all the user\'s courses)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * The stats.
     *
     * @param int $courseid
     * @return array
     */
    public static function execute(int $courseid = 0): array {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $courseid = $params['courseid'] == SITEID ? 0 : $params['courseid'];
        self::validate_context($courseid ? context_course::instance($courseid) : context_system::instance());
        return tracker::get($courseid);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'courseid' => new external_value(PARAM_INT, 'The course, or 0 for all the user\'s courses'),
            'incourse' => new external_value(PARAM_BOOL, 'Whether it is one course'),
            'hasany' => new external_value(PARAM_BOOL, 'Whether there is any view to show'),
            'tabs' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHA, 'View: learner, teacher or overview'),
                'label' => new external_value(PARAM_TEXT, 'Tab label'),
                'active' => new external_value(PARAM_BOOL, 'Shown first'),
            ])),
            'showtabs' => new external_value(PARAM_BOOL, 'More than one view'),
            'generated' => new external_value(PARAM_INT, 'When the stats were computed'),
            'browseurl' => new external_value(PARAM_URL, 'Course catalogue'),
            'canbrowse' => new external_value(PARAM_BOOL, 'Whether to offer the catalogue in the empty state'),
            'learner' => self::learner_structure(),
            'teacher' => self::teacher_structure(),
            'overview' => self::overview_structure(),
        ]);
    }

    /**
     * "My activity".
     *
     * @return external_single_structure
     */
    protected static function learner_structure(): external_single_structure {
        $item = [
            'isactivity' => new external_value(PARAM_BOOL, 'An activity (else a course)'),
            'name' => new external_value(PARAM_RAW, 'Name (formatted HTML)'),
            'modname' => new external_value(PARAM_TEXT, 'Activity type, or "Course"'),
            'iconurl' => new external_value(PARAM_RAW, 'Activity icon URL (activities)'),
            'image' => new external_value(PARAM_RAW, 'Course image URL or data URI (courses)'),
            'coursename' => new external_value(PARAM_RAW, 'Course name (formatted HTML)'),
            'url' => new external_value(PARAM_URL, 'Link'),
            'isodate' => new external_value(PARAM_RAW, 'Last opened, ISO 8601'),
            'date' => new external_value(PARAM_TEXT, 'Last opened, in the user\'s format'),
        ];
        $top = new external_multiple_structure(new external_single_structure([
            'rank' => new external_value(PARAM_INT, 'Rank'),
            'name' => new external_value(PARAM_RAW, 'Course or activity name (formatted HTML)'),
            'url' => new external_value(PARAM_RAW, 'Link'),
            'seconds' => new external_value(PARAM_INT, 'Time spent this month'),
            'timetext' => new external_value(PARAM_TEXT, 'Time spent this month, in words'),
            'actions' => new external_value(PARAM_INT, 'Actions this month'),
            'hasprogress' => new external_value(PARAM_BOOL, 'Whether course progress is tracked'),
            'progress' => new external_value(PARAM_INT, 'Course progress, percent'),
            'done' => new external_value(PARAM_BOOL, 'Activity completed'),
            'iconurl' => new external_value(PARAM_RAW, 'Activity icon URL'),
        ]));
        return new external_single_structure([
            'active' => new external_value(PARAM_BOOL, 'Shown first'),
            'continues' => new external_multiple_structure(new external_single_structure($item + [
                'fresh' => new external_value(PARAM_BOOL, 'Course not opened yet: start it'),
                'hasprogress' => new external_value(PARAM_BOOL, 'Whether course progress is tracked'),
                'progress' => new external_value(PARAM_INT, 'Course progress, percent'),
            ]), 'Continue where you left off: one per course'),
            'hascontinues' => new external_value(PARAM_BOOL, 'Any course to continue'),
            'recent' => new external_multiple_structure(new external_single_structure($item)),
            'hasrecent' => new external_value(PARAM_BOOL, 'Anything opened'),
            'stats' => new external_single_structure([
                'weektime' => new external_value(PARAM_TEXT, 'Time spent this week, in words'),
                'weekseconds' => new external_value(PARAM_INT, 'Time spent this week'),
                'completed' => new external_value(PARAM_INT, 'Activities completed'),
                'completedweek' => new external_value(PARAM_INT, 'Activities completed this week'),
                'streak' => new external_value(PARAM_INT, 'Current streak, days'),
                'beststreak' => new external_value(PARAM_INT, 'Best streak, days'),
                'streakactive' => new external_value(PARAM_BOOL, 'Active today'),
            ]),
            'week' => new external_single_structure([
                'chart' => new external_value(PARAM_RAW, 'core\chart_bar, as JSON'),
                'total' => new external_value(PARAM_TEXT, 'Total this week, in words'),
                'hasdata' => new external_value(PARAM_BOOL, 'Any time this week'),
                'days' => new external_multiple_structure(new external_single_structure([
                    'label' => new external_value(PARAM_TEXT, 'Weekday'),
                    'text' => new external_value(PARAM_TEXT, 'Time, in words'),
                    'istoday' => new external_value(PARAM_BOOL, 'Today'),
                ])),
            ]),
            'top' => new external_single_structure([
                'isactivities' => new external_value(PARAM_BOOL, 'Activities of one course (else courses)'),
                'bytime' => $top,
                'byactions' => $top,
                'hastop' => new external_value(PARAM_BOOL, 'Any'),
            ]),
            'recap' => new external_single_structure([
                'month' => new external_value(PARAM_TEXT, 'Month and year'),
                'timetext' => new external_value(PARAM_TEXT, 'Time spent this month, in words'),
                'hours' => new external_value(PARAM_TEXT, 'Hours this month, one decimal'),
                'activedays' => new external_value(PARAM_INT, 'Days with activity this month'),
                'completed' => new external_value(PARAM_INT, 'Activities completed this month'),
                'coursescompleted' => new external_value(PARAM_INT, 'Courses completed this month'),
                'hastop' => new external_value(PARAM_BOOL, 'Whether there is a top course'),
                'topname' => new external_value(PARAM_RAW, 'Top course or activity (formatted HTML)'),
                'toptime' => new external_value(PARAM_TEXT, 'Its time, in words'),
                'isactivities' => new external_value(PARAM_BOOL, 'Activities of one course (else courses)'),
                'top' => new external_multiple_structure(new external_single_structure([
                    'rank' => new external_value(PARAM_INT, 'Rank'),
                    'name' => new external_value(PARAM_RAW, 'Name (formatted HTML)'),
                    'timetext' => new external_value(PARAM_TEXT, 'Time, in words'),
                ])),
                'streak' => new external_value(PARAM_INT, 'Current streak, days'),
                'beststreak' => new external_value(PARAM_INT, 'Best streak, days'),
                'hasbusiest' => new external_value(PARAM_BOOL, 'Whether there is a busiest weekday'),
                'busiestday' => new external_value(PARAM_TEXT, 'Weekday with the most time this month'),
                'hasactivity' => new external_value(PARAM_BOOL, 'Any activity this month'),
            ]),
        ], 'My activity', VALUE_OPTIONAL);
    }

    /**
     * "My students".
     *
     * @return external_single_structure
     */
    protected static function teacher_structure(): external_single_structure {
        return new external_single_structure([
            'active' => new external_value(PARAM_BOOL, 'Shown first'),
            'courses' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Course name (formatted HTML)'),
                'url' => new external_value(PARAM_URL, 'Course'),
                'participantsurl' => new external_value(PARAM_URL, 'Participants page'),
                'progressurl' => new external_value(PARAM_RAW, 'Activity completion report'),
                'hasprogressurl' => new external_value(PARAM_BOOL, 'Whether the report is available'),
                'students' => new external_value(PARAM_INT, 'Students'),
                'active' => new external_value(PARAM_INT, 'Students active this week'),
                'inactive' => new external_value(PARAM_INT, 'Students without activity for INACTIVE_DAYS days'),
                'completions' => new external_value(PARAM_INT, 'Activities completed by students this week'),
                'coursecompleted' => new external_value(PARAM_INT, 'Students who completed the course'),
                'activepercent' => new external_value(PARAM_INT, 'Share of students active this week'),
            ])),
            'hascourses' => new external_value(PARAM_BOOL, 'Any'),
            'totals' => new external_single_structure([
                'students' => new external_value(PARAM_INT, 'Students'),
                'active' => new external_value(PARAM_INT, 'Active this week'),
                'inactive' => new external_value(PARAM_INT, 'Inactive'),
                'completions' => new external_value(PARAM_INT, 'Activities completed this week'),
                'activepercent' => new external_value(PARAM_INT, 'Share active this week'),
            ]),
            'inactivedays' => new external_value(PARAM_INT, 'Days without activity that count as inactive'),
        ], 'My students', VALUE_OPTIONAL);
    }

    /**
     * "Overview".
     *
     * @return external_single_structure
     */
    protected static function overview_structure(): external_single_structure {
        return new external_single_structure([
            'active' => new external_value(PARAM_BOOL, 'Shown first'),
            'courses' => new external_value(PARAM_INT, 'Courses covered'),
            'enrolled' => new external_value(PARAM_INT, 'Users with an active enrolment'),
            'activeweek' => new external_value(PARAM_INT, 'Users active this week'),
            'activetoday' => new external_value(PARAM_INT, 'Users active today'),
            'activepercent' => new external_value(PARAM_INT, 'Share of enrolled users active this week'),
            'completionsweek' => new external_value(PARAM_INT, 'Activities completed this week'),
            'coursecompletionsmonth' => new external_value(PARAM_INT, 'Courses completed this month'),
            'chart' => new external_value(PARAM_RAW, 'Active users per day, core\chart_bar as JSON'),
            'hasactivity' => new external_value(PARAM_BOOL, 'Any activity this week'),
            'top' => new external_multiple_structure(new external_single_structure([
                'rank' => new external_value(PARAM_INT, 'Rank'),
                'name' => new external_value(PARAM_RAW, 'Course name (formatted HTML)'),
                'url' => new external_value(PARAM_URL, 'Course'),
                'users' => new external_value(PARAM_INT, 'Active users this week'),
                'share' => new external_value(PARAM_INT, 'Bar length, percent of the first'),
            ])),
        ], 'Overview', VALUE_OPTIONAL);
    }
}
