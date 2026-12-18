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
 * Light, soft themes: pastel primary and deep with dark 'ontext' on them; text in the theme colour uses the
 * highlight colour (4.5:1 and more on white).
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
     * Every theme is lightened (light()): its primary and deep colours get the lightness of LIGHT_PRIMARY_CONTRAST /
     * LIGHT_DEEP_CONTRAST, so buttons and active items use light colours rather than dark ones. The landing page has
     * the dark shades of the same theme: landing().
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

    /**
     * @var float Contrast of white with the lightened primary colour: very light pastel buttons and active items. Text on
     * them is the palette's dark 'ontext' (--g-on-teal / --tl-p-ontext); text in the theme colour uses 'highlight'.
     */
    const LIGHT_PRIMARY_CONTRAST = 1.9;

    /** @var float Contrast of white text on the lightened deep colour (the dark end of gradients, links). */
    const LIGHT_DEEP_CONTRAST = 2.3;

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

    /** @var float Contrast of white text on the landing page's main colour (buttons, icons): a dark shade of the theme. */
    const LANDING_PRIMARY_CONTRAST = 7.0;

    /** @var float The same for the dark end of the landing page's gradients, its footer and dark cards. */
    const LANDING_DEEP_CONTRAST = 10.0;

    /** @var float Contrast of white with the landing page's background: a clear tint of the theme, for black text. */
    const LANDING_PAGE_CONTRAST = 1.3;

    /**
     * The site's colour theme for the landing page (layout/login.php): dark shades of its colour with white text on them,
     * and 'page', the page background in a light tint of the same colour. The pages after login keep active().
     *
     * @return array
     */
    public static function landing(): array {
        $palette = self::active();
        $theme = self::all()[self::active_key()];
        // The clear colour of the theme: its own primary is nearly grey. A brand colour the admin set comes first.
        $base = strcasecmp($palette['primary'], $theme['primary']) === 0 ? $theme['chart1'] : $palette['primary'];
        if (strlen($base) === 4) {
            $base = '#' . $base[1] . $base[1] . $base[2] . $base[2] . $base[3] . $base[3];
        }
        $palette['primary'] = self::darken($base, self::LANDING_PRIMARY_CONTRAST);
        $palette['deep'] = self::darken($base, self::LANDING_DEEP_CONTRAST);
        $palette['ontext'] = '#ffffff';
        // Softer for a vivid brand colour: the whole page in it would glare.
        [$h, $s, $l] = self::hsl($base);
        $palette['page'] = self::lighten(self::from_hsl($h, min($s, 0.45), $l), self::LANDING_PAGE_CONTRAST);
        return $palette;
    }

    /**
     * The lightest colour of the same hue and saturation, not lighter than $hex, that white text has $contrast on.
     *
     * @param string $hex #rrggbb
     * @param float $contrast
     * @return string #rrggbb
     */
    public static function darken(string $hex, float $contrast): string {
        if (self::contrast_with_white($hex) >= $contrast) {
            return strtolower($hex);
        }
        [$h, $s, $high] = self::hsl($hex);
        $low = 0.0;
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
        // Five light, soft colour themes in different colour families: no blue, green, brown, dark or harsh shades.
        // Pastels with plenty of white; light() lightens primary and deep (with dark 'ontext' on them) to the LIGHT_* contrasts.
        // All text is black in every theme: text on the theme colour ('ontext') and text in it ('highlight').
        return [
            'learningmanagement' => [
                'swatches' => ['#c0a8dc', '#e8e1ef', '#eed3de', '#f4ecdd'],
                'primary' => '#3e2d53', 'deep' => '#322442', 'bright' => '#bba4d6', 'aqua' => '#e8e1ef',
                'accent2' => '#e1b7c8', 'highlight' => '#000000', 'ontext' => '#000000',
                'chart1' => '#a687c9', 'chart2' => '#d095ae', 'warm' => '#ede1c9',
                'glow1' => '#ede5f5', 'glow2' => '#f7e8ee', 'glow3' => '#f9f4ec',
                'bgtop' => '#fcfbfd', 'bgbottom' => '#f7f5fa',
            ],
            'lavender' => [
                'swatches' => ['#d5abd9', '#ede2ee', '#eed3d7', '#f4e8dd'],
                'primary' => '#4e2f50', 'deep' => '#3e2640', 'bright' => '#cfa6d3', 'aqua' => '#ede2ee',
                'accent2' => '#e1b7be', 'highlight' => '#000000', 'ontext' => '#000000',
                'chart1' => '#c18bc6', 'chart2' => '#d0959f', 'warm' => '#eddbc9',
                'glow1' => '#f4e5f5', 'glow2' => '#f7e8eb', 'glow3' => '#f9f2ec',
                'bgtop' => '#fdfbfd', 'bgbottom' => '#f9f5fa',
            ],
            'blush' => [
                'swatches' => ['#dca8b9', '#efe1e6', '#e5d3ee', '#f4e8dd'],
                'primary' => '#532d39', 'deep' => '#42242e', 'bright' => '#d6a4b4', 'aqua' => '#efe1e6',
                'accent2' => '#d3b7e1', 'highlight' => '#000000', 'ontext' => '#000000',
                'chart1' => '#c9879d', 'chart2' => '#bc95d0', 'warm' => '#eddbc9',
                'glow1' => '#f5e5ea', 'glow2' => '#f2e8f7', 'glow3' => '#f9f2ec',
                'bgtop' => '#fdfbfc', 'bgbottom' => '#faf5f7',
            ],
            'eduplaytime' => [
                'swatches' => ['#deafa6', '#f0e3e0', '#eed3e0', '#f4ecdd'],
                'primary' => '#55312a', 'deep' => '#442722', 'bright' => '#d9aaa1', 'aqua' => '#f0e3e0',
                'accent2' => '#e1b7cc', 'highlight' => '#000000', 'ontext' => '#000000',
                'chart1' => '#cd9084', 'chart2' => '#d095b2', 'warm' => '#ede1c9',
                'glow1' => '#f5e8e5', 'glow2' => '#f7e8f0', 'glow3' => '#f9f4ec',
                'bgtop' => '#fdfcfb', 'bgbottom' => '#faf6f5',
            ],
            'sand' => [
                'swatches' => ['#cdb6c2', '#eae6e8', '#e5d3ee', '#f4dde4'],
                'primary' => '#443b40', 'deep' => '#372f33', 'bright' => '#c7b3bd', 'aqua' => '#eae6e8',
                'accent2' => '#d3b7e1', 'highlight' => '#000000', 'ontext' => '#000000',
                'chart1' => '#b59ba8', 'chart2' => '#bc95d0', 'warm' => '#edc9d5',
                'glow1' => '#f5e5ed', 'glow2' => '#f2e8f7', 'glow3' => '#f9ecf0',
                'bgtop' => '#fdfbfc', 'bgbottom' => '#faf5f7',
            ],
        ];
    }

    /**
     * @var string[][] Earlier primary colours of each theme (as defined, and lightened), before the calm colours of
     * December 2026. apply_site() saved one of them as the brand colour: it is not a colour the admin chose, so active()
     * ignores it and the theme's current primary is used.
     */
    const PREVIOUS_PRIMARIES = [
        'learningmanagement' => ['#114b9e', '#1e70e7', '#46669a', '#5175b0', '#7d5a86', '#8e6799', '#8a63b8', '#a088bf'],
        'eduinfographics' => ['#5e3a94', '#8862c1', '#6c5893', '#7f6ba7', '#7a6596', '#816c9c'],
        'stemeducation' => ['#7a5238', '#9d6948', '#7d6352', '#8d6f5c'],
        'eduplaytime' => ['#14606f', '#1b8094', '#3e6f7b', '#467d8a', '#a5654f', '#a5654f', '#c05343', '#bd847a'],
        'eduseminar' => ['#2a3b3d', '#587b80', '#4d6364', '#5f7a7c', '#76675c', '#837266'],
        'adulteducation' => ['#1f2129', '#6d7491', '#4a4e5c', '#6f7489', '#5a5254', '#7e7275'],
        'clinical' => ['#0f7c80', '#108287', '#3a7f81', '#3a7f82', '#8e6068', '#996770'],
        'seaside' => ['#034f70', '#057cb1', '#3b6478', '#497b94', '#8a5a6a', '#9b6677'],
        'berry' => ['#6a2c85', '#a252c6', '#6e507f', '#8b67a0'],
        'earth' => ['#0a7486', '#0b8094', '#3f7b86', '#407e89', '#8a6a58', '#8f6e5c'],
        'orchid' => ['#6a2c91', '#9d54cb', '#6e5288', '#8768a4'],
        'harvest' => ['#1e3289', '#536dd9', '#46568f', '#6172b2', '#9a5e4e', '#a56453'],
        'coralcoast' => ['#034f6e', '#057daf', '#3a6377', '#487b94', '#9a5a5e', '#a46368'],
        'candy' => ['#2e3592', '#646bce', '#4f5694', '#6970af', '#86628e', '#8e6796'],
        'regatta' => ['#1e3289', '#536dd9', '#3f5291', '#5d72b8', '#7a4a5a', '#a06378'],
        'forest' => ['#1f6f43', '#258551', '#44725a', '#4c7f65', '#7a5e50', '#8f6e5e'],
        'sunset' => ['#b4461b', '#c84e1e', '#a05d43', '#a96347'],
        'rose' => ['#a3264f', '#d13b6d', '#94566b', '#a36178'],
        'midnight' => ['#3730a3', '#6e67d2', '#4f5491', '#6b70af', '#5e4a72', '#856a9f'],
        'graphite' => ['#374151', '#647694', '#4d5562', '#6a7688', '#5a5456', '#7b7376'],
        'lavender' => ['#7544b5', '#8b60c3', '#76619f', '#7f6ba5', '#7f62a8', '#8468ac', '#a458aa', '#b282b6'],
        'blush' => ['#a3415f', '#ba5272', '#9e5a70', '#a56077', '#a35d72', '#a56075', '#b65576', '#bb8294'],
        'peach' => ['#a84a24', '#c05429', '#a0603f', '#a76442'],
        'sand' => ['#7d5f26', '#936f2d', '#7a6540', '#897248', '#866a4a', '#8d704e', '#82707a', '#9d8e97'],
        'mauve' => ['#8a4a75', '#a75c8e', '#86607a', '#926885'],
    ];

    /** @var string User preference: the colour theme a user picked for themselves (empty: the site's). */
    const USERPREF = 'theme_eadtraining_colortheme';

    /** @var string Config: whether users may pick their own colour theme (on unless switched off). */
    const USERCHOICE = 'usercolortheme';

    /** @var string[] The colour themes users can pick from (Appearance panel and profile page): all five, in order. */
    const USER_CHOICES = ['learningmanagement', 'lavender', 'blush', 'eduplaytime', 'sand'];

    /**
     * @var string[] Colour themes that were removed (December 2026), and the one of the five closest to each: a site
     * or user that had picked one gets that one.
     */
    const REPLACED = [
        'orchid' => 'lavender', 'berry' => 'lavender', 'midnight' => 'lavender', 'eduinfographics' => 'lavender',
        'candy' => 'blush', 'mauve' => 'blush', 'rose' => 'blush', 'clinical' => 'blush',
        'peach' => 'eduplaytime', 'seaside' => 'eduplaytime', 'coralcoast' => 'eduplaytime',
        'harvest' => 'eduplaytime', 'sunset' => 'eduplaytime',
        'earth' => 'sand', 'forest' => 'sand', 'stemeducation' => 'sand', 'eduseminar' => 'sand',
        'adulteducation' => 'sand', 'graphite' => 'sand', 'regatta' => 'learningmanagement',
    ];

    /**
     * A saved colour theme key as one of the current themes (removed ones are replaced, see REPLACED).
     *
     * @param string $key
     * @return string
     */
    public static function current_key(string $key): string {
        return self::REPLACED[$key] ?? $key;
    }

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
        $key = self::current_key((string) get_user_preferences(self::USERPREF, '', $userid));
        return in_array($key, self::USER_CHOICES, true) && isset(self::all()[$key]) ? $key : null;
    }

    /**
     * The selected theme's key (falls back to the default if unknown).
     *
     * @return string
     */
    public static function active_key(): string {
        $key = self::current_key((string) get_config('theme_eadtraining', self::CONFIG));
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
                && strcasecmp($brand, self::raw()[$key]['primary']) !== 0
                && strcasecmp($brand, self::all()[$key]['primary']) !== 0
                && !in_array(strtolower($brand), array_merge(...array_values(self::PREVIOUS_PRIMARIES)), true)) {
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
