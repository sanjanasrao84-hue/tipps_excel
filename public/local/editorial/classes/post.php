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

use context_system;
use moodle_url;
use stdClass;

/**
 * The posts of the editorial feed: news of the field (trends, blogs, videos, links, case studies, short texts), not of a
 * course or of the site. Everybody reads the published ones, visitors too; only administrators write them.
 *
 * @package    local_editorial
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class post {

    /** @var string */
    const TABLE = 'local_editorial_post';

    /** @var string Item type of the topics (tags). */
    const TAGITEM = 'local_editorial_post';

    /** @var array Kind => Font Awesome icon. Names: the strings kind_<key>. */
    const KINDS = [
        'blog' => 'fa-pen-nib',
        'video' => 'fa-circle-play',
        'link' => 'fa-link',
        'casestudy' => 'fa-notes-medical',
        'text' => 'fa-align-left',
    ];

    /** @var int Length of the card's text made from the content. */
    const EXCERPT = 220;

    /**
     * Whether the plugin is installed: other components' pages may run before the upgrade did.
     *
     * @return bool
     */
    public static function available(): bool {
        return (bool) get_config('local_editorial', 'version');
    }

    /**
     * Whether the current user may write in the feed: administrators only.
     *
     * @return bool
     */
    public static function can_manage(): bool {
        return isloggedin() && is_siteadmin();
    }

    /**
     * Options of the editor in the form.
     *
     * @return array
     */
    public static function editor_options(): array {
        global $CFG;
        return ['context' => context_system::instance(), 'maxfiles' => EDITOR_UNLIMITED_FILES, 'maxbytes' => $CFG->maxbytes,
            'subdirs' => 0];
    }

    /**
     * Options of the picture in the form.
     *
     * @return array
     */
    public static function image_options(): array {
        global $CFG;
        return ['maxfiles' => 1, 'maxbytes' => $CFG->maxbytes, 'subdirs' => 0,
            'accepted_types' => ['.jpg', '.jpeg', '.png', '.webp', '.gif']];
    }

    /**
     * Whether a post is out: published, and its time has come.
     *
     * @param stdClass $post
     * @return bool
     */
    public static function is_public(stdClass $post): bool {
        return $post->published && $post->timepublished <= time();
    }

    /**
     * A post the current user may read.
     *
     * @param int $id
     * @return stdClass|null
     */
    public static function get(int $id): ?stdClass {
        global $DB;
        $post = $DB->get_record(self::TABLE, ['id' => $id]);
        return $post && (self::is_public($post) || self::can_manage()) ? $post : null;
    }

    /**
     * Published posts, the newest first.
     *
     * @param int $limit
     * @param int $offset
     * @param string[] $kinds Only these; none: every kind.
     * @return stdClass[]
     */
    public static function published(int $limit, int $offset = 0, array $kinds = []): array {
        global $DB;
        [$where, $params] = self::public_sql($kinds);
        return $DB->get_records_select(self::TABLE, $where, $params, 'timepublished DESC, id DESC', '*', $offset, $limit);
    }

    /**
     * How many posts are out.
     *
     * @param string[] $kinds
     * @return int
     */
    public static function count(array $kinds = []): int {
        global $DB;
        [$where, $params] = self::public_sql($kinds);
        return $DB->count_records_select(self::TABLE, $where, $params);
    }

    /**
     * SQL condition for the posts that are out.
     *
     * @param string[] $kinds
     * @return array [sql, params]
     */
    private static function public_sql(array $kinds): array {
        global $DB;
        $where = 'published = 1 AND timepublished <= :now';
        $params = ['now' => time()];
        if ($kinds) {
            [$in, $inparams] = $DB->get_in_or_equal($kinds, SQL_PARAMS_NAMED);
            $where .= " AND kind $in";
            $params += $inparams;
        }
        return [$where, $params];
    }

    /**
     * Saves a new or changed post (without its files).
     *
     * @param stdClass $data Columns of the table; topics: string[], left as they are when not set.
     * @return int The post's id.
     */
    public static function save(stdClass $data): int {
        global $DB, $USER;

        if (isset($data->kind) && !isset(self::KINDS[$data->kind])) {
            throw new \coding_exception('Unknown kind of post');
        }
        $data->timemodified = time();
        if (empty($data->id)) {
            unset($data->id);
            $data->userid ??= $USER->id;
            $data->timecreated ??= time();
            $data->timepublished = ($data->timepublished ?? 0) ?: time();
            $data->id = $DB->insert_record(self::TABLE, $data);
        } else {
            $DB->update_record(self::TABLE, $data);
        }
        if (isset($data->topics)) {
            \core_tag_tag::set_item_tags('local_editorial', self::TAGITEM, $data->id, context_system::instance(), $data->topics);
        }
        return (int) $data->id;
    }

    /**
     * Deletes a post with its files, topics and stars.
     *
     * @param int $id
     * @return void
     */
    public static function delete(int $id): void {
        global $DB;
        $context = context_system::instance();
        \core_tag_tag::remove_all_item_tags('local_editorial', self::TAGITEM, $id);
        foreach (['image', 'content'] as $area) {
            get_file_storage()->delete_area_files($context->id, 'local_editorial', $area, $id);
        }
        // The copies of its card that users starred on Home (theme_eadtraining).
        if ($DB->get_manager()->table_exists('theme_eadtraining_important')) {
            $DB->delete_records('theme_eadtraining_important', ['itemkey' => self::key($id)]);
        }
        $DB->delete_records(self::TABLE, ['id' => $id]);
    }

    /**
     * The key of a post's card on Home.
     *
     * @param int $id
     * @return string
     */
    public static function key(int $id): string {
        return 'feed' . $id;
    }

    /**
     * The page of a post.
     *
     * @param int $id
     * @return moodle_url
     */
    public static function url(int $id): moodle_url {
        return new moodle_url('/local/editorial/view.php', ['id' => $id]);
    }

    /**
     * Pictures of posts.
     *
     * @param int[] $ids
     * @return string[] id => address
     */
    public static function images(array $ids): array {
        $images = [];
        $context = context_system::instance();
        foreach ($ids as $id) {
            foreach (get_file_storage()->get_area_files($context->id, 'local_editorial', 'image', $id, 'id', false) as $file) {
                $images[$id] = moodle_url::make_pluginfile_url($context->id, 'local_editorial', 'image', $id, '/',
                    $file->get_filename())->out(false);
                break;
            }
        }
        return $images;
    }

    /**
     * The content as HTML.
     *
     * @param stdClass $post
     * @return string
     */
    public static function content(stdClass $post): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $context = context_system::instance();
        $text = file_rewrite_pluginfile_urls((string) $post->content, 'pluginfile.php', $context->id, 'local_editorial',
            'content', $post->id);
        return format_text($text, $post->contentformat, ['context' => $context, 'overflowdiv' => true]);
    }

    /**
     * What the cards show of posts. title is HTML, the other texts are plain.
     *
     * @param stdClass[] $posts
     * @return array
     */
    public static function cards(array $posts): array {
        $context = context_system::instance();
        $ids = array_map(fn($post) => (int) $post->id, array_values($posts));
        $images = self::images($ids);
        $tags = $ids ? \core_tag_tag::get_items_tags('local_editorial', self::TAGITEM, $ids) : [];
        $cards = [];
        foreach ($posts as $post) {
            $summary = trim((string) $post->summary);
            if ($summary === '') {
                // Without shortcodes ([gumlet id=".."]), which the card does not play.
                $text = preg_replace('/\[\w+ [^\]]*\]/', ' ', html_to_text((string) $post->content, 0, false));
                $summary = trim(preg_replace('/\s+/u', ' ', $text));
            }
            $topics = [];
            foreach ($tags[$post->id] ?? [] as $tag) {
                $topics[] = ['key' => $tag->name, 'name' => $tag->get_display_name()];
            }
            $cards[] = [
                'id' => (int) $post->id,
                'key' => self::key((int) $post->id),
                'kind' => $post->kind,
                'kindlabel' => get_string('kind_' . $post->kind, 'local_editorial'),
                'icon' => self::KINDS[$post->kind],
                'title' => format_string($post->title, true, ['context' => $context]),
                'summary' => shorten_text($summary, self::EXCERPT),
                'url' => self::url((int) $post->id)->out(false),
                'image' => $images[$post->id] ?? '',
                'topics' => $topics,
                'hastopics' => (bool) $topics,
                'time' => (int) $post->timepublished,
                'date' => userdate($post->timepublished, get_string('strftimedate', 'langconfig')),
                'isodate' => date('c', $post->timepublished),
            ];
        }
        return $cards;
    }
}
