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
$string['cancelupload'] = 'Cancel upload';
$string['choosefile'] = 'Video file';
$string['choosefile_help'] = 'The file goes straight from your browser to VdoCipher (up to 5 GB); it is not stored in Moodle.';
$string['existingid'] = 'Video ID';
$string['existingid_help'] = 'The 32-character ID from the VdoCipher dashboard.';
$string['folderid'] = 'Folder ID';
$string['folderid_desc'] = 'VdoCipher folder new videos are put in. Leave empty for the top folder.';
$string['insert'] = 'Insert';
$string['invalidid'] = 'A video ID is 32 letters and digits.';
$string['nofile'] = 'Choose a video file.';
$string['notconfigured'] = 'VdoCipher is not configured: the VdoCipher filter needs its API secret key.';
$string['notitle'] = 'Enter a title.';
$string['pluginname'] = 'VdoCipher video upload';
$string['privacy:metadata:vdocipher'] = 'Videos uploaded from the editor are sent to the VdoCipher account of the site.';
$string['privacy:metadata:vdocipher:file'] = 'The video file.';
$string['privacy:metadata:vdocipher:title'] = 'The video title.';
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
