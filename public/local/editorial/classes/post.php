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
 * course or of the site. Everybody reads the published ones, visitors too. Administrators write them, and the people an
 * administrator has given the permission to (writers.php), who change and delete only their own. People with the role Feed editor
 * (editor_role) write, and change and delete every post.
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
        'image' => 'fa-image',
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
     * Whether the current user may change every post and choose who writes: administrators only.
     *
     * @return bool
     */
    public static function can_manage(): bool {
        return isloggedin() && is_siteadmin();
    }

    /**
     * Whether the current user may change and delete every post: administrators and people with the role Feed editor.
     *
     * @return bool
     */
    public static function can_edit_all(): bool {
        global $USER;
        // A site does not know the class before its upgrade has run.
        return self::can_manage() || (isloggedin() && !isguestuser() && class_exists(editor_role::class)
            && editor_role::has((int) $USER->id));
    }

    /**
     * Whether the current user may write in the feed: administrators, feed editors and the people an administrator gave the
     * permission to.
     *
     * @return bool
     */
    public static function can_write(): bool {
        global $USER;
        return self::can_edit_all() ||
            (isloggedin() && !isguestuser() && in_array((int) $USER->id, self::writers(), true));
    }

    /**
     * Whether the current user may read the feed. The one place that decides it: Home, the feed's pages and files, the
     * starred posts and the landing page all ask here (published(), count() and get() give nothing without it).
     *
     * While no subscription plan includes the feed (the tick box on local_lmssub's plan form) it is for everybody, visitors
     * too. Once a plan does: the subscribers of such a plan, the administrators and the people who write in the feed.
     *
     * @return bool
     */
    public static function can_read(): bool {
        global $USER;
        // ponytail: no cache, two small queries a call; a request cache if Home ever gets slow.
        $plans = '\local_lmssub\access_engine';
        if (!class_exists($plans) || !$plans::feed_sold() || self::can_write()) {
            return true;
        }
        return isloggedin() && !isguestuser() && $plans::has_feed((int) $USER->id);
    }

    /**
     * Stops a page of the feed for someone who may not read it (can_read()): visitors log in first, the others are told
     * that the feed comes with a subscription plan, with a button to the plans. Call it once the page has its address.
     *
     * @return void
     */
    public static function require_read(): void {
        global $OUTPUT, $PAGE;
        if (self::can_read()) {
            return;
        }
        require_login(null, false);
        $title = get_string('pluginname', 'local_editorial');
        $PAGE->set_pagelayout('standard');
        $PAGE->set_title($title);
        $PAGE->set_heading($title);
        echo $OUTPUT->header();
        echo $OUTPUT->notification(get_string('feedlocked', 'local_editorial'), \core\output\notification::NOTIFY_INFO, false);
        echo $OUTPUT->single_button(new moodle_url('/local/lmssub/index.php'), get_string('feedlocked_plans', 'local_editorial'),
            'get', ['type' => \single_button::BUTTON_PRIMARY]);
        echo $OUTPUT->footer();
        exit;
    }

    /**
     * Whether the current user may change or delete a post: administrators and feed editors every one, other writers their own.
     *
     * @param stdClass $post
     * @return bool
     */
    public static function can_edit(stdClass $post): bool {
        global $USER;
        return self::can_edit_all() || (self::can_write() && (int) $post->userid === (int) $USER->id);
    }

    /**
     * The people who may write besides the administrators and the feed editors. A list of its own and not a capability, so that nobody but an
     * administrator can give the permission (managers can assign roles).
     *
     * @return int[] User ids
     */
    public static function writers(): array {
        return array_map('intval', array_filter(explode(',', (string) get_config('local_editorial', 'writers'))));
    }

    /**
     * Sets who may write besides the administrators.
     *
     * @param int[] $userids The whole list; deleted users and the guest are left out.
     * @return void
     */
    public static function set_writers(array $userids): void {
        global $CFG, $DB;
        if (!self::can_manage()) {
            throw new \moodle_exception('error_adminonly', 'local_editorial');
        }
        $ids = [];
        if ($userids) {
            [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $params['guest'] = $CFG->siteguest;
            $ids = $DB->get_fieldset_select('user', 'id', "deleted = 0 AND id <> :guest AND id $in", $params);
        }
        $old = (string) get_config('local_editorial', 'writers');
        $new = implode(',', $ids);
        if ($new !== $old) {
            set_config('writers', $new, 'local_editorial');
            add_to_config_log('writers', $old, $new, 'local_editorial');
        }
    }

    /**
     * Prepares a page for writers: for administrators in Site administration, for others a page of the site.
     *
     * @param moodle_url $url
     * @return void
     */
    public static function setup_page(moodle_url $url): void {
        global $PAGE;
        require_login(null, false);
        if (!self::can_write()) {
            throw new \moodle_exception('error_cannotwrite', 'local_editorial');
        }
        if (self::can_manage()) {
            admin_externalpage_setup('local_editorial', '', null, $url);
            return;
        }
        $title = get_string('pluginname', 'local_editorial');
        $PAGE->set_context(context_system::instance());
        $PAGE->set_url($url);
        $PAGE->set_pagelayout('standard');
        $PAGE->set_title($title);
        $PAGE->set_heading($title);
        $PAGE->navbar->add($title, new moodle_url('/local/editorial/index.php'));
        $PAGE->navbar->add(get_string('manage', 'local_editorial'), new moodle_url('/local/editorial/manage.php'));
    }

    /**
     * Options of the editor in the form.
     *
     * @return array
     */
    public static function editor_options(): array {
        global $CFG;
        require_once($CFG->libdir . '/formslib.php'); // EDITOR_UNLIMITED_FILES.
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
        return $post && ((self::is_public($post) && self::can_read()) || self::can_edit($post)) ? $post : null;
    }

    /**
     * Published posts, the newest first. None for someone who may not read the feed (can_read()).
     *
     * @param int $limit
     * @param int $offset
     * @param string[] $kinds Only these; none: every kind.
     * @return stdClass[]
     */
    public static function published(int $limit, int $offset = 0, array $kinds = []): array {
        global $DB;
        if (!self::can_read()) {
            return [];
        }
        [$where, $params] = self::public_sql($kinds);
        return $DB->get_records_select(self::TABLE, $where, $params, 'timepublished DESC, id DESC', '*', $offset, $limit);
    }

    /**
     * How many posts are out. None for someone who may not read the feed (can_read()).
     *
     * @param string[] $kinds
     * @return int
     */
    public static function count(array $kinds = []): int {
        global $DB;
        if (!self::can_read()) {
            return 0;
        }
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
     * Saves what form\post_form sent, with its files.
     *
     * @param stdClass $data
     * @param int $id 0: a new post
     * @return int The post's id.
     */
    public static function save_form(stdClass $data, int $id = 0): int {
        global $CFG, $DB;
        require_once($CFG->libdir . '/filelib.php');
        $context = context_system::instance();
        $haslink = in_array($data->kind, ['video', 'link'], true);
        $record = (object) ['id' => $id, 'kind' => $data->kind, 'title' => $data->title, 'summary' => $data->summary ?? '',
            'url' => $haslink ? trim($data->url ?? '') : '', 'published' => (int) $data->published,
            'topics' => $data->topics ?? []];
        if (!empty($data->timepublished)) {
            $record->timepublished = $data->timepublished;
        }
        $newid = self::save($record);
        // The files need the post's id.
        $data->id = $newid;
        $data = file_postupdate_standard_editor($data, 'content', self::editor_options(), $context, 'local_editorial', 'content',
            $newid);
        $data = file_postupdate_standard_filemanager($data, 'image', self::image_options(), $context, 'local_editorial', 'image',
            $newid);
        $DB->update_record(self::TABLE, ['id' => $newid, 'content' => $data->content, 'contentformat' => $data->contentformat]);
        return $newid;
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
     * The first picture in the text of posts, for a card without a picture of its own.
     *
     * @param int[] $ids
     * @return string[] id => address
     */
    private static function text_images(array $ids): array {
        $images = [];
        $context = context_system::instance();
        foreach ($ids as $id) {
            foreach (get_file_storage()->get_area_files($context->id, 'local_editorial', 'content', $id, 'id', false) as $file) {
                if (str_starts_with((string) $file->get_mimetype(), 'image/')) {
                    $images[$id] = moodle_url::make_pluginfile_url($context->id, 'local_editorial', 'content', $id,
                        $file->get_filepath(), $file->get_filename())->out(false);
                    break;
                }
            }
        }
        return $images;
    }

    /**
     * Tabs above the two forms, for administrators: a post of the feed (edit.php) or a system update (system.php).
     * Others write only in the feed: no tabs.
     *
     * @param string $current feed or system
     * @return string HTML
     */
    public static function write_tabs(string $current): string {
        if (!self::can_manage()) {
            return '';
        }
        $tabs = '';
        foreach (['feed' => ['edit.php', 'addpost'], 'system' => ['system.php', 'addsystem']] as $key => [$page, $label]) {
            $tabs .= \html_writer::link(new moodle_url('/local/editorial/' . $page), get_string($label, 'local_editorial'),
                ['class' => 'led-tab'] + ($key === $current ? ['aria-current' => 'page'] : []));
        }
        return \html_writer::div(\html_writer::tag('nav', $tabs, ['class' => 'led-tabs',
            'aria-label' => get_string('whattowrite', 'local_editorial')]), 'led mb-4');
    }

    /**
     * What a post shows in the feed itself, without opening the post (template social): the player of a video, the whole
     * picture, or the way to the page of a link. Players are plain frames the browser loads when they come into view.
     *
     * @param stdClass $post
     * @param string $image The post's picture
     * @return array|null Null: nothing of the kind.
     */
    public static function media(stdClass $post, string $image): ?array {
        $name = trim(strip_tags(format_string($post->title, true, ['context' => context_system::instance()])));
        if ($post->kind === 'image') {
            return $image === '' ? null : ['picture' => $image, 'name' => $name];
        }
        $url = trim((string) $post->url);
        if (!in_array($post->kind, ['video', 'link'], true) || !preg_match('~^https?://~i', $url)) {
            return null;
        }
        if ($post->kind === 'video') {
            $youtube = '~^https?://(?:(?:www\.|m\.)?youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)'
                . '([\w-]{11})(?![\w-])~i';
            if (preg_match($youtube, $url, $match)) {
                return ['frame' => 'https://www.youtube-nocookie.com/embed/' . $match[1], 'name' => $name,
                    'tall' => str_contains($url, '/shorts/')];
            }
            if (preg_match('~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)~i', $url, $match)) {
                return ['frame' => 'https://player.vimeo.com/video/' . $match[1] . '?dnt=1', 'name' => $name];
            }
            if (preg_match('~\.(mp4|m4v|webm|ogv|mov)$~i', (string) parse_url($url, PHP_URL_PATH))) {
                return ['file' => $url, 'name' => $name];
            }
        }
        return ['open' => $url, 'host' => (string) parse_url($url, PHP_URL_HOST), 'name' => $name];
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
        global $SITE;
        $context = context_system::instance();
        $sitename = format_string($SITE->shortname, true, ['context' => $context]);
        $covers = '\theme_eadtraining\local\update_cover';
        $ids = array_map(fn($post) => (int) $post->id, array_values($posts));
        $images = self::images($ids);
        $textimages = self::text_images(array_diff($ids, array_keys($images)));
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
            $media = self::media($post, $images[$post->id] ?? '');
            $preview = $images[$post->id] ?? $textimages[$post->id] ?? '';
            $title = format_string($post->title, true, ['context' => $context]);
            // An article or a link without a picture gets a drawn cover (theme_eadtraining).
            $cover = $preview;
            if ($cover === '' && in_array($post->kind, ['blog', 'link'], true) && method_exists($covers, 'url')) {
                $cover = $covers::url(self::key((int) $post->id), $title, $post->kind, array_column($topics, 'key'));
            }
            $cards[] = [
                'id' => (int) $post->id,
                'key' => self::key((int) $post->id),
                'kind' => $post->kind,
                'kindlabel' => get_string('kind_' . $post->kind, 'local_editorial'),
                'icon' => self::KINDS[$post->kind],
                'title' => $title,
                'summary' => shorten_text($summary, self::EXCERPT),
                'url' => self::url((int) $post->id)->out(false),
                'image' => $images[$post->id] ?? '',
                // For the feed (template social): also a picture from the text. photo: the cover of an article, not beside a
                // player, the whole picture or a link (cover).
                'preview' => $preview,
                'media' => $media ?? false,
                'photo' => $media ? '' : $cover,
                'cover' => $cover,
                'sitename' => $sitename,
                'when' => userdate($post->timepublished, get_string('strftimedate', 'langconfig')),
                'wholeimage' => $post->kind === 'image',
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
