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
 * Each user sees only the guide of their own role.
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

    /** @var string[] Font Awesome icon of each guide. */
    public const ICONS = ['student' => 'fa-user-graduate', 'faculty' => 'fa-chalkboard-user', 'admin' => 'fa-user-shield'];

    /**
     * The guide split into its parts, for the theme_eadtraining/helpdocs template.
     *
     * A guide is "# Title", an intro paragraph, a numbered contents list, then "## N. Section" parts separated by "---".
     * The intro is kept, the contents list of the file is dropped (the page shows only the sections), and each
     * section becomes a card.
     *
     * The files are part of the code base, so the HTML is not cleaned: cleaning would remove the heading ids that the
     * contents links point to.
     *
     * @param string $guide One of {@see GUIDES}.
     * @return array|null ['intro' => html, 'sections' => [['id', 'number', 'title', 'html']]], null when the file is missing.
     */
    public static function parts(string $guide): ?array {
        global $CFG;

        if (!in_array($guide, self::GUIDES, true)) {
            return null;
        }
        $file = "{$CFG->root}/docs/help/{$guide}.md";
        if (!is_readable($file)) {
            return null;
        }
        $html = markdown_to_html(file_get_contents($file));

        // Without the top heading (the page shows its own) and the "---" separators (sections are cards).
        $html = preg_replace('~<h1[^>]*>.*?</h1>~s', '', $html, 1);
        $html = preg_replace('~<hr\s*/?>~', '', $html);
        $html = self::decorate($html);

        $chunks = preg_split('~(?=<h2>)~', $html);
        $intro = array_shift($chunks);
        // Drop the contents list of the file.
        $intro = preg_replace('~<ol[^>]*>\s*<li><a href="#.*?</ol>~s', '', $intro, 1);

        $sections = [];
        foreach ($chunks as $chunk) {
            if (!preg_match('~^<h2>(.*?)</h2>(.*)$~s', $chunk, $m)) {
                continue;
            }
            $heading = trim($m[1]);
            $number = preg_match('~^(\d+)\.\s*(.*)$~s', $heading, $n) ? $n[1] : '';
            $sections[] = [
                'id' => self::slug($heading),
                'number' => $number,
                'title' => $number !== '' ? $n[2] : $heading,
                // Steps are shown as plain bullets, without numbers.
                'html' => str_replace(['<ol>', '</ol>'], ['<ul>', '</ul>'], trim($m[2])),
            ];
        }
        return ['intro' => trim($intro), 'sections' => $sections];
    }

    /**
     * Ids on the smaller headings, and classes for tables, tables and code.
     *
     * @param string $html
     * @return string
     */
    private static function decorate(string $html): string {
        $html = preg_replace_callback('~<h([34])>(.*?)</h\1>~s', function (array $m): string {
            return "<h{$m[1]} id=\"" . s(self::slug($m[2])) . "\">{$m[2]}</h{$m[1]}>";
        }, $html);
        $html = str_replace('<table>', '<div class="helpdocs-table"><table class="table">', $html);
        $html = str_replace('</table>', '</table></div>', $html);
        return str_replace('<pre>', '<pre class="helpdocs-code">', $html);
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
