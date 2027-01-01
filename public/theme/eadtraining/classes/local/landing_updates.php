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

use moodle_url;

/**
 * The editorial feed (local_editorial) on the landing page: the "Recent Updates" tab (template
 * theme_eadtraining/landing_updates) and the page of the updates (layout/login.php, ?tlpage=updates).
 *
 * The page is public. News of the courses and of the site are only for people who are logged in, so they are not here;
 * the feed is for everybody and its posts open without a login, until a subscription plan includes it: then visitors see
 * that it comes with a plan, and a link to the plans.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_updates {

    /** @var int Items per list. */
    const LIMIT = 4;

    /** @var int Items per list on the page of the updates. */
    const PAGE_LIMIT = 30;

    /** @var array The two lists: strings of the heading and of the empty list => kinds of post. */
    const LISTS = [
        ['tipps_updates_announcements', 'tipps_updates_noannouncements', 'tipps_updates_allannouncements',
            ['blog', 'casestudy', 'text']],
        ['tipps_updates_latest', 'tipps_updates_noupdates', 'tipps_updates_allupdates', ['video', 'image', 'link']],
    ];

    /**
     * Template context.
     *
     * @param array $text strings of the section models (_editor/model/_assets/lang)
     * @param bool $page for the page of the updates, with more of them than the tab
     * @return array
     */
    public static function export(array $text, bool $page = false): array {
        global $CFG;

        // With "Force users to log in" the feed asks for a login too: nothing of it here.
        $post = '\local_editorial\post';
        $shown = class_exists($post) && $post::available() && empty($CFG->forcelogin);
        if ($shown && !$post::can_read()) {
            return [
                'kicker' => $text['tipps_updates_kicker'],
                'title' => $text['tipps_updates_title'],
                'text' => $text['tipps_updates_lockedtext'],
                'lists' => [[
                    'heading' => $text['tipps_updates_lockedheading'],
                    'items' => [],
                    'empty' => $text['tipps_updates_locked'],
                    'allurl' => (new moodle_url('/login/index.php', null, 'tipps-plans'))->out(false),
                    'all' => $text['tipps_updates_seeplans'],
                ]],
            ];
        }
        $lists = [];
        foreach (self::LISTS as [$heading, $empty, $all, $kinds]) {
            $items = [];
            foreach ($shown ? $post::cards($post::published($page ? self::PAGE_LIMIT : self::LIMIT, 0, $kinds)) : [] as $card) {
                $items[] = ['title' => $card['title'], 'url' => $card['url'], 'tag' => $card['kindlabel'], 'date' => $card['date']];
            }
            $lists[] = [
                'heading' => $text[$heading],
                'items' => $items,
                'empty' => $items ? '' : $text[$empty],
                'allurl' => $items ? (new moodle_url('/local/editorial/index.php'))->out(false) : '',
                'all' => $text[$all],
            ];
        }
        return [
            'kicker' => $text['tipps_updates_kicker'],
            'title' => $text['tipps_updates_title'],
            'text' => $text['tipps_updates_text'],
            'lists' => $lists,
        ];
    }
}
