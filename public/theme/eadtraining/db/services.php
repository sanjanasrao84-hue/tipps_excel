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
 * Web services.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    // The question bank REST API requests, for servers where the REST router does not work (see js/esm/fetch_fallback.js).
    'theme_eadtraining_question_api' => [
        'classname' => '\theme_eadtraining\external\question_api',
        'description' => 'Question bank counts, banks and categories (the /api/rest/v2/question/... requests).',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    // "Mark as important" on the updates of Home (local\important).
    'theme_eadtraining_set_important' => [
        'classname' => '\theme_eadtraining\external\set_important',
        'description' => 'Marks an update on Home as important for the current user, or takes the mark away.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
