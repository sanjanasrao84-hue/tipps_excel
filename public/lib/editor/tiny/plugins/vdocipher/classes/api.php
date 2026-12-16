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

namespace tiny_vdocipher;

/**
 * Calls to the VdoCipher server API with the API secret key configured for filter_vdocipher.
 *
 * The key never leaves the server: the browser only gets the one-time upload policy for a single video.
 *
 * @package    tiny_vdocipher
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {

    /** @var string API base. */
    const API = 'https://dev.vdocipher.com/api/';

    /** @var string[] Fields of the upload policy the browser posts with the file, in order. */
    const UPLOAD_FIELDS = ['key', 'x-amz-credential', 'x-amz-algorithm', 'x-amz-date', 'policy', 'x-amz-signature'];

    /**
     * Whether filter_vdocipher is installed and has a valid API key.
     *
     * The filter need not be enabled here: the shortcode is still stored, and the admin may enable it later.
     *
     * @return bool
     */
    public static function is_configured(): bool {
        if (\core_component::get_component_directory('filter_vdocipher') === null) {
            return false;
        }
        return strlen((string)get_config('filter_vdocipher', 'csk')) === 64;
    }

    /**
     * Send a request to the API.
     *
     * @param string $method GET, PUT or POST
     * @param string $path path below {@see self::API}, query string included
     * @param array|null $body JSON body
     * @return array decoded response
     * @throws \moodle_exception when the call fails
     */
    private static function request(string $method, string $path, ?array $body = null): array {
        global $CFG;
        if (!self::is_configured()) {
            throw new \moodle_exception('notconfigured', 'tiny_vdocipher');
        }
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->setHeader([
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Apisecret ' . get_config('filter_vdocipher', 'csk'),
        ]);
        $options = ['CURLOPT_TIMEOUT' => 30, 'CURLOPT_CONNECTTIMEOUT' => 10];
        $url = self::API . $path;
        $payload = $body === null ? '' : json_encode($body);
        switch ($method) {
            case 'PUT':
                $response = $curl->put($url, $payload, $options);
                break;
            case 'POST':
                $response = $curl->post($url, $payload, $options);
                break;
            default:
                $response = $curl->get($url, [], $options);
        }
        $code = (int)($curl->get_info()['http_code'] ?? 0);
        if ($curl->get_errno() || $code < 200 || $code >= 300) {
            $data = json_decode((string)$response, true);
            $message = is_array($data) && !empty($data['message']) ? $data['message'] : ($curl->error ?: "HTTP $code");
            throw new \moodle_exception('apierror', 'tiny_vdocipher', '', null, $message);
        }
        $data = json_decode((string)$response, true);
        if (!is_array($data)) {
            throw new \moodle_exception('apierror', 'tiny_vdocipher', '', null, 'Invalid JSON');
        }
        return $data;
    }

    /**
     * The tag every video uploaded from this site gets: the site's host name, which tells the tenants apart.
     *
     * @return string
     */
    public static function site_tag(): string {
        global $CFG;
        return (string)parse_url($CFG->wwwroot, PHP_URL_HOST);
    }

    /**
     * Search the account's videos by title or id, newest first.
     *
     * Unless the setting searchscope is 'all', only this site's videos (tagged with {@see self::site_tag()}) are
     * searched, so a tenant does not see the videos of the others in the shared account.
     *
     * @param string $query text in the title or the id; empty lists the newest videos
     * @param int $limit at most 40, the API's maximum
     * @return array[] ['videoid', 'title', 'status', 'length' => seconds, 'poster' => URL or '', 'uploaded' => timestamp]
     */
    public static function search_videos(string $query, int $limit = 20): array {
        $params = ['page' => 1, 'limit' => max(1, min(40, $limit))];
        if ($query !== '') {
            $params['q'] = $query;
        }
        if (get_config('tiny_vdocipher', 'searchscope') !== 'all') {
            $params['tags'] = self::site_tag();
        }
        $data = self::request('GET', 'videos?' . http_build_query($params, '', '&'));
        $videos = [];
        foreach ($data['rows'] ?? [] as $row) {
            $id = (string)($row['id'] ?? '');
            if (!preg_match('/^[A-Za-z0-9]{32}$/', $id)) {
                continue;
            }
            // The smallest poster that is still at least 160 px wide, or else the widest there is.
            $poster = '';
            $posters = array_filter($row['posters'] ?? [], fn($p) => !empty($p['posterUrl']));
            usort($posters, fn($a, $b) => (int)($a['width'] ?? 0) <=> (int)($b['width'] ?? 0));
            foreach ($posters as $p) {
                $poster = (string)$p['posterUrl'];
                if ((int)($p['width'] ?? 0) >= 160) {
                    break;
                }
            }
            $videos[] = [
                'videoid' => $id,
                'title' => (string)($row['title'] ?? ''),
                'status' => strtolower((string)($row['status'] ?? '')),
                'length' => (int)($row['length'] ?? 0),
                'poster' => $poster,
                'uploaded' => (int)($row['upload_time'] ?? 0),
            ];
        }
        return $videos;
    }

    /**
     * Create an empty video and get the policy the browser uploads its file with.
     *
     * The video is put in the folder set in the plugin settings, and tagged with the site's host name (so the videos
     * of each tenant can be told apart in the shared account) and the optional tag from the settings.
     *
     * @param string $title
     * @return array ['videoid' => string, 'uploadlink' => string, 'fields' => [name => value]]
     */
    public static function create_upload(string $title): array {
        $query = ['title' => $title];
        $folderid = trim((string)get_config('tiny_vdocipher', 'folderid'));
        if ($folderid !== '') {
            $query['folderId'] = $folderid;
        }
        $data = self::request('PUT', 'videos?' . http_build_query($query, '', '&'));
        $payload = $data['clientPayload'] ?? null;
        $videoid = (string)($data['videoId'] ?? '');
        if (!is_array($payload) || empty($payload['uploadLink']) || !preg_match('/^[A-Za-z0-9]+$/', $videoid)) {
            throw new \moodle_exception('apierror', 'tiny_vdocipher', '', null, 'Unexpected response');
        }
        $fields = [];
        foreach (self::UPLOAD_FIELDS as $name) {
            if (isset($payload[$name])) {
                $fields[$name] = (string)$payload[$name];
            }
        }

        // Tags cannot be given on creation. Failing to tag must not stop the upload.
        $tags = array_filter([self::site_tag(), trim((string)get_config('tiny_vdocipher', 'tag'))]);
        try {
            self::request('POST', 'videos/tags', ['videos' => [$videoid], 'tags' => array_values($tags)]);
        } catch (\moodle_exception $e) {
            debugging('VdoCipher tagging failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }

        return ['videoid' => $videoid, 'uploadlink' => (string)$payload['uploadLink'], 'fields' => $fields];
    }

    /**
     * Title and status of a video, cached for a few minutes.
     *
     * @param string $videoid
     * @return array|null ['title' => string, 'status' => lower case status], null when VdoCipher does not know the video
     */
    public static function get_video(string $videoid): ?array {
        if (!preg_match('/^[A-Za-z0-9]{32}$/', $videoid)) {
            return null;
        }
        $cache = \cache::make('tiny_vdocipher', 'videos');
        $cached = $cache->get($videoid);
        if ($cached !== false) {
            return $cached ?: null;
        }
        try {
            $data = self::request('GET', 'videos/' . $videoid);
            $video = ['title' => (string)($data['title'] ?? ''), 'status' => strtolower((string)($data['status'] ?? ''))];
        } catch (\moodle_exception $e) {
            // Unknown id, or the API is unreachable: the card shows without a title. Cached as empty too, so an
            // editor load does not retry it every time.
            $video = [];
        }
        $cache->set($videoid, $video);
        return $video ?: null;
    }
}
