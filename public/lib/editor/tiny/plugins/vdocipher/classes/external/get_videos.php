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

namespace tiny_vdocipher\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use tiny_vdocipher\api;

/**
 * Title and processing status of VdoCipher videos, for the video cards in the editor.
 *
 * @package    tiny_vdocipher
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_videos extends external_api {

    /** @var int Most videos looked up in one call. */
    const MAX = 30;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the editor'),
            'videoids' => new external_multiple_structure(new external_value(PARAM_ALPHANUM, 'VdoCipher video id')),
        ]);
    }

    /**
     * Look the videos up.
     *
     * @param int $contextid
     * @param string[] $videoids
     * @return array
     */
    public static function execute(int $contextid, array $videoids): array {
        [
            'contextid' => $contextid,
            'videoids' => $videoids,
        ] = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'videoids' => $videoids]);

        $context = \context::instance_by_id($contextid);
        self::validate_context($context);
        require_capability('tiny/vdocipher:upload', $context);

        $result = [];
        foreach (array_slice(array_unique($videoids), 0, self::MAX) as $videoid) {
            $video = api::get_video($videoid);
            $result[] = [
                'videoid' => $videoid,
                'found' => $video !== null,
                'title' => $video['title'] ?? '',
                'status' => $video['status'] ?? '',
            ];
        }
        return $result;
    }

    /**
     * Return structure.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'videoid' => new external_value(PARAM_ALPHANUM, 'VdoCipher video id'),
            'found' => new external_value(PARAM_BOOL, 'Whether VdoCipher knows the video'),
            'title' => new external_value(PARAM_TEXT, 'Video title'),
            'status' => new external_value(PARAM_ALPHANUMEXT, 'Status in lower case: pre-upload, queued, processing, ready'),
        ]));
    }
}
