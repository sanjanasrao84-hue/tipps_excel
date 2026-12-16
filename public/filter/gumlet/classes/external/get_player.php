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

namespace filter_gumlet\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use filter_gumlet\api;
use filter_gumlet\text_filter;

/**
 * The player of a video that was still getting ready when the page was opened.
 *
 * @package    filter_gumlet
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_player extends external_api {

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the text the video is in'),
            'videoid' => new external_value(PARAM_ALPHANUMEXT, 'Gumlet video id'),
            'token' => new external_value(PARAM_ALPHANUM, 'Token the filter put on the page'),
        ]);
    }

    /**
     * Get the player, or the message to go on showing.
     *
     * @param int $contextid
     * @param string $videoid
     * @param string $token
     * @return array
     */
    public static function execute(int $contextid, string $videoid, string $token): array {
        [
            'contextid' => $contextid,
            'videoid' => $videoid,
            'token' => $token,
        ] = self::validate_parameters(self::execute_parameters(),
            ['contextid' => $contextid, 'videoid' => $videoid, 'token' => $token]);

        $context = \context::instance_by_id($contextid);
        self::validate_context($context);
        // Only for a video this user was shown in this place: not any video of the site by its id.
        if (!hash_equals(api::wait_token($contextid, $videoid), $token)) {
            throw new \invalid_parameter_exception('Invalid token');
        }
        return ['html' => (new text_filter($context, []))->player($videoid)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'html' => new external_value(PARAM_RAW, 'The player, or a message in its place'),
        ]);
    }
}
