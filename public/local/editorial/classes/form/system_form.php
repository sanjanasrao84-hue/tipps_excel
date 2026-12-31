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

namespace local_editorial\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * A system update (system_updates::add()). Custom data: forum, the site announcements forum.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class system_form extends \moodleform {

    /**
     * The fields.
     */
    protected function definition() {
        global $CFG;
        $mform = $this->_form;
        $forum = $this->_customdata['forum'];

        $mform->addElement('text', 'title', get_string('posttitle', 'local_editorial'), ['size' => 80, 'maxlength' => 255]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');
        $mform->addRule('title', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('editor', 'message', get_string('content', 'local_editorial'), null,
            ['maxfiles' => EDITOR_UNLIMITED_FILES, 'maxbytes' => $CFG->maxbytes, 'trusttext' => true]);
        $mform->setType('message', PARAM_RAW);
        $mform->addRule('message', get_string('required'), 'required', null, 'client');

        // Kept as the announcement's attachment, unless the forum takes none.
        if ($forum->maxattachments > 0) {
            $mform->addElement('filemanager', 'picture', get_string('system_picture', 'local_editorial'), null,
                ['subdirs' => 0, 'maxfiles' => 1, 'accepted_types' => ['web_image'],
                    'maxbytes' => get_max_upload_file_size($CFG->maxbytes, 0, $forum->maxbytes)]);
            $mform->addHelpButton('picture', 'system_picture', 'local_editorial');
        }

        $mform->addElement('tags', 'topics', get_string('topics', 'local_editorial'),
            ['itemtype' => 'forum_posts', 'component' => 'mod_forum']);

        $mform->addElement('advcheckbox', 'pinned', get_string('system_pinned', 'local_editorial'),
            get_string('system_pinned_desc', 'local_editorial'));

        $this->add_action_buttons(true, get_string('system_publish', 'local_editorial'));
    }

    /**
     * The title and the text are needed.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim($data['title']) === '') {
            $errors['title'] = get_string('required');
        }
        if (html_is_blank($data['message']['text'] ?? '')) {
            $errors['message'] = get_string('required');
        }
        return $errors;
    }
}
