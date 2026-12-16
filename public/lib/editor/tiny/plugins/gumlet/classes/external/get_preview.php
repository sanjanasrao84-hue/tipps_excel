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

namespace tiny_gumlet\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use filter_gumlet\text_filter;

/**
 * The player address of a video, so a teacher can watch it before saving the page.
 *
 * @package    tiny_gumlet
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_preview extends external_api {

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the editor'),
            'videoid' => new external_value(PARAM_ALPHANUMEXT, 'Gumlet video id'),
        ]);
    }

    /**
     * Get the address.
     *
     * @param int $contextid
     * @param string $videoid
     * @return array
     */
    public static function execute(int $contextid, string $videoid): array {
        [
            'contextid' => $contextid,
            'videoid' => $videoid,
        ] = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'videoid' => $videoid]);

        $context = \context::instance_by_id($contextid);
        self::validate_context($context);
        require_capability('tiny/gumlet:upload', $context);

        [$url, $problem] = text_filter::resolve($videoid);
        return [
            'url' => $url,
            'message' => $problem === '' ? '' : get_string($problem, 'filter_gumlet'),
            'waiting' => in_array($problem, ['videoprocessing', 'videonotuploaded'], true),
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'url' => new external_value(PARAM_RAW, 'Signed player address, or empty'),
            'message' => new external_value(PARAM_TEXT, 'Why the video cannot be played now, or empty'),
            'waiting' => new external_value(PARAM_BOOL, 'Whether it may play soon, so it is worth asking again'),
        ]);
    }
}
