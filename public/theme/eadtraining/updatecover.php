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
 * The picture of an update without one of its own (classes/local/update_cover.php), as SVG. It is drawn from the address
 * alone and says nothing about the update, so it needs no login, no database and no session.
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('ABORT_AFTER_CONFIG', true);
require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/classes/local/update_cover.php');

$motif = preg_replace('/[^a-z]/', '', is_string($_GET['m'] ?? null) ? $_GET['m'] : '');
$seed = (int) (is_string($_GET['s'] ?? null) ? $_GET['s'] : 0);

header('Content-Type: image/svg+xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
header('Cache-Control: public, max-age=31536000, immutable');
echo \theme_eadtraining\local\update_cover::svg($motif, $seed);
