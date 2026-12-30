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
 * Closes the pages and files of the site announcements forum to those who do not see system updates.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {

    /**
     * Files of the forum (attachments, pictures in the text).
     *
     * @param \core\hook\after_config $hook
     * @return void
     */
    public static function after_config(\core\hook\after_config $hook): void {
        global $CFG, $SCRIPT;
        if ($SCRIPT !== '/pluginfile.php' || during_initial_install()
                || !preg_match('~^/(\d+)/mod_forum/~', (string) get_file_argument(), $match)) {
            return;
        }
        $cmid = (int) get_config('local_editorial', 'restrictedcm');
        $context = $cmid ? \context_module::instance($cmid, IGNORE_MISSING) : false;
        if ($context && (int) $match[1] === (int) $context->id && !system_updates::can_see()) {
            require_once($CFG->libdir . '/filelib.php');
            send_header_404();
            die();
        }
    }

    /**
     * Its pages: the list, a post, a reply.
     *
     * @param \core\hook\output\before_http_headers $hook
     * @return void
     */
    public static function before_http_headers(\core\hook\output\before_http_headers $hook): void {
        global $PAGE;
        if (during_initial_install() || CLI_SCRIPT || AJAX_SCRIPT || !$PAGE->cm || $PAGE->cm->modname !== 'forum'
                || (int) $PAGE->cm->course !== (int) SITEID || system_updates::can_see()) {
            return;
        }
        $forum = system_updates::forum();
        if (!$forum || (int) $PAGE->cm->instance !== (int) $forum->id) {
            return;
        }
        if (!isloggedin() || isguestuser()) {
            redirect(get_login_url());
        }
        redirect(new \moodle_url('/', ['redirect' => 0]), get_string('systemupdates_closed', 'local_editorial'), null,
            \core\output\notification::NOTIFY_INFO);
    }
}
