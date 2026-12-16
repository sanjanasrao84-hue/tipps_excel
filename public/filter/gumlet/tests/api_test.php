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
 * Tests of the signed player addresses and of the separation of workspaces.
 *
 * @package    filter_gumlet
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
final class api_test extends \advanced_testcase {

    /** @var string A video id. */
    const VIDEO = '0123456789abcdef01234567';

    /** @var string A secret: base64 of "key". */
    const SECRET = 'a2V5';

    public function test_signature_covers_watermark_and_expiry(): void {
        $url = api::sign_player_url(self::VIDEO, self::SECRET, 1800000000, 'A B,a@example.com');
        $signed = '/embed/' . self::VIDEO . '?watermark_text=A%20B%2Ca%40example.com&signed_expires=1800000000';
        $this->assertSame('https://play.gumlet.io/embed/' . self::VIDEO . '?watermark_text=A%20B%2Ca%40example.com' .
            '&signed_token=' . hash_hmac('sha1', $signed, 'key') . '&signed_expires=1800000000', $url);
    }

    public function test_drm_expiry_is_in_milliseconds(): void {
        $url = api::sign_player_url(self::VIDEO, self::SECRET, 1800000000, '', ['orgid' => 'org1', 'secret' => self::SECRET]);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('1800000000000', $query['expires']);
        $this->assertSame('1800000000', $query['signed_expires']);
        $this->assertSame(hash_hmac('sha1', '/org1/' . self::VIDEO . '?expires=1800000000000', 'key'), $query['token']);
    }

    public function test_video_of_another_workspace_is_refused(): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest();
        $CFG->filter_gumlet_shared = ['apikey' => 'key', 'workspaceid' => 'mine', 'signsecret' => self::SECRET];

        \curl::mock_response(json_encode(['workspace_id' => 'theirs', 'status' => 'ready', 'input' => ['title' => 'T']]));
        $this->assertNull(api::get_video(self::VIDEO));

        api::purge_cache();
        \curl::mock_response(json_encode(['workspace_id' => 'mine', 'status' => 'ready', 'input' => ['title' => 'T']]));
        $this->assertSame('T', api::get_video(self::VIDEO)['title']);

        // Cached now, but the site was moved to another workspace.
        $CFG->filter_gumlet_shared['workspaceid'] = 'other';
        $this->assertNull(api::get_video(self::VIDEO));
    }
}
