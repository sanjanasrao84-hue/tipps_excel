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
 * External functions.
 *
 * @package    tiny_gumlet
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'tiny_gumlet_get_upload_credentials' => [
        'classname'    => \tiny_gumlet\external\get_upload_credentials::class,
        'description'  => 'Create a video in Gumlet and return the link the browser uploads the file to.',
        'type'         => 'write',
        'ajax'         => true,
        'capabilities' => 'tiny/gumlet:upload',
    ],
    'tiny_gumlet_search_videos' => [
        'classname'    => \tiny_gumlet\external\search_videos::class,
        'description'  => 'Search the Gumlet videos by title.',
        'type'         => 'read',
        'ajax'         => true,
        'capabilities' => 'tiny/gumlet:upload',
    ],
    'tiny_gumlet_get_preview' => [
        'classname'    => \tiny_gumlet\external\get_preview::class,
        'description'  => 'Get the player address of a Gumlet video, to watch it before saving.',
        'type'         => 'read',
        'ajax'         => true,
        'capabilities' => 'tiny/gumlet:upload',
    ],
    'tiny_gumlet_get_videos' => [
        'classname'    => \tiny_gumlet\external\get_videos::class,
        'description'  => 'Title and processing status of Gumlet videos, for the video cards in the editor.',
        'type'         => 'read',
        'ajax'         => true,
        'capabilities' => 'tiny/gumlet:upload',
    ],
];
