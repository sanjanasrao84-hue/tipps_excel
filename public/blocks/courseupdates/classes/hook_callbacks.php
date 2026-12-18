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

namespace block_courseupdates;

use block_courseupdates\local\display;
use core\hook\output\before_footer_html_generation;

/**
 * Hook callbacks.
 *
 * @package    block_courseupdates
 * @copyright  2026 Tipps Excel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {

    /**
     * "Where should this show?" checkboxes in the form of a new or edited announcement or update. mod_forum's form cannot
     * be extended, so they are printed here as fields of that form (form="mformforum") and moved into it by JavaScript;
     * observer::saved() stores them.
     *
     * @param before_footer_html_generation $hook
     * @return void
     */
    public static function before_footer(before_footer_html_generation $hook): void {
        global $DB, $PAGE;

        // The form's own page, and the forum's page, which has a short form for a new discussion.
        if (!in_array($PAGE->pagetype, ['mod-forum-post', 'mod-forum-view']) || !$PAGE->cm
                || $PAGE->cm->modname !== 'forum' || !display::is_ready()) {
            return;
        }
        $type = display::forum_type((int) $PAGE->cm->instance);
        if (!$type) {
            return;
        }

        $stored = null;
        if ($PAGE->pagetype === 'mod-forum-post') {
            // Not for replies, nor the other things this page does (deleting, splitting).
            if (optional_param('reply', 0, PARAM_INT) || optional_param('delete', 0, PARAM_INT)
                    || optional_param('prune', 0, PARAM_INT)) {
                return;
            }
            $postid = optional_param('edit', 0, PARAM_INT);
            if ($postid) {
                $discussionid = $DB->get_field('forum_discussions', 'id', ['firstpost' => $postid]);
                if (!$discussionid) {
                    return;
                }
                $stored = display::get((int) $discussionid);
            }
        }
        $ticked = display::submitted() ?? $stored ?? display::DEFAULTS[$type];

        $places = [];
        foreach (display::PLACES as $place) {
            $places[] = [
                'place' => $place,
                'label' => get_string('place_' . $place, 'block_courseupdates'),
                'hint' => get_string("place_{$place}_{$type}", 'block_courseupdates'),
                'checked' => in_array($place, $ticked),
            ];
        }
        $hook->add_html($hook->renderer->render_from_template('block_courseupdates/places', [
            'places' => $places,
            'note' => get_string('places_note', 'block_courseupdates', $PAGE->cm->get_formatted_name()),
        ]));
    }
}
