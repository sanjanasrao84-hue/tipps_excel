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
 * Create a video in VdoCipher and return the policy the browser uploads the file with.
 *
 * @package    tiny_vdocipher
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_upload_credentials extends external_api {

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the editor'),
            'title' => new external_value(PARAM_TEXT, 'Video title'),
        ]);
    }

    /**
     * Create the video.
     *
     * @param int $contextid
     * @param string $title
     * @return array
     */
    public static function execute(int $contextid, string $title): array {
        [
            'contextid' => $contextid,
            'title' => $title,
        ] = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'title' => $title]);

        $context = \context::instance_by_id($contextid);
        self::validate_context($context);
        require_capability('tiny/vdocipher:upload', $context);

        $title = trim(\core_text::substr(trim($title), 0, 250));
        if ($title === '') {
            throw new \invalid_parameter_exception('Empty title');
        }
        $upload = api::create_upload($title);

        $fields = [];
        foreach ($upload['fields'] as $name => $value) {
            $fields[] = ['name' => $name, 'value' => $value];
        }
        return ['videoid' => $upload['videoid'], 'uploadlink' => $upload['uploadlink'], 'fields' => $fields];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'videoid' => new external_value(PARAM_ALPHANUM, 'VdoCipher video id'),
            'uploadlink' => new external_value(PARAM_URL, 'URL the file is posted to'),
            'fields' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Form field name'),
                'value' => new external_value(PARAM_RAW, 'Form field value'),
            ]), 'Form fields to post before the file, in order'),
        ]);
    }
}
