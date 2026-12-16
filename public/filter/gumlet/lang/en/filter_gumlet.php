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

/**
 * Strings.
 *
 * @package    filter_gumlet
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apierror'] = 'The video service could not do this. Try again; if it keeps happening, tell your site administrator.';
$string['apikey'] = 'API key';
$string['apikey_desc'] = 'Created in the Gumlet dashboard, on the API keys page of the Developer section. Stored encrypted.';
$string['cachedef_assets'] = 'Details of Gumlet videos';
$string['checkagain'] = 'Check again';
$string['drm'] = 'DRM for new uploads';
$string['drm_desc'] = 'Protect videos uploaded from Moodle with DRM. Needs Gumlet\'s DRM add-on, the organisation ID and the DRM signing secret.';
$string['drmnotconfigured'] = 'This video cannot be played yet: its copy protection is not set up on this site. Please tell your site administrator.';
$string['drmsecret'] = 'DRM signing secret';
$string['drmsecret_desc'] = 'Only for DRM protected videos: the URL signing secret on the DRM credentials page of the Gumlet dashboard. Stored encrypted.';
$string['filtername'] = 'Video hosting (Gumlet)';
$string['error_account'] = 'The video service did not accept this site\'s account: it may be deactivated, or its key may be wrong. Please tell your site administrator.';
$string['error_busy'] = 'The video service is busy at the moment. Try again in a few minutes.';
$string['error_connection'] = 'The video service could not be reached. Check the internet connection and try again.';
$string['error_server'] = 'The video service has a problem at the moment. Try again in a few minutes.';
$string['linklifetime'] = 'Player link lifetime';
$string['linklifetime_desc'] = 'How long the player address made for a student works. Make it longer than your longest video.';
$string['notconfigured'] = 'Videos are not set up on this site yet. Please tell your site administrator.';
$string['orgid'] = 'Organisation ID';
$string['orgid_desc'] = 'Only for DRM protected videos: the ID of your Gumlet organisation.';
$string['privacy:metadata:gumlet'] = 'The watermark over a video can show who is watching. It is sent to Gumlet, which plays the video.';
$string['privacy:metadata:gumlet:email'] = 'The email address, when the watermark contains {email}.';
$string['privacy:metadata:gumlet:fullname'] = 'The full name, when the watermark contains {name}.';
$string['privacy:metadata:gumlet:id'] = 'The user ID, when the watermark contains {id}.';
$string['privacy:metadata:gumlet:username'] = 'The username, when the watermark contains {username}.';
$string['provider'] = 'Video provider';
$string['provider_desc'] = 'Where teachers upload and pick videos on this site. Videos already in courses keep playing with the provider they were added with, as long as its keys stay saved. VdoCipher is set up on its <a href="{$a}">own settings page</a>.';
$string['provider_gumlet'] = 'Gumlet';
$string['provider_vdocipher'] = 'VdoCipher';
$string['shared'] = 'Gumlet account';
$string['shared_desc'] = 'This site uses the Gumlet account set up by the server administrator.';
$string['signsecret'] = 'Signed URL secret';
$string['signsecret_desc'] = 'Switch "Signed URL" on in the workspace\'s video protection settings and copy its secret. Stored encrypted.';
$string['status'] = 'Current provider';
$string['status_error'] = 'Current provider: Gumlet. The connection failed. {$a}';
$string['status_missing'] = 'Current provider: Gumlet. Teachers cannot add videos yet. Still to fill in: {$a}.';
$string['status_noworkspace'] = 'Current provider: Gumlet. The API key works, but it cannot see a workspace with this ID.';
$string['status_ok'] = 'Current provider: Gumlet. Connected to the workspace "{$a}".';
$string['status_unsigned'] = 'Current provider: Gumlet. Connected to the workspace "{$a}", but "Signed URL" is off there, so its videos can be played outside this site. Switch it on in the workspace\'s video protection settings.';
$string['status_vdocipher'] = 'Current provider: VdoCipher.';
$string['uploadvideo'] = 'Adding a video?';
$string['uploadvideo_button'] = 'Upload video';
$string['uploadvideo_help'] = 'Choose the video, wait for the upload and save. Use the box below for other files.';
$string['video'] = 'Video';
$string['videonotuploaded'] = 'The file of this video has not arrived yet. If the upload has ended, upload the video again.';
$string['videoonlyinactivity'] = 'This video can only be watched by people in the course.';
$string['videoprocessing'] = 'This video is uploaded and is getting ready to play. It will appear here by itself, usually within a few minutes; a long video takes longer.';
$string['videounavailable'] = 'This video is not available. Try again in a minute; if it still does not play, tell your teacher.';
$string['watermark'] = 'Watermark';
$string['watermark_desc'] = 'Text shown over the video, with {name}, {email}, {username} and {id} of the person watching. Separate several values with commas. Needs a Gumlet plan with dynamic watermarks. Leave empty for none.';
$string['workspaceid'] = 'Workspace ID';
$string['workspaceid_desc'] = 'The Gumlet workspace that holds this site\'s videos. Teachers see every video in it, so use a separate workspace for each site.';
