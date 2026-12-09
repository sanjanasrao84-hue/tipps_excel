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
 * App icon (PWA install, home screen): the site's own logo on a square white background.
 *
 * Uses the compact logo, else the logo (Site administration > Appearance > Logos), so every tenant's app shows
 * its own. App icons must be square and any logo shape fits. No logo, or one GD cannot read (SVG): the theme's icon.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing
define('NO_MOODLE_COOKIES', true);

require_once(__DIR__ . '/../../config.php');

$size = optional_param('size', 512, PARAM_INT);
$size = in_array($size, [180, 192, 512]) ? $size : 512;
// Maskable: Android crops the icon to a circle (80% of it is safe), so the logo is drawn smaller.
$maskable = optional_param('maskable', 0, PARAM_BOOL);

$fs = get_file_storage();
$context = context_system::instance();
$file = null;
foreach (['logocompact', 'logo'] as $area) {
    $files = $fs->get_area_files($context->id, 'core_admin', $area, 0, 'sortorder', false);
    if ($files) {
        $file = reset($files);
        break;
    }
}
$logo = $file ? @imagecreatefromstring($file->get_content()) : false;
if (!$logo) {
    redirect($CFG->wwwroot . '/theme/eadtraining/pix/' . ($size === 180 ? 'apple-touch-icon.png' : "pwa-$size.png"));
}

$box = $size * ($maskable ? 0.56 : 0.8);
$scale = min($box / imagesx($logo), $box / imagesy($logo));
$w = (int) round(imagesx($logo) * $scale);
$h = (int) round(imagesy($logo) * $scale);
$icon = imagecreatetruecolor($size, $size);
imagefill($icon, 0, 0, imagecolorallocate($icon, 255, 255, 255));
imagecopyresampled($icon, $logo, intdiv($size - $w, 2), intdiv($size - $h, 2), 0, 0, $w, $h, imagesx($logo), imagesy($logo));

header('Content-Type: image/png');
// The address carries the theme revision, which changes when a logo is uploaded.
header('Cache-Control: public, max-age=604800');
imagepng($icon);
