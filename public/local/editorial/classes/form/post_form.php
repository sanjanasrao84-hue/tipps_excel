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

use local_editorial\post;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * A post of the editorial feed.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class post_form extends \moodleform {

    /**
     * The fields.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $kinds = [];
        foreach (array_keys(post::KINDS) as $kind) {
            $kinds[$kind] = get_string('kind_' . $kind, 'local_editorial');
        }
        $mform->addElement('select', 'kind', get_string('kind', 'local_editorial'), $kinds);

        $mform->addElement('text', 'title', get_string('posttitle', 'local_editorial'), ['size' => 80, 'maxlength' => 255]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');
        $mform->addRule('title', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('text', 'url', get_string('url', 'local_editorial'), ['size' => 80, 'placeholder' => 'https://']);
        $mform->setType('url', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('url', 'url', 'local_editorial');
        $mform->hideIf('url', 'kind', 'in', ['blog', 'image', 'casestudy', 'text']);

        $mform->addElement('textarea', 'summary', get_string('summary', 'local_editorial'), ['rows' => 3, 'cols' => 80]);
        $mform->setType('summary', PARAM_TEXT);
        $mform->addHelpButton('summary', 'summary', 'local_editorial');

        $mform->addElement('editor', 'content_editor', get_string('content', 'local_editorial'), null, post::editor_options());
        $mform->setType('content_editor', PARAM_RAW);

        $mform->addElement('advcheckbox', 'anonymous', get_string('anonymous', 'local_editorial'),
            get_string('anonymous_desc', 'local_editorial'));
        $mform->hideIf('anonymous', 'kind', 'neq', 'casestudy');

        $mform->addElement('filemanager', 'image_filemanager', get_string('image', 'local_editorial'), null, post::image_options());
        $mform->addHelpButton('image_filemanager', 'image', 'local_editorial');

        $mform->addElement('tags', 'topics', get_string('topics', 'local_editorial'),
            ['itemtype' => post::TAGITEM, 'component' => 'local_editorial']);

        $mform->addElement('select', 'published', get_string('status', 'local_editorial'),
            [1 => get_string('status_published', 'local_editorial'), 0 => get_string('status_draft', 'local_editorial')]);
        $mform->addElement('date_time_selector', 'timepublished', get_string('timepublished', 'local_editorial'));
        $mform->addHelpButton('timepublished', 'timepublished', 'local_editorial');
        $mform->hideIf('timepublished', 'published', 'eq', 0);

        $this->add_action_buttons();
    }

    /**
     * What each kind needs.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $url = trim($data['url'] ?? '');
        $empty = html_is_blank($data['content_editor']['text'] ?? '');
        if (in_array($data['kind'], ['video', 'link'], true)) {
            if ($url !== '' && (!preg_match('~^https?://~i', $url) || clean_param($url, PARAM_URL) === '')) {
                $errors['url'] = get_string('error_url', 'local_editorial');
            } else if ($url === '' && $data['kind'] === 'link') {
                $errors['url'] = get_string('required');
            } else if ($url === '' && $empty) {
                $errors['url'] = get_string('error_video', 'local_editorial');
            }
        } else if ($data['kind'] === 'image') {
            // The picture says it: the text is optional.
            if (!file_get_draft_area_info($data['image_filemanager'] ?? 0)['filecount']) {
                $errors['image_filemanager'] = get_string('error_image', 'local_editorial');
            }
        } else if ($empty) {
            $errors['content_editor'] = get_string('required');
        }
        if ($data['kind'] === 'casestudy' && !empty($data['published']) && empty($data['anonymous'])) {
            $errors['anonymous'] = get_string('error_anonymous', 'local_editorial');
        }
        return $errors;
    }
}
