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
 * Web app manifest (PWA install), built per site: every tenant has its own name, colour and address.
 *
 * Linked from <head> by hook_callbacks::before_standard_head_html_generation(). Public data only, no session.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing
define('NO_MOODLE_COOKIES', true);

require_once(__DIR__ . '/../../config.php');

$context = context_system::instance();
$plain = fn(string $text): string => html_entity_decode(strip_tags(format_string($text, true, ['context' => $context])),
    ENT_QUOTES, 'UTF-8');
$base = $CFG->wwwroot . '/';
// The site's own logo (pwaicon.php); the theme revision in the address changes when a logo is uploaded.
$icon = $CFG->wwwroot . '/theme/eadtraining/pwaicon.php?rev=' . theme_get_revision() . '&size=';
$manifest = [
    'id' => $base,
    'name' => $plain($SITE->fullname),
    'short_name' => $plain($SITE->shortname),
    'lang' => current_language(),
    'start_url' => $base . 'my/',
    'scope' => $base,
    'display' => 'standalone',
    // Lets the browser tell pwa.js that this app is installed (getInstalledRelatedApps), so it stops offering it.
    'related_applications' => [['platform' => 'webapp', 'url' => $CFG->wwwroot . '/theme/eadtraining/manifest.php']],
    'background_color' => '#ffffff',
    'theme_color' => \theme_eadtraining\local\palettes::active()['primary'],
    'icons' => [
        ['src' => $icon . '192', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => $icon . '512', 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => $icon . '512&maskable=1', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    // Long-press the app icon: straight to these pages, no menu taps.
    'shortcuts' => array_map(fn(array $s): array => [
        'name' => $s[0],
        'url' => $base . $s[1],
        'icons' => [['src' => $icon . '192', 'sizes' => '192x192', 'type' => 'image/png']],
    ], [
        [get_string('myhome'), 'my/'],
        [get_string('calendar', 'calendar'), 'calendar/view.php?view=month'],
        [get_string('messages', 'message'), 'message/index.php'],
        [get_string('grades'), 'grade/report/overview/index.php'],
    ]),
];

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
