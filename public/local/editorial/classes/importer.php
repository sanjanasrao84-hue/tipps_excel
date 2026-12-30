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

namespace local_editorial;

/**
 * Moves an article from the site announcements into the feed (sortupdates.php, and the seed scripts): title, text,
 * pictures, topics, author and date, and the stars users gave it. The announcement is then deleted.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class importer {

    /**
     * Moves one.
     *
     * @param int $discussionid A discussion of the site announcements.
     * @param string $kind One of post::KINDS.
     * @return int The new post's id.
     */
    public static function move(int $discussionid, string $kind = 'blog'): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/forum/lib.php');

        $forum = system_updates::forum();
        $discussion = $DB->get_record('forum_discussions', ['id' => $discussionid], '*', MUST_EXIST);
        if (!$forum || (int) $discussion->forum !== (int) $forum->id) {
            throw new \invalid_parameter_exception("Discussion $discussionid is not a site announcement");
        }
        if ($DB->count_records('forum_posts', ['discussion' => $discussionid]) > 1) {
            throw new \invalid_parameter_exception("Discussion $discussionid has replies, which the feed cannot keep");
        }
        $first = $DB->get_record('forum_posts', ['id' => $discussion->firstpost], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('forum', $forum->id, SITEID, false, MUST_EXIST);
        $from = \context_module::instance($cm->id);
        $to = \context_system::instance();

        $transaction = $DB->start_delegated_transaction();
        $id = post::save((object) [
            'kind' => $kind,
            'title' => $discussion->name,
            'content' => $first->message,
            'contentformat' => $first->messageformat,
            // One that is no longer shown becomes a draft.
            'published' => $discussion->timeend && $discussion->timeend <= time() ? 0 : 1,
            'timepublished' => max($first->created, $discussion->timestart),
            'userid' => $first->userid,
            'timecreated' => $first->created,
            'topics' => array_values(\core_tag_tag::get_item_tags_array('mod_forum', 'forum_posts', $first->id,
                \core_tag_tag::BOTH_STANDARD_AND_NOT, 0, false)),
        ]);

        $fs = get_file_storage();
        foreach ($fs->get_area_files($from->id, 'mod_forum', 'post', $first->id, 'id', false) as $file) {
            $fs->create_file_from_storedfile(['contextid' => $to->id, 'component' => 'local_editorial', 'filearea' => 'content',
                'itemid' => $id], $file);
        }
        // The seed scripts' stock pictures repeat: without them, the theme draws one for each post.
        $cover = '\\theme_eadtraining\\local\\update_cover';
        $hasimage = false;
        $links = '';
        foreach ($fs->get_area_files($from->id, 'mod_forum', 'attachment', $first->id, 'filename', false) as $file) {
            $isimage = $file->is_valid_image();
            if ($isimage && class_exists($cover) && $cover::is_stock($file)) {
                continue;
            }
            $area = $isimage && !$hasimage ? 'image' : 'content';
            $hasimage = $hasimage || $isimage;
            $record = ['contextid' => $to->id, 'component' => 'local_editorial', 'filearea' => $area, 'itemid' => $id,
                'filepath' => '/'];
            if ($area === 'content') {
                // Any other attachment: a link under the text.
                $record['filename'] = $fs->get_unused_filename($to->id, 'local_editorial', 'content', $id, '/',
                    $file->get_filename());
                $links .= \html_writer::tag('p', \html_writer::link('@@PLUGINFILE@@/' . rawurlencode($record['filename']),
                    s($file->get_filename())));
            }
            $fs->create_file_from_storedfile($record, $file);
        }
        if ($links !== '') {
            $html = $first->messageformat == FORMAT_HTML ? $first->message
                : format_text($first->message, $first->messageformat, ['context' => $from]);
            $DB->update_record(post::TABLE, ['id' => $id, 'content' => $html . $links, 'contentformat' => FORMAT_HTML]);
        }

        if ($DB->get_manager()->table_exists('theme_eadtraining_important')) {
            $DB->execute('UPDATE {theme_eadtraining_important} SET itemkey = :new, kind = :kind, typelabel = :label, url = :url
                WHERE itemkey = :old', ['new' => post::key($id), 'kind' => $kind,
                'label' => get_string('kind_' . $kind, 'local_editorial'),
                'url' => "/local/editorial/view.php?id=$id&hfread=1", 'old' => 'ann' . $discussionid]);
        }
        forum_delete_discussion($discussion, true, get_site(), $cm, $forum);
        $transaction->allow_commit();
        return $id;
    }
}
