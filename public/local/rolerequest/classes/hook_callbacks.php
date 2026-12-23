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

namespace local_rolerequest;

use core\hook\after_config;
use core\hook\navigation\primary_extend;
use core\hook\output\before_standard_head_html_generation;

/**
 * Hook callbacks: they apply the pages chosen for each role (page_access).
 *
 * @package    local_rolerequest
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {

    /** @var string[] Scripts that only send files. */
    const FILE_SCRIPTS = ['/pluginfile.php', '/draftfile.php', '/tokenpluginfile.php', '/file.php'];

    /**
     * Home, Dashboard and My courses: a page the user does not see is switched off for this request, so core leaves it out of
     * the menu and forwards its address to a page that is on. The subscription pages forward here.
     *
     * @param after_config $hook
     * @return void
     */
    public static function after_config(after_config $hook): void {
        global $CFG, $SCRIPT, $USER;

        if (during_initial_install() || CLI_SCRIPT || AJAX_SCRIPT || WS_SERVER || in_array($SCRIPT, self::FILE_SCRIPTS, true)
                || !isloggedin() || isguestuser()) {
            return;
        }
        if (page_access::available() && in_array($SCRIPT, article_writers::SCRIPTS, true)) {
            article_writers::sync();
        }
        $pages = page_access::pages_for_user((int) $USER->id);
        if ($pages === null) {
            return;
        }

        // Pages the whole site has switched off stay off. With nowhere left to land, they stay as the site has them.
        $on = array_filter(page_access::LANDING, fn($setting) => !isset($CFG->$setting) || $CFG->$setting);
        if (array_intersect(array_keys($on), $pages)) {
            foreach ($on as $page => $setting) {
                if (!in_array($page, $pages, true)) {
                    $CFG->$setting = 0;
                }
            }
        }

        // Not seen: the subscription pages and those admins added. The site's start page can be one of them.
        $hidden = page_access::hidden_scripts();
        $start = (string) ($CFG->defaulthomepage ?? '');
        if ($start === (string) HOMEPAGE_USER) {
            $start = (string) get_user_preferences('user_home_page_preference', '');
        }
        $start = (string) strtok($start, '?');
        if (str_starts_with($start, '/') && (in_array($start, $hidden, true)
                || in_array(rtrim($start, '/') . '/index.php', $hidden, true))) {
            $CFG->defaulthomepage = HOMEPAGE_SITE;
        }
        if (in_array($SCRIPT, $hidden, true)) {
            redirect(new \moodle_url('/'));
        }
    }

    /**
     * Takes the links to pages the user does not see out of the menu (after plugins have added theirs).
     *
     * @param primary_extend $hook
     * @return void
     */
    public static function primary_extend(primary_extend $hook): void {
        if (during_initial_install() || !($hidden = page_access::hidden_scripts())) {
            return;
        }
        $remove = [];
        foreach ($hook->get_primaryview()->children as $node) {
            if ($node->action instanceof \moodle_url
                    && in_array(page_access::script_of($node->action), $hidden, true)) {
                $remove[] = $node;
            }
        }
        foreach ($remove as $node) {
            $node->remove();
        }
    }

    /**
     * Hides the links to those pages in the top bar, the user menu and the side bar, which are not in the menu above.
     *
     * @param before_standard_head_html_generation $hook
     * @return void
     */
    public static function before_standard_head_html_generation(before_standard_head_html_generation $hook): void {
        global $CFG;
        if (during_initial_install()) {
            return;
        }
        $selectors = [];
        foreach (page_access::hidden_scripts() as $script) {
            // Only letters, digits and _-./ (page_access::path_from_address()).
            $links = ['[href^="' . $CFG->wwwroot . $script . '"]'];
            if (str_ends_with($script, '/index.php')) {
                $links[] = '[href="' . $CFG->wwwroot . substr($script, 0, -9) . '"]';
            }
            foreach ($links as $link) {
                $selectors[] = '.navbar a' . $link;
                $selectors[] = '.glass-sidebar a' . $link;
            }
        }
        if ($selectors) {
            $hook->add_html(\html_writer::tag('style', implode(',', $selectors) . '{display:none !important}'));
        }
    }
}
