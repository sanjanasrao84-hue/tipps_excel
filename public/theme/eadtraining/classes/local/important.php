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
 * The updates a user starred on Home (home_card.mustache, amd/src/important.js): listed on starred.php, opened by the star
 * in the navbar, without an end date.
 *
 * Home only goes back a limited time, so a copy of the card is kept (table theme_eadtraining_important): the title, the
 * short text and the picture stay even when the update has left Home. Its link opens the original, which checks again what
 * the user may see. Addresses are kept without the site's own, so they still work when the site moves.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class important {

    /** @var string */
    const TABLE = 'theme_eadtraining_important';

    /** @var int The version of the theme that added the table. */
    const SINCE = 2026122800;

    /**
     * Whether users can mark updates: logged in, and the site's database has been upgraded.
     *
     * @return bool
     */
    public static function available(): bool {
        return isloggedin() && !isguestuser() && (int) get_config('theme_eadtraining', 'version') >= self::SINCE;
    }

    /**
     * The keys of the updates the current user marked.
     *
     * @return array key => true
     */
    public static function keys(): array {
        global $DB, $USER;
        return array_fill_keys($DB->get_fieldset_select(self::TABLE, 'itemkey', 'userid = ?', [$USER->id]), true);
    }

    /**
     * Marks an update for the current user, or takes the mark away.
     *
     * @param string $key The card's key.
     * @param bool $important
     * @return void
     */
    public static function set(string $key, bool $important): void {
        global $DB, $USER;

        $mine = ['userid' => $USER->id, 'itemkey' => $key];
        if (!$important) {
            $DB->delete_records(self::TABLE, $mine);
            return;
        }
        if ($DB->record_exists(self::TABLE, $mine)) {
            return;
        }
        // Built here, not taken from the browser: only what this user sees on Home can be marked.
        $item = home_feed::item($key);
        if (!$item) {
            throw new \moodle_exception('hf_important_gone', 'theme_eadtraining');
        }
        $DB->insert_record(self::TABLE, (object) ($mine + [
            'kind' => $item['group'],
            'typelabel' => $item['typelabel'],
            'title' => $item['title'],
            'description' => $item['description'],
            'source' => $item['source'],
            'url' => self::path($item['readurl']),
            'image' => self::path($item['image']),
            'timeupdate' => $item['sorttime'],
            'timecreated' => time(),
        ]));
    }

    /**
     * The current user's important updates as cards (home_card.mustache), the last marked first. Those of courses and of
     * the site are kept but not shown while the user does not get them (home_feed::sees_updates()), and so are those of the
     * feed while they may not read it (home_feed::reads_feed()).
     *
     * @return array
     */
    public static function cards(): array {
        global $DB, $USER;

        $cards = [];
        $all = home_feed::sees_updates();
        $feed = home_feed::reads_feed();
        $feedkinds = class_exists('\local_editorial\post') ? \local_editorial\post::KINDS : [];
        foreach ($DB->get_records(self::TABLE, ['userid' => $USER->id], 'timecreated DESC, id DESC') as $row) {
            if (isset($feedkinds[$row->kind]) ? !$feed : !$all) {
                continue;
            }
            $cards[] = [
                'key' => $row->itemkey,
                'group' => $row->kind,
                'typelabel' => $row->typelabel,
                'title' => $row->title,
                'description' => $row->description,
                'source' => $row->source,
                'readurl' => self::address($row->url),
                'image' => self::address($row->image),
                'date' => userdate($row->timeupdate, get_string('strftimedatetimeshort', 'langconfig')),
                'isodate' => date('c', $row->timeupdate),
                'relative' => home_feed::relative((int) $row->timeupdate),
                'courseid' => 0,
                'topicsattr' => '',
                'topics' => [],
                'unread' => false,
                'hidden' => false,
                'canmark' => true,
                'important' => true,
            ];
        }
        return $cards;
    }

    /**
     * An address of this site without the site's own part.
     *
     * @param string $url
     * @return string
     */
    protected static function path(string $url): string {
        global $CFG;
        return str_starts_with($url, $CFG->wwwroot . '/') ? substr($url, strlen($CFG->wwwroot)) : $url;
    }

    /**
     * The full address again.
     *
     * @param string|null $path
     * @return string
     */
    protected static function address(?string $path): string {
        global $CFG;
        return str_starts_with((string) $path, '/') ? $CFG->wwwroot . $path : (string) $path;
    }
}
