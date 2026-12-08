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
 * @package    tiny_vdocipher
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apierror'] = 'VdoCipher error: {$a}';
$string['buttontitle'] = 'VdoCipher video';
$string['cachedef_videos'] = 'Title and status of VdoCipher videos shown in the editor';
$string['cancelupload'] = 'Cancel upload';
$string['cardlabel'] = 'VdoCipher video';
$string['cardmissing'] = 'Video not found in VdoCipher';
$string['cardprocessing'] = '{$a} (processing)';
$string['choosefile'] = 'Video file';
$string['choosefile_help'] = 'The file goes straight from your browser to VdoCipher (up to 5 GB); it is not stored in Moodle.';
$string['existingid'] = 'Video ID';
$string['existingid_help'] = 'Filled in when you pick a video from the list above.';
$string['folderid'] = 'Folder ID';
$string['folderid_desc'] = 'VdoCipher folder new videos are put in. Leave empty for the top folder.';
$string['insert'] = 'Insert';
$string['invalidid'] = 'Pick a video from the list.';
$string['nofile'] = 'Choose a video file.';
$string['notconfigured'] = 'VdoCipher is not configured: the VdoCipher filter needs its API secret key.';
$string['notitle'] = 'Enter a title.';
$string['pluginname'] = 'VdoCipher video upload';
$string['privacy:metadata:vdocipher'] = 'Videos uploaded from the editor are sent to the VdoCipher account of the site.';
$string['privacy:metadata:vdocipher:file'] = 'The video file.';
$string['privacy:metadata:vdocipher:title'] = 'The video title.';
$string['search'] = 'Search by video name';
$string['searchfailed'] = 'The search failed: {$a}';
$string['searching'] = 'Searching…';
$string['searchnone'] = 'No videos found.';
$string['searchplaceholder'] = 'Type part of the title';
$string['searchscope'] = 'Videos found by search';
$string['searchscope_all'] = 'Every video in the VdoCipher account';
$string['searchscope_desc'] = 'Which videos teachers find on the Existing video tab. Tenants share the VdoCipher account, so by default each site finds only the videos uploaded from it (tagged with its host name). Videos uploaded on the VdoCipher dashboard carry no such tag: choose "Every video" to find those too.';
$string['searchscope_site'] = 'Only videos uploaded from this site';
$string['settings_intro'] = 'Teachers and managers with the capability tiny/vdocipher:upload get a VdoCipher button in the editor. It uploads a video to the VdoCipher account whose API secret key is set in the VdoCipher filter, and inserts the video\'s shortcode. Every video is tagged with this site\'s host name.';
$string['tab_existing'] = 'Existing video';
$string['tab_upload'] = 'Upload video';
$string['tag'] = 'Extra tag';
$string['tag_desc'] = 'Optional tag added to every uploaded video, besides the site\'s host name.';
$string['title'] = 'Title';
$string['uploaddone'] = 'Uploaded. VdoCipher is now processing the video; it plays once processing ends, usually within a few minutes.';
$string['uploadfailed'] = 'The upload failed: {$a}';
$string['uploading'] = 'Uploading… {$a}%';
$string['uploadinprogress'] = 'An upload is in progress. Close and cancel it?';
$string['vdocipher:upload'] = 'Upload VdoCipher videos from the editor';
