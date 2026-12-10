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

namespace theme_eadtraining\output;

use moodle_page;
use moodle_url;

/**
 * Compact header card of the page that adds an activity or resource to a course or edits its settings
 * (course/modedit.php): breadcrumb, the activity's icon, title, type / section / state tags, Course index, View
 * activity, Back to course and the page's tabs, in one card (templates/form_header.mustache, the quiz header's look).
 * It replaces the page header, the separate tab bar and core's "Adding a new ..." / "Edit settings" heading
 * (layout/drawers.php, scss/moodle/_formlayout.scss). Saving stays in core's sticky save bar at the bottom.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class form_header {

    /** @var string Body class of the pages with this header (hides core's own heading). */
    const BODYCLASS = 'theme-form-header';

    /**
     * Whether this page gets the header card: adding or editing an activity in a course.
     *
     * @param moodle_page $page
     * @return bool
     */
    public static function applies(moodle_page $page): bool {
        if (!$page->has_set_url() || $page->url->get_path(false) !== '/course/modedit.php') {
            return false;
        }
        return $page->course && $page->course->id != SITEID
            && ($page->cm || preg_match('/^[a-z][a-z0-9_]*$/', (string) $page->url->get_param('add')));
    }

    /**
     * The header card's HTML.
     *
     * @param moodle_page $page
     * @param \core_renderer $output
     * @param array|false $tabs the page's tabs (secondary navigation, core\navigation\output\more_menu exported)
     * @param bool $hascourseindex whether the page has the course index drawer
     * @return string
     */
    public static function render(moodle_page $page, \core_renderer $output, $tabs, bool $hascourseindex): string {
        $course = $page->course;
        $cm = $page->cm;

        if ($cm) {
            // Editing an activity's settings.
            $modname = $cm->modname;
            $iconurl = $cm->get_icon_url();
            $title = format_string($cm->name, true, ['context' => $page->context]);
            $sectionname = get_section_name($course, $cm->sectionnum);
            $state = get_string('formheader_editing', 'theme_eadtraining');
            $statekey = 'editing';
            $viewurl = $cm->url ? (new moodle_url($cm->url, ['forceview' => 1]))->out(false) : null;
            $backurl = course_get_url($course, $cm->sectionnum);
            $backurl->set_anchor('module-' . $cm->id);
            $hidden = !$cm->visible;
        } else {
            // Adding a new one.
            $modname = (string) $page->url->get_param('add');
            $iconurl = $output->image_url('monologo', 'mod_' . $modname);
            $title = get_string('addinganew', 'moodle', get_string('modulename', $modname));
            $sectionnum = (int) $page->url->get_param('section');
            $sectionname = get_section_name($course, $sectionnum);
            $state = get_string('formheader_new', 'theme_eadtraining');
            $statekey = 'new';
            $viewurl = null;
            $backurl = course_get_url($course, $sectionnum);
            $hidden = false;
        }

        return $output->render_from_template('theme_eadtraining/form_header', [
            'breadcrumb' => empty($page->layout_options['nonavbar']) ? $output->navbar() : '',
            'iconurl' => $iconurl->out(false),
            'title' => $title,
            'modname' => get_string('modulename', $modname),
            'section' => $sectionname,
            'state' => $state,
            'statekey' => $statekey,
            'hidden' => $hidden,
            'hascourseindex' => $hascourseindex,
            'viewurl' => $viewurl,
            'backurl' => $backurl->out(false),
            'tabs' => $tabs ?: false,
        ]);
    }
}
