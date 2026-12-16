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

namespace filter_gumlet;

/**
 * Turns [gumlet id="..."] into the Gumlet player.
 *
 * @package    filter_gumlet
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text_filter extends \core_filters\text_filter {

    /** @var string The shortcode; the quotes may come HTML-encoded. */
    const SHORTCODE = '/\[gumlet\s+id\s*=\s*(?:"|\'|&quot;|&#0?39;)?(' . api::ID . ')(?:"|\'|&quot;|&#0?39;)?\s*\]/';

    #[\Override]
    public function filter($text, array $options = []) {
        if (!is_string($text) || strpos($text, '[gumlet ') === false) {
            return $text;
        }
        return preg_replace_callback(self::SHORTCODE, fn($matches) => $this->player($matches[1]), $text);
    }

    /**
     * The player of a video, or a message in its place.
     *
     * Videos already in courses play whichever provider is selected for new ones.
     *
     * @param string $videoid
     * @return string HTML
     */
    public function player(string $videoid): string {
        global $PAGE;
        if (!self::can_watch($this->context)) {
            return $this->message('videoonlyinactivity');
        }
        [$url, $problem, $video] = self::resolve($videoid);
        if ($problem === 'videoprocessing') {
            // The script puts the player here when the video is ready. The link is for when it cannot: an empty address
            // is the page itself.
            $PAGE->requires->js_call_amd('filter_gumlet/waiting', 'init');
            return \html_writer::span(get_string($problem, 'filter_gumlet') . ' ' .
                \html_writer::link('', get_string('checkagain', 'filter_gumlet'), ['class' => 'btn btn-sm btn-primary ms-2']),
                'gumlet-message d-block alert alert-info', [
                    'data-gumlet-wait' => $videoid,
                    'data-contextid' => $this->context->id,
                    'data-token' => api::wait_token($this->context->id, $videoid),
                    'role' => 'status',
                ]);
        }
        if ($problem !== '') {
            return $this->message($problem);
        }
        $ratio = $video['width'] > 0 && $video['height'] > 0 ? "{$video['width']} / {$video['height']}" : '16 / 9';
        return \html_writer::tag('iframe', '', [
            'src' => $url,
            'class' => 'gumlet-player',
            'title' => $video['title'] !== '' ? $video['title'] : get_string('video', 'filter_gumlet'),
            'style' => "display: block; width: 100%; max-width: 1280px; max-height: 100vh; aspect-ratio: $ratio; border: 0;",
            'allow' => 'encrypted-media; autoplay; fullscreen; picture-in-picture',
            'allowfullscreen' => 'allowfullscreen',
            'referrerpolicy' => 'origin',
        ]);
    }

    /**
     * Whether the current user may watch videos in texts of a context.
     *
     * Moodle has checked the access to an activity before it shows the texts in it. Course and section descriptions
     * and blocks can also be seen by people who are not in the course (course list, enrolment page), so there the user
     * must be enrolled or allowed to enter the course without enrolment. Outside courses nobody can.
     *
     * @param \context $context
     * @return bool
     */
    private static function can_watch(\context $context): bool {
        if (!isloggedin() || isguestuser()) {
            return false;
        }
        if ($context->contextlevel == CONTEXT_MODULE) {
            return true;
        }
        $coursecontext = $context->get_course_context(false);
        // Everybody counts as enrolled in the site course (the front page).
        return $coursecontext && $coursecontext->instanceid != SITEID
            && (is_enrolled($coursecontext, null, '', true) || has_capability('moodle/course:view', $coursecontext));
    }

    /**
     * The player address of a video for the current user, or why it cannot be played now.
     *
     * The caller checks that the user may watch it.
     *
     * @param string $videoid
     * @return array [address or '', string identifier of the problem or '', video as {@see api::get_video()} gives it]
     */
    public static function resolve(string $videoid): array {
        if (!api::is_configured()) {
            return ['', 'notconfigured', null];
        }
        $video = api::get_video($videoid);
        if (!$video || in_array($video['status'], ['errored', 'deleted'], true)) {
            return ['', 'videounavailable', $video];
        }
        if ($video['status'] !== 'ready' && empty($video['streamable'])) {
            // Waiting for a file that never came is not processing: the upload has to be done again.
            return ['', $video['status'] === 'upload-pending' ? 'videonotuploaded' : 'videoprocessing', $video];
        }
        $url = api::player_url($videoid, $video['drm'], self::watermark());
        return $url === null ? ['', 'drmnotconfigured', $video] : [$url, '', $video];
    }

    /**
     * The watermark text of the current user.
     *
     * @return string
     */
    private static function watermark(): string {
        global $USER;
        $text = trim((string)get_config('filter_gumlet', 'watermark'));
        return \core_text::substr(strtr($text, [
            '{name}' => fullname($USER),
            '{email}' => $USER->email,
            '{username}' => $USER->username,
            '{id}' => $USER->id,
        ]), 0, 250);
    }

    /**
     * A message shown in place of a video.
     *
     * @param string $identifier
     * @return string HTML
     */
    private function message(string $identifier): string {
        return \html_writer::span(get_string($identifier, 'filter_gumlet'), 'gumlet-message');
    }
}
