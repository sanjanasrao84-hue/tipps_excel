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

namespace theme_eadtraining\local;

/**
 * Help guides by role, shown on help.php (the help icon in the navbar).
 *
 * The guides are the Markdown files docs/help/<guide>.md in the project root, outside the web root, so they are only
 * reachable through help.php. The guide a user gets follows their role:
 *  - admin: site admins and anyone who may edit users in the whole site (Manager);
 *  - faculty: teachers (see {@see teaching}) and anyone who may create courses (Course creator);
 *  - student: everyone else.
 * A user may also open the guides of the roles below their own (an admin sees all three).
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helpdocs {
    /** @var string[] Guides from the lowest role to the highest. */
    public const GUIDES = ['student', 'faculty', 'admin'];

    /**
     * The guide that matches the user's role.
     *
     * @param int $userid
     * @return string One of {@see GUIDES}.
     */
    public static function role_guide(int $userid): string {
        if (!$userid || isguestuser($userid)) {
            return 'student';
        }
        $system = \context_system::instance();
        if (is_siteadmin($userid) || has_capability('moodle/user:update', $system, $userid)) {
            return 'admin';
        }
        if (teaching::is_teacher($userid) || has_capability('moodle/course:create', $system, $userid)) {
            return 'faculty';
        }
        return 'student';
    }

    /**
     * The guides a user with this role guide may open: their own and those of the roles below.
     *
     * @param string $roleguide
     * @return string[]
     */
    public static function allowed(string $roleguide): array {
        $index = array_search($roleguide, self::GUIDES, true);
        return array_slice(self::GUIDES, 0, $index === false ? 1 : $index + 1);
    }

    /**
     * The guide as HTML, without its top heading (the page shows its own).
     *
     * The files are part of the code base, so the HTML is not cleaned: cleaning would remove the heading ids that the
     * contents list at the top of each guide links to.
     *
     * @param string $guide One of {@see GUIDES}.
     * @return string Empty when the file is missing.
     */
    public static function html(string $guide): string {
        global $CFG;

        if (!in_array($guide, self::GUIDES, true)) {
            return '';
        }
        $file = "{$CFG->root}/docs/help/{$guide}.md";
        if (!is_readable($file)) {
            return '';
        }
        $html = markdown_to_html(file_get_contents($file));

        // Drop the top heading.
        $html = preg_replace('~<h1[^>]*>.*?</h1>~s', '', $html, 1);
        // Heading ids as GitHub makes them ("## 5. Pay for a plan" -> "5-pay-for-a-plan"), for the contents links.
        $html = preg_replace_callback('~<h([2-4])>(.*?)</h\1>~s', function (array $m): string {
            return "<h{$m[1]} id=\"" . s(self::slug($m[2])) . "\">{$m[2]}</h{$m[1]}>";
        }, $html);
        // Bootstrap table styling.
        return str_replace('<table>', '<table class="table table-sm table-bordered">', $html);
    }

    /**
     * GitHub-style anchor for a heading.
     *
     * @param string $heading Heading HTML.
     * @return string
     */
    public static function slug(string $heading): string {
        $text = \core_text::strtolower(html_entity_decode(strip_tags($heading), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = preg_replace('~[^\p{L}\p{N} _-]~u', '', $text);
        return str_replace(' ', '-', trim($text));
    }
}
