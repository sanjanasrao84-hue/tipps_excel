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

namespace theme_eadtraining\local;

/**
 * Colour themes for the Soft Modern Glass design: the one place their colours are defined.
 *
 * Every primary passes WCAG 4.5:1 with white text; every chart pair passes the colour-blind checks.
 * Ink (text) and status colours do not change between themes.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class palettes {

    /** @var string Config name of the selected colour theme. */
    const CONFIG = 'colortheme';

    /** @var string Theme used when nothing has been chosen yet. */
    const DEFAULT = 'learningmanagement';

    /** @var string Theme marked as recommended: the Learning Management palette (octet.design), built for LMS UIs. */
    const RECOMMENDED = 'learningmanagement';

    /**
     * All colour themes, in the order they are offered.
     *
     * Each theme is one 4-colour palette set ('swatches', shown as circles on the picker), mapped to:
     * primary (buttons, active items; the darkest colour so white text stays readable), deep / bright
     * (gradient ends), aqua (light accent), accent2 (second hue), highlight (tag pill text),
     * chart1 / chart2 (data), warm (donut remainder), glow1-3 (backdrop light), bgtop / bgbottom
     * (page canvas). Only colours differ between themes; the design is the same.
     *
     * Every theme is lightened (light()): its primary and deep colours are made as light as white text on them still
     * allows (4.5:1), so buttons, active items and the landing page use light colours rather than dark ones.
     *
     * @return array[]
     */
    public static function all(): array {
        static $all = null;
        if ($all === null) {
            $all = array_map([self::class, 'light'], self::raw());
        }
        return $all;
    }

    /** @var float Contrast of white text on the lightened primary colour (WCAG AA needs 4.5:1; a little to spare). */
    const LIGHT_PRIMARY_CONTRAST = 4.6;

    /** @var float Contrast of white text on the lightened deep colour (the dark end of gradients, links). */
    const LIGHT_DEEP_CONTRAST = 6.0;

    /**
     * A theme with lighter primary and deep colours: each keeps its hue and saturation and gets the highest lightness
     * at which white text on it still has the given contrast. A colour that is already lighter stays as it is.
     *
     * @param array $palette
     * @return array
     */
    protected static function light(array $palette): array {
        $palette['primary'] = self::lighten($palette['primary'], self::LIGHT_PRIMARY_CONTRAST);
        $palette['deep'] = self::lighten($palette['deep'], self::LIGHT_DEEP_CONTRAST);
        return $palette;
    }

    /**
     * The lightest colour of the same hue and saturation that white text on it still reads on at $contrast.
     *
     * @param string $hex #rrggbb
     * @param float $contrast
     * @return string #rrggbb
     */
    public static function lighten(string $hex, float $contrast): string {
        [$h, $s, $l] = self::hsl($hex);
        if (self::contrast_with_white($hex) <= $contrast) {
            return strtolower($hex);
        }
        // Binary search on lightness: the higher it is, the lower the contrast with white.
        $low = $l;
        $high = 1.0;
        for ($i = 0; $i < 24; $i++) {
            $mid = ($low + $high) / 2;
            if (self::contrast_with_white(self::from_hsl($h, $s, $mid)) >= $contrast) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }
        return self::from_hsl($h, $s, $low);
    }

    /**
     * WCAG contrast ratio of white on a colour.
     *
     * @param string $hex
     * @return float
     */
    protected static function contrast_with_white(string $hex): float {
        $lum = 0.0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
            $c = hexdec(substr($hex, 1 + 2 * $i, 2)) / 255;
            $lum += $weight * ($c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
        }
        return 1.05 / ($lum + 0.05);
    }

    /**
     * #rrggbb to [hue 0-360, saturation 0-1, lightness 0-1].
     *
     * @param string $hex
     * @return float[]
     */
    protected static function hsl(string $hex): array {
        [$r, $g, $b] = array_map(fn($x) => hexdec($x) / 255, str_split(substr($hex, 1, 6), 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        $d = $max - $min;
        if ($d == 0) {
            return [0.0, 0.0, $l];
        }
        $s = $d / (1 - abs(2 * $l - 1));
        if ($max == $r) {
            $h = 60 * fmod(($g - $b) / $d + 6, 6);
        } else if ($max == $g) {
            $h = 60 * (($b - $r) / $d + 2);
        } else {
            $h = 60 * (($r - $g) / $d + 4);
        }
        return [$h, $s, $l];
    }

    /**
     * Hue, saturation, lightness to #rrggbb.
     *
     * @param float $h
     * @param float $s
     * @param float $l
     * @return string
     */
    protected static function from_hsl(float $h, float $s, float $l): string {
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;
        $rgb = match (true) {
            $h < 60 => [$c, $x, 0],
            $h < 120 => [$x, $c, 0],
            $h < 180 => [0, $c, $x],
            $h < 240 => [0, $x, $c],
            $h < 300 => [$x, 0, $c],
            default => [$c, 0, $x],
        };
        return '#' . implode('', array_map(fn($v) => sprintf('%02x', (int) round(($v + $m) * 255)), $rgb));
    }

    /**
     * The colour themes as designed, before light().
     *
     * @return array[]
     */
    protected static function raw(): array {
        return [
            // octet.design "Learning Management" palette: #fbfcfe, #e2e6ee, #eeac5c, #c08cee, #1572fe, #292940.
            // Primary is deepened from the palette's #1572fe so white text on it still passes 4.5:1.
            'learningmanagement' => [
                'swatches' => ['#1572fe', '#eeac5c', '#c08cee', '#292940'],
                'primary' => '#114b9e', 'deep' => '#0b3570', 'bright' => '#1572fe', 'aqua' => '#9cc2fe',
                'accent2' => '#c08cee', 'highlight' => '#6b3fa0',
                'chart1' => '#1572fe', 'chart2' => '#c08cee', 'warm' => '#eeac5c',
                'glow1' => '#9cc2fe', 'glow2' => '#dcc2f7', 'glow3' => '#f8d9ae',
                'bgtop' => '#fbfcfe', 'bgbottom' => '#e2e6ee',
            ],
            // Education-specific palettes (octet.design/colors/industry-specific/education). Backgrounds are
            // light tints derived from each page's lightest colour, not the literal hex, so the page canvas
            // stays light like every other theme here; primaries are deepened where needed for 4.5:1 contrast.
            'eduinfographics' => [
                'swatches' => ['#8450cb', '#eab901', '#90a994', '#30292f'],
                'primary' => '#5e3a94', 'deep' => '#30292f', 'bright' => '#8450cb', 'aqua' => '#90a994',
                'accent2' => '#eab901', 'highlight' => '#7a5c00',
                'chart1' => '#8450cb', 'chart2' => '#eab901', 'warm' => '#eab901',
                'glow1' => '#c9aee9', 'glow2' => '#f8dd6b', 'glow3' => '#d7e3d2',
                'bgtop' => '#f7e8cf', 'bgbottom' => '#f3ece0',
            ],
            'stemeducation' => [
                'swatches' => ['#b07c59', '#8a8b86', '#3e4441', '#071618'],
                'primary' => '#7a5238', 'deep' => '#3e4441', 'bright' => '#b07c59', 'aqua' => '#8a8b86',
                'accent2' => '#615f58', 'highlight' => '#071618',
                'chart1' => '#b07c59', 'chart2' => '#3e4441', 'warm' => '#b07c59',
                'glow1' => '#c7c8c3', 'glow2' => '#d9b89c', 'glow3' => '#9aa39e',
                'bgtop' => '#f5efe9', 'bgbottom' => '#f7f4f1',
            ],
            'eduplaytime' => [
                'swatches' => ['#1e7995', '#a17c58', '#684226', '#10222b'],
                'primary' => '#14606f', 'deep' => '#10222b', 'bright' => '#1e7995', 'aqua' => '#6fb8cc',
                'accent2' => '#a17c58', 'highlight' => '#684226',
                'chart1' => '#1e7995', 'chart2' => '#a17c58', 'warm' => '#c1a98f',
                'glow1' => '#9ccedb', 'glow2' => '#e0c9a8', 'glow3' => '#d3cabe',
                'bgtop' => '#f3efe9', 'bgbottom' => '#f7f3ee',
            ],
            'eduseminar' => [
                'swatches' => ['#2a3b3d', '#706c5b', '#a8987a', '#151a15'],
                'primary' => '#2a3b3d', 'deep' => '#151a15', 'bright' => '#44605f', 'aqua' => '#7fa6a4',
                'accent2' => '#706c5b', 'highlight' => '#4a4435',
                'chart1' => '#2a3b3d', 'chart2' => '#706c5b', 'warm' => '#a8987a',
                'glow1' => '#bcd3d1', 'glow2' => '#d7cdb9', 'glow3' => '#c6c1b1',
                'bgtop' => '#f4f5f0', 'bgbottom' => '#f0efe9',
            ],
            'adulteducation' => [
                'swatches' => ['#1f2129', '#5f4b47', '#baad9f', '#cccbc7'],
                'primary' => '#1f2129', 'deep' => '#141620', 'bright' => '#3b3f4d', 'aqua' => '#baad9f',
                'accent2' => '#5f4b47', 'highlight' => '#5f4b47',
                'chart1' => '#1f2129', 'chart2' => '#5f4b47', 'warm' => '#978175',
                'glow1' => '#c7c3c9', 'glow2' => '#ddcec7', 'glow3' => '#cccbc7',
                'bgtop' => '#f1f2f3', 'bgbottom' => '#f4f1ee',
            ],
            'clinical' => [
                'swatches' => ['#0f7c80', '#2dd4bf', '#4f8cf7', '#a78bfa'],
                'primary' => '#0f7c80', 'deep' => '#0b5f66', 'bright' => '#14b8a6', 'aqua' => '#2dd4bf',
                'accent2' => '#4f8cf7', 'highlight' => '#5f4fb0',
                'chart1' => '#0d9488', 'chart2' => '#4f8cf7', 'warm' => '#e8892b',
                'glow1' => '#2dd4bf', 'glow2' => '#4f8cf7', 'glow3' => '#a78bfa',
                'bgtop' => '#eaf4f4', 'bgbottom' => '#ebeef6',
            ],
            'seaside' => [
                'swatches' => ['#f9ddb1', '#f88e86', '#034f70', '#0c82a0'],
                'primary' => '#034f70', 'deep' => '#023a54', 'bright' => '#0c82a0', 'aqua' => '#5bb8cf',
                'accent2' => '#f88e86', 'highlight' => '#a8433b',
                'chart1' => '#0c82a0', 'chart2' => '#f88e86', 'warm' => '#f88e86',
                'glow1' => '#5bb8cf', 'glow2' => '#f88e86', 'glow3' => '#f9ddb1',
                'bgtop' => '#eef5f7', 'bgbottom' => '#fbf1ea',
            ],
            'berry' => [
                'swatches' => ['#6a2c85', '#f78eb6', '#fdb45c', '#fde9b5'],
                'primary' => '#6a2c85', 'deep' => '#4e1f63', 'bright' => '#9b59b6', 'aqua' => '#c99ddb',
                'accent2' => '#f78eb6', 'highlight' => '#9c2f63',
                'chart1' => '#9b59b6', 'chart2' => '#e0902a', 'warm' => '#f78eb6',
                'glow1' => '#c99ddb', 'glow2' => '#f78eb6', 'glow3' => '#fde9b5',
                'bgtop' => '#f4eef8', 'bgbottom' => '#fdf3ea',
            ],
            'earth' => [
                'swatches' => ['#514541', '#0a9cb4', '#fdbf2d', '#ff6a13'],
                'primary' => '#0a7486', 'deep' => '#514541', 'bright' => '#0a9cb4', 'aqua' => '#5fd0e0',
                'accent2' => '#ff6a13', 'highlight' => '#514541',
                'chart1' => '#0a9cb4', 'chart2' => '#ff6a13', 'warm' => '#fdbf2d',
                'glow1' => '#5fd0e0', 'glow2' => '#fdbf2d', 'glow3' => '#ffb38a',
                'bgtop' => '#f1f4f3', 'bgbottom' => '#fbf4e6',
            ],
            'orchid' => [
                'swatches' => ['#6a2c91', '#9b2d7f', '#f67c8b', '#fca085'],
                'primary' => '#6a2c91', 'deep' => '#4c1d6b', 'bright' => '#9b2d7f', 'aqua' => '#c48ad8',
                'accent2' => '#f67c8b', 'highlight' => '#9b2d7f',
                'chart1' => '#9b2d7f', 'chart2' => '#ec6f5e', 'warm' => '#fca085',
                'glow1' => '#c48ad8', 'glow2' => '#f67c8b', 'glow3' => '#fca085',
                'bgtop' => '#f4eef9', 'bgbottom' => '#fdf0ee',
            ],
            'harvest' => [
                'swatches' => ['#ff5f3a', '#ffb352', '#72b52b', '#1e3289'],
                'primary' => '#1e3289', 'deep' => '#14205e', 'bright' => '#3550c0', 'aqua' => '#7d93e8',
                'accent2' => '#72b52b', 'highlight' => '#b8401f',
                'chart1' => '#ff5f3a', 'chart2' => '#3550c0', 'warm' => '#ffb352',
                'glow1' => '#ffb352', 'glow2' => '#a7d67c', 'glow3' => '#7d93e8',
                'bgtop' => '#f1f3fa', 'bgbottom' => '#fdf3e7',
            ],
            'coralcoast' => [
                'swatches' => ['#ff6567', '#034f6e', '#fdbe2d', '#efe3bd'],
                'primary' => '#034f6e', 'deep' => '#023a52', 'bright' => '#0b7aa0', 'aqua' => '#4fb3d1',
                'accent2' => '#ff6567', 'highlight' => '#b83b3d',
                'chart1' => '#0b7aa0', 'chart2' => '#ff6567', 'warm' => '#fdbe2d',
                'glow1' => '#ff6567', 'glow2' => '#fdbe2d', 'glow3' => '#efe3bd',
                'bgtop' => '#f0f5f6', 'bgbottom' => '#faf5e8',
            ],
            'candy' => [
                'swatches' => ['#ff8eb3', '#fce5c9', '#2e3592', '#9cd7fa'],
                'primary' => '#2e3592', 'deep' => '#1f2468', 'bright' => '#4a52c4', 'aqua' => '#9cd7fa',
                'accent2' => '#ff8eb3', 'highlight' => '#b4366a',
                'chart1' => '#4a52c4', 'chart2' => '#e5578e', 'warm' => '#9cd7fa',
                'glow1' => '#9cd7fa', 'glow2' => '#ff8eb3', 'glow3' => '#fce5c9',
                'bgtop' => '#eef3fc', 'bgbottom' => '#fdf0f3',
            ],
            'regatta' => [
                'swatches' => ['#1e3289', '#36b9be', '#fdb520', '#e95a43'],
                'primary' => '#1e3289', 'deep' => '#14205e', 'bright' => '#2f4bc0', 'aqua' => '#36b9be',
                'accent2' => '#e95a43', 'highlight' => '#b3372a',
                'chart1' => '#2f4bc0', 'chart2' => '#36b9be', 'warm' => '#fdb520',
                'glow1' => '#36b9be', 'glow2' => '#fdb520', 'glow3' => '#f29a8c',
                'bgtop' => '#eef1f9', 'bgbottom' => '#fcf3e6',
            ],
            'forest' => [
                'swatches' => ['#1f6f43', '#6ee7b7', '#0e7490', '#fcd34d'],
                'primary' => '#1f6f43', 'deep' => '#14532d', 'bright' => '#22a35a', 'aqua' => '#6ee7b7',
                'accent2' => '#0e7490', 'highlight' => '#6b4fa8',
                'chart1' => '#16a34a', 'chart2' => '#0e7490', 'warm' => '#e8892b',
                'glow1' => '#6ee7b7', 'glow2' => '#93c5fd', 'glow3' => '#fcd34d',
                'bgtop' => '#ecf5ef', 'bgbottom' => '#eef2f6',
            ],
            'sunset' => [
                'swatches' => ['#b4461b', '#fdba74', '#be185d', '#fde68a'],
                'primary' => '#b4461b', 'deep' => '#7c2d12', 'bright' => '#f97316', 'aqua' => '#fdba74',
                'accent2' => '#be185d', 'highlight' => '#7c3aed',
                'chart1' => '#ea580c', 'chart2' => '#be185d', 'warm' => '#f59e0b',
                'glow1' => '#fdba74', 'glow2' => '#f9a8d4', 'glow3' => '#fde68a',
                'bgtop' => '#fbf1ea', 'bgbottom' => '#f6eef3',
            ],
            'rose' => [
                'swatches' => ['#a3264f', '#f9a8d4', '#7c3aed', '#fde68a'],
                'primary' => '#a3264f', 'deep' => '#6f1a37', 'bright' => '#e11d74', 'aqua' => '#f9a8d4',
                'accent2' => '#7c3aed', 'highlight' => '#5b21b6',
                'chart1' => '#db2777', 'chart2' => '#7c3aed', 'warm' => '#f59e0b',
                'glow1' => '#f9a8d4', 'glow2' => '#c4b5fd', 'glow3' => '#fde68a',
                'bgtop' => '#fbeef3', 'bgbottom' => '#f1eef9',
            ],
            'midnight' => [
                'swatches' => ['#3730a3', '#a5b4fc', '#0ea5e9', '#c4b5fd'],
                'primary' => '#3730a3', 'deep' => '#1e1b4b', 'bright' => '#6366f1', 'aqua' => '#a5b4fc',
                'accent2' => '#0ea5e9', 'highlight' => '#7c3aed',
                'chart1' => '#4f46e5', 'chart2' => '#0ea5e9', 'warm' => '#f59e0b',
                'glow1' => '#a5b4fc', 'glow2' => '#7dd3fc', 'glow3' => '#c4b5fd',
                'bgtop' => '#eef0fb', 'bgbottom' => '#edf1f8',
            ],
            'graphite' => [
                'swatches' => ['#374151', '#cbd5e1', '#0f766e', '#c7d2fe'],
                'primary' => '#374151', 'deep' => '#1f2937', 'bright' => '#6b7280', 'aqua' => '#cbd5e1',
                'accent2' => '#0f766e', 'highlight' => '#4f46e5',
                'chart1' => '#475569', 'chart2' => '#0f766e', 'warm' => '#d97706',
                'glow1' => '#cbd5e1', 'glow2' => '#99f6e4', 'glow3' => '#c7d2fe',
                'bgtop' => '#f1f3f5', 'bgbottom' => '#eceff3',
            ],
            // Soft, light combinations offered to users in Appearance (USER_CHOICES): pastel swatches and backgrounds,
            // each with a primary deep enough for white text (at least 5.7:1). Warm and purple hues only: no green or
            // blue shades.
            'lavender' => [
                'swatches' => ['#9b72d6', '#d4c3f2', '#f4b6cc', '#5a3390'],
                'primary' => '#7544b5', 'deep' => '#5a3390', 'bright' => '#9b72d6', 'aqua' => '#d4c3f2',
                'accent2' => '#e88aab', 'highlight' => '#5a3390',
                'chart1' => '#9b72d6', 'chart2' => '#e88aab', 'warm' => '#f6c58f',
                'glow1' => '#d4c3f2', 'glow2' => '#f8c8da', 'glow3' => '#fde2c0',
                'bgtop' => '#f9f5fe', 'bgbottom' => '#fdf4f8',
            ],
            'blush' => [
                'swatches' => ['#d4688f', '#f6c6d5', '#c7b5ef', '#7e2f4a'],
                'primary' => '#a3415f', 'deep' => '#7e2f4a', 'bright' => '#d4688f', 'aqua' => '#f2b8cb',
                'accent2' => '#9b7fd4', 'highlight' => '#7a3f9e',
                'chart1' => '#d4688f', 'chart2' => '#9b7fd4', 'warm' => '#f0b37e',
                'glow1' => '#f2b8cb', 'glow2' => '#d6c8f2', 'glow3' => '#fbe0c4',
                'bgtop' => '#fdf4f7', 'bgbottom' => '#f8f4fd',
            ],
            'peach' => [
                'swatches' => ['#e8845a', '#f9cdb5', '#f3c77a', '#83391b'],
                'primary' => '#a84a24', 'deep' => '#83391b', 'bright' => '#e8845a', 'aqua' => '#f7bfa3',
                'accent2' => '#d99a2b', 'highlight' => '#83391b',
                'chart1' => '#e8845a', 'chart2' => '#d99a2b', 'warm' => '#f3c77a',
                'glow1' => '#f7bfa3', 'glow2' => '#fbdca6', 'glow3' => '#f6c6d0',
                'bgtop' => '#fdf6f1', 'bgbottom' => '#fdf2ee',
            ],
            'sand' => [
                'swatches' => ['#c49a4a', '#efe0bd', '#d9967a', '#5c461c'],
                'primary' => '#7d5f26', 'deep' => '#5c461c', 'bright' => '#c49a4a', 'aqua' => '#e9d6a9',
                'accent2' => '#c47a5a', 'highlight' => '#7a4a2f',
                'chart1' => '#c49a4a', 'chart2' => '#c47a5a', 'warm' => '#e0b25c',
                'glow1' => '#efe0bd', 'glow2' => '#f2c9b5', 'glow3' => '#e9d6a9',
                'bgtop' => '#fcf9f2', 'bgbottom' => '#f9f4eb',
            ],
            'mauve' => [
                'swatches' => ['#b97aa4', '#e6c6dc', '#e8a87c', '#6a3659'],
                'primary' => '#8a4a75', 'deep' => '#6a3659', 'bright' => '#b97aa4', 'aqua' => '#e6c6dc',
                'accent2' => '#e8a87c', 'highlight' => '#6a3659',
                'chart1' => '#b97aa4', 'chart2' => '#e8a87c', 'warm' => '#f2c98a',
                'glow1' => '#e6c6dc', 'glow2' => '#f6d3bd', 'glow3' => '#f9e4c4',
                'bgtop' => '#fcf5f9', 'bgbottom' => '#fdf6f0',
            ],
        ];
    }

    /** @var string User preference: the colour theme a user picked for themselves (empty: the site's). */
    const USERPREF = 'theme_eadtraining_colortheme';

    /** @var string Config: whether users may pick their own colour theme (on unless switched off). */
    const USERCHOICE = 'usercolortheme';

    /** @var string[] The colour themes users can pick from (on their profile page), in the order shown. */
    const USER_CHOICES = ['orchid', 'lavender', 'blush', 'peach', 'sand', 'mauve'];

    /**
     * Whether this user sets the site's colour theme (a site administrator: moodle/site:config). For them the
     * Appearance panel and the profile's Colour theme section change the whole site, landing and login page
     * included, not only their own view.
     *
     * @return bool
     */
    public static function can_set_site(): bool {
        return isloggedin() && !isguestuser() && has_capability('moodle/site:config', \context_system::instance());
    }

    /**
     * Makes a colour theme the site's (as colortheme.php): the theme, the "Primary interface color" in step with
     * it, and a new stylesheet for everyone. Each tenant has its own settings, so this changes this site only.
     *
     * @param string $key a key of all()
     */
    public static function apply_site(string $key): void {
        $all = self::all();
        if (!isset($all[$key])) {
            throw new \moodle_exception('invalidparameter', 'debug');
        }
        set_config(self::CONFIG, $key, 'theme_eadtraining');
        set_config('brandcolor', $all[$key]['primary'], 'theme_boost');
        theme_reset_all_caches();
    }

    /**
     * Whether users may pick their own colour theme (Appearance > Themes > EAD Training > Colour theme).
     *
     * @return bool
     */
    public static function users_can_choose(): bool {
        $setting = get_config('theme_eadtraining', self::USERCHOICE);
        return $setting === false || $setting === '' || !empty($setting);
    }

    /**
     * The colour theme a user picked for themselves, or null for the site's (not allowed, none picked, or unknown).
     *
     * @param int|null $userid null for the current user
     * @return string|null
     */
    public static function user_key(?int $userid = null): ?string {
        global $USER;
        $userid = $userid ?? (int) ($USER->id ?? 0);
        if (!$userid || isguestuser($userid) || !self::users_can_choose()) {
            return null;
        }
        $key = (string) get_user_preferences(self::USERPREF, '', $userid);
        return in_array($key, self::USER_CHOICES, true) && isset(self::all()[$key]) ? $key : null;
    }

    /**
     * The selected theme's key (falls back to the default if unknown).
     *
     * @return string
     */
    public static function active_key(): string {
        $key = (string) get_config('theme_eadtraining', self::CONFIG);
        return isset(self::all()[$key]) ? $key : self::DEFAULT;
    }

    /**
     * The selected theme's colours. The "Primary interface color" setting (theme_boost | brandcolor), when set,
     * is its primary colour; unless it is the theme's own dark primary from before light() (colortheme.php used to
     * store that), which would bring the dark colour back.
     *
     * @return array
     */
    public static function active(): array {
        $key = self::active_key();
        $palette = self::all()[$key];
        $brand = (string) get_config('theme_boost', 'brandcolor');
        if (preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $brand)
                && strcasecmp($brand, self::raw()[$key]['primary']) !== 0) {
            $palette['primary'] = $brand;
        }
        return $palette;
    }

    /**
     * SCSS prepended before the theme's SCSS: every palette as a map, the active key, and $primary.
     *
     * The "Primary interface color" setting (theme_boost | brandcolor) keeps working: it is the
     * selected theme's main colour. Choosing a theme on colortheme.php fills that setting in.
     *
     * @return string
     */
    public static function scss(): string {
        $palettes = self::all();
        $active = self::active_key();
        $palettes[$active] = self::active();

        $maps = [];
        foreach ($palettes as $key => $palette) {
            $pairs = [];
            foreach ($palette as $name => $value) {
                if (is_string($value)) {
                    $pairs[] = "{$name}: {$value}";
                }
            }
            $maps[] = "    \"{$key}\": (" . implode(', ', $pairs) . ")";
        }
        $primary = $palettes[$active]['primary'];

        return "\$g-palettes: (\n" . implode(",\n", $maps) . "\n);\n" .
            "\$g-palette-key: \"{$active}\";\n" .
            "\$primary: {$primary};\n";
    }
}
