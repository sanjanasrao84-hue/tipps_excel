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
 * The site's video provider choice, the calls to the Gumlet API and the signed player addresses.
 *
 * Every tenant is a site with its own database, so these settings are the tenant's own. A tenant on the shared Gumlet
 * account gets its credentials from config-local.php ($CFG->filter_gumlet_shared) instead of its settings page.
 * The keys never leave the server: the browser only gets upload links and signed player addresses.
 *
 * @package    filter_gumlet
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {

    /** @var string API base. */
    const API = 'https://api.gumlet.com/v1/';

    /** @var string Player host. */
    const PLAYER = 'https://play.gumlet.io';

    /** @var string What a video id may look like (no delimiters). */
    const ID = '[A-Za-z0-9_-]{10,64}';

    /** @var string[] All credentials. */
    const CREDENTIALS = ['apikey', 'workspaceid', 'signsecret', 'orgid', 'drmsecret'];

    /** @var string[] Credentials the settings page stores encrypted. */
    const SECRETS = ['apikey', 'signsecret', 'drmsecret'];

    /** @var string[] Credentials without which Gumlet cannot be used. */
    const REQUIRED = ['apikey', 'workspaceid', 'signsecret'];

    /**
     * Whether new videos of this site are added with Gumlet. VdoCipher is the default.
     *
     * @return bool
     */
    public static function is_selected(): bool {
        return get_config('filter_gumlet', 'provider') === 'gumlet';
    }

    /**
     * Whether this site uses the shared Gumlet account set up in config-local.php.
     *
     * @return bool
     */
    public static function is_shared(): bool {
        global $CFG;
        return !empty($CFG->filter_gumlet_shared);
    }

    /**
     * One of the credentials.
     *
     * @param string $name one of {@see self::CREDENTIALS}
     * @return string empty when it is not set
     */
    private static function credential(string $name): string {
        global $CFG;
        if (self::is_shared()) {
            return trim((string)($CFG->filter_gumlet_shared[$name] ?? ''));
        }
        $value = trim((string)get_config('filter_gumlet', $name));
        if ($value === '' || !in_array($name, self::SECRETS, true)) {
            return $value;
        }
        try {
            return \core\encryption::decrypt($value);
        } catch (\moodle_exception $e) {
            // The encryption key in the data folder is not the one the value was saved with.
            debugging("filter_gumlet: cannot read $name: " . $e->getMessage(), DEBUG_DEVELOPER);
            return '';
        }
    }

    /**
     * The required credentials that are not set.
     *
     * @return string[]
     */
    public static function missing_credentials(): array {
        return array_values(array_filter(self::REQUIRED, fn($name) => self::credential($name) === ''));
    }

    /**
     * Whether the required credentials are set.
     *
     * @return bool
     */
    public static function is_configured(): bool {
        return !self::missing_credentials();
    }

    /**
     * Forget the cached videos; called when a credential changes.
     */
    public static function purge_cache(): void {
        \cache::make('filter_gumlet', 'assets')->purge();
    }

    /**
     * Send a request to the API.
     *
     * @param string $method GET or POST
     * @param string $path path below {@see self::API}, query string included
     * @param array $body JSON body of a POST
     * @param int $timeout seconds
     * @return array [HTTP status (0: no usable answer), decoded response, error message]
     */
    private static function send(string $method, string $path, array $body = [], int $timeout = 30): array {
        global $CFG;
        // The curl class is not autoloaded, and not every page has loaded filelib before filtering text.
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->setHeader([
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer ' . self::credential('apikey'),
        ]);
        $options = ['CURLOPT_TIMEOUT' => $timeout, 'CURLOPT_CONNECTTIMEOUT' => 5];
        $response = $method === 'POST'
            ? $curl->post(self::API . $path, json_encode($body), $options)
            : $curl->get(self::API . $path, [], $options);
        if ($curl->get_errno()) {
            return [0, [], (string)$curl->error ?: 'No connection'];
        }
        $code = (int)($curl->get_info()['http_code'] ?? 0);
        $data = json_decode((string)$response, true);
        if ($code < 200 || $code >= 300) {
            $message = is_array($data) ? ($data['error']['message'] ?? $data['message'] ?? '') : '';
            return [$code, [], is_string($message) && $message !== '' ? $message : "HTTP $code"];
        }
        return is_array($data) ? [$code, $data, ''] : [0, [], 'Invalid JSON'];
    }

    /**
     * Send a request that must succeed.
     *
     * @param string $method GET or POST
     * @param string $path
     * @param array $body
     * @return array decoded response
     * @throws \moodle_exception when the call fails
     */
    private static function request(string $method, string $path, array $body = []): array {
        if (!self::is_selected() || !self::is_configured()) {
            throw new \moodle_exception('notconfigured', 'filter_gumlet');
        }
        [$code, $data, $error] = self::send($method, $path, $body);
        if ($error !== '') {
            $reason = match (true) {
                $code === 0 => 'error_connection',
                $code === 401, $code === 403 => 'error_account',
                $code === 429 => 'error_busy',
                $code >= 500 => 'error_server',
                default => 'apierror',
            };
            // What Gumlet says is for administrators (connection status, debugging), not for teachers.
            throw new \moodle_exception($reason, 'filter_gumlet', '', null, $error);
        }
        return $data;
    }

    /**
     * The configured workspace as Gumlet reports it.
     *
     * Only these two values are passed on: Gumlet's answer also holds the signing secret.
     *
     * @return array|null ['name' => string, 'signedurl' => bool], null when the API key cannot see the workspace
     * @throws \moodle_exception when the call fails
     */
    public static function get_workspace(): ?array {
        $data = self::request('GET', 'video/workspaces?page_size=200');
        foreach ($data['all_sources'] ?? [] as $workspace) {
            if (($workspace['id'] ?? '') === self::credential('workspaceid')) {
                return [
                    'name' => (string)($workspace['name'] ?? ''),
                    'signedurl' => !empty($workspace['video_protection']['signed_url']),
                ];
            }
        }
        return null;
    }

    /**
     * Search the workspace's videos by title, newest first.
     *
     * @param string $query text in the title; empty lists the newest videos
     * @param int $limit
     * @return array[] ['videoid', 'title', 'status', 'length' => seconds, 'poster' => URL or '']
     */
    public static function search_videos(string $query, int $limit = 20): array {
        $params = ['page_size' => max(1, min(100, $limit))];
        if ($query !== '') {
            $params['title'] = $query;
        }
        $workspaceid = self::credential('workspaceid');
        $data = self::request('GET', 'video/assets/list/' . rawurlencode($workspaceid) . '?' .
            http_build_query($params, '', '&', PHP_QUERY_RFC3986));
        $videos = [];
        foreach ($data['all_assets'] ?? [] as $asset) {
            $id = (string)($asset['asset_id'] ?? '');
            $status = clean_param(strtolower((string)($asset['status'] ?? '')), PARAM_ALPHANUMEXT);
            // Not another workspace's, whatever the API returns, and not an upload whose file never arrived.
            if (!self::is_id($id) || ($asset['workspace_id'] ?? '') !== $workspaceid || $status === 'upload-pending') {
                continue;
            }
            $thumbnails = (array)($asset['output']['thumbnail_url'] ?? []);
            $videos[] = [
                'videoid' => $id,
                'title' => clean_param((string)($asset['input']['title'] ?? ''), PARAM_TEXT),
                'status' => $status,
                'length' => (int)round((float)($asset['input']['duration'] ?? 0)),
                'poster' => clean_param((string)(reset($thumbnails) ?: ''), PARAM_URL),
            ];
        }
        return $videos;
    }

    /**
     * Create an empty video and get the link the browser sends its file to.
     *
     * The video is tagged with the site's host name, so it can be recognised in Gumlet.
     *
     * @param string $title
     * @return array ['videoid' => string, 'uploadlink' => string]
     */
    public static function create_upload(string $title): array {
        global $CFG;
        $body = [
            'workspace_id' => self::credential('workspaceid'),
            'format' => 'ABR',
            'title' => $title,
            'tag' => [(string)parse_url($CFG->wwwroot, PHP_URL_HOST)],
        ];
        if (get_config('filter_gumlet', 'drm')) {
            $body['enable_drm'] = true;
        }
        $data = self::request('POST', 'video/assets/upload', $body);
        $videoid = (string)($data['asset_id'] ?? '');
        $link = (string)($data['upload_url'] ?? '');
        if (!self::is_id($videoid) || !str_starts_with($link, 'https://')) {
            throw new \moodle_exception('apierror', 'filter_gumlet', '', 'Unexpected response');
        }
        return ['videoid' => $videoid, 'uploadlink' => $link];
    }

    /**
     * Whether a text is formed like a video id.
     *
     * @param string $id
     * @return bool
     */
    private static function is_id(string $id): bool {
        return (bool)preg_match('/^' . self::ID . '$/D', $id);
    }

    /**
     * A video of the configured workspace.
     *
     * A ready video is looked up once a day, any other again after half a minute (streamable, unknown: a minute). When Gumlet cannot be reached, what
     * is known of a ready video is used, so playback does not depend on the API answering.
     *
     * @param string $videoid
     * @return array|null ['title', 'status', 'drm' => bool, 'width', 'height', 'streamable' => bool], null when the video is not in this
     *      site's workspace, does not exist or cannot be looked up now
     */
    public static function get_video(string $videoid): ?array {
        if (!self::is_id($videoid) || !self::is_configured()) {
            return null;
        }
        $cache = \cache::make('filter_gumlet', 'assets');
        $video = $cache->get($videoid);
        if (!is_array($video) || $video['refresh'] < time()) {
            [$code, $data] = self::send('GET', 'video/assets/' . $videoid, [], 12);
            $answered = $code >= 200 && $code < 300;
            if ($answered) {
                $video = [
                    'workspaceid' => (string)($data['workspace_id'] ?? ''),
                    'title' => clean_param((string)($data['input']['title'] ?? ''), PARAM_TEXT),
                    'status' => clean_param(strtolower((string)($data['status'] ?? '')), PARAM_ALPHANUMEXT),
                    'drm' => !empty($data['input']['transformations']['drm']),
                    'width' => (int)($data['input']['width'] ?? 0),
                    'height' => (int)($data['input']['height'] ?? 0),
                ];
                $processing = !in_array($video['status'], ['', 'ready', 'errored', 'deleted', 'upload-pending'], true);
                $video['streamable'] = $video['status'] === 'ready'
                    || ($processing && self::is_streamable($video['workspaceid'], $videoid));
            } else if ($code === 400 || $code === 404 || !is_array($video) || $video['status'] !== 'ready') {
                $video = ['workspaceid' => '', 'status' => ''];
            }
            $video['refresh'] = time() + match (true) {
                $answered && $video['status'] === 'ready' => DAYSECS,
                !empty($processing) && !$video['streamable'] => 30,
                default => MINSECS,
            };
            $cache->set($videoid, $video);
        }
        // Checked on every use, not only when cached: the workspace in the settings may have changed since.
        if ($video['workspaceid'] === '' || $video['workspaceid'] !== self::credential('workspaceid')) {
            return null;
        }
        unset($video['workspaceid'], $video['refresh']);
        return $video;
    }

    /**
     * Whether a video that Gumlet is still processing can be watched already.
     *
     * Gumlet has one quality ready long before it has made all of them and calls the video ready. Its API does not tell,
     * so this looks whether the stream lists a quality that is complete (has an end).
     * ponytail: the address is not signed, so with Signed URL on this may stay false, and students wait until the video
     * is ready. Sign it once that can be tried with a real secret.
     *
     * @param string $workspaceid
     * @param string $videoid
     * @return bool
     */
    private static function is_streamable(string $workspaceid, string $videoid): bool {
        $base = 'https://video.gumlet.io/' . rawurlencode($workspaceid) . "/$videoid/";
        $get = function (string $file) use ($base): string {
            $curl = new \curl();
            $text = (string)$curl->get($base . $file, [], ['CURLOPT_TIMEOUT' => 5, 'CURLOPT_CONNECTTIMEOUT' => 3]);
            return !$curl->get_errno() && (int)($curl->get_info()['http_code'] ?? 0) === 200 ? $text : '';
        };
        return preg_match('/^#EXT-X-STREAM-INF:[^\r\n]*\s+([\w.-]+\.m3u8\S*)/m', $get('main.m3u8'), $quality)
            && str_contains($get($quality[1]), '#EXT-X-ENDLIST');
    }

    /**
     * Proof that the filter showed the current user a video in a context, for asking for its player later.
     *
     * @param int $contextid
     * @param string $videoid
     * @return string
     */
    public static function wait_token(int $contextid, string $videoid): string {
        global $USER;
        return hash_hmac('sha256', "wait/$contextid/$videoid/$USER->id", self::credential('apikey'));
    }

    /**
     * The player address of a video, valid for the time set in the settings.
     *
     * @param string $videoid
     * @param bool $drm whether the video is DRM protected
     * @param string $watermark text shown over the video
     * @return string|null null when the video needs DRM credentials that are not set
     */
    public static function player_url(string $videoid, bool $drm, string $watermark): ?string {
        $drmkeys = null;
        if ($drm) {
            $drmkeys = ['orgid' => self::credential('orgid'), 'secret' => self::credential('drmsecret')];
            if (in_array('', $drmkeys, true)) {
                return null;
            }
        }
        $lifetime = (int)get_config('filter_gumlet', 'linklifetime') ?: 4 * HOURSECS;
        return self::sign_player_url($videoid, self::credential('signsecret'), time() + $lifetime, $watermark, $drmkeys);
    }

    /**
     * Sign a player address the way Gumlet documents it (Video Protection, "Signed URL"; DRM, "Generate Token").
     *
     * The signature is the HMAC-SHA1 of path and query string, so neither the watermark nor the expiry can be changed.
     * Both secrets are the base64 text of the actual key.
     *
     * @param string $videoid
     * @param string $secret signed URL secret
     * @param int $expires timestamp
     * @param string $watermark
     * @param array|null $drm ['orgid', 'secret'] for a DRM protected video
     * @return string
     */
    public static function sign_player_url(string $videoid, string $secret, int $expires, string $watermark = '',
            ?array $drm = null): string {
        $params = [];
        if ($watermark !== '') {
            $params['watermark_text'] = $watermark;
        }
        if ($drm) {
            // The DRM expiry is in milliseconds, the one of the signed address in seconds.
            $milliseconds = $expires * 1000;
            $params['token'] = hash_hmac('sha1', "/{$drm['orgid']}/$videoid?expires=$milliseconds",
                (string)base64_decode($drm['secret']));
            $params['expires'] = $milliseconds;
        }
        $path = "/embed/$videoid?" . ($params ? http_build_query($params, '', '&', PHP_QUERY_RFC3986) . '&' : '');
        $token = hash_hmac('sha1', $path . "signed_expires=$expires", (string)base64_decode($secret));
        return self::PLAYER . $path . "signed_token=$token&signed_expires=$expires";
    }
}
