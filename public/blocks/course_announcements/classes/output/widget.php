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

namespace block_course_announcements\output;

use moodle_url;
use renderer_base;

/**
 * The announcements widget, used by the block and by theme_eadtraining's Dashboard overview.
 *
 * @package    block_course_announcements
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class widget {

    /**
     * Widget HTML (loading state); its JS loads the announcements.
     *
     * @param renderer_base $output
     * @param int $limit How many announcements to show.
     * @return string
     */
    public static function render(renderer_base $output, int $limit = 5): string {
        global $PAGE;

        $uniqid = \html_writer::random_id();
        $PAGE->requires->js_call_amd('block_course_announcements/announcements', 'init', ['#bca-' . $uniqid]);
        // The first page is rendered here, with the page, so the announcements show without waiting for (or
        // depending on) the web service call. The JavaScript only reloads them on "Retry".
        $itemshtml = null;
        try {
            $items = \block_course_announcements\local\announcements::fetch($limit)['items'];
            $itemshtml = $output->render_from_template('block_course_announcements/items',
                ['announcements' => $items, 'hasitems' => (bool) $items]);
        } catch (\Throwable $e) {
            debugging('Announcements could not be loaded: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $items = [];
        }
        return $output->render_from_template('block_course_announcements/widget', [
            'uniqid' => $uniqid,
            'limit' => $limit,
            'prerendered' => $itemshtml !== null,
            'itemshtml' => $itemshtml,
            'hasitems' => (bool) $items,
            'placeholders' => array_fill(0, min(3, $limit), true),
            'viewallurl' => (new moodle_url('/blocks/course_announcements/all.php'))->out(false),
        ]);
    }
}
