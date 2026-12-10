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
 * Site look (font, corners, shadows, dark mode) and each user's own Appearance choices.
 *
 * Taken over from theme_modernui. Admin settings: Appearance tab of the theme settings (settings/appearance.php).
 * User choices: the Appearance panel (templates/appearance.mustache, amd/src/appearance.js), saved as user
 * preferences. Priority: the user's choice, then the admin setting, then the default here.
 *
 * Everything is applied at run time (CSS variables and attributes on <html>, see head_html()), so changing a
 * setting needs no theme cache purge. The styles that read them are in scss/moodle/_appearance.scss.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class appearance {

    /** @var string Prefix of the user preferences. */
    const PREF = 'theme_eadtraining_';

    /** @var array[] Fonts: [CSS family name, Google Fonts spec]. 'default' is the theme's own Inter + Manrope. */
    const FONTS = [
        'default' => [null, null],
        'roboto' => ['Roboto', 'Roboto:wght@400;500;700'],
        'poppins' => ['Poppins', 'Poppins:wght@400;500;600;700'],
        'system' => [null, null],
    ];

    /** @var string System font stack (no external request). */
    const SYSTEM_STACK = 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';

    /** @var array[] Corner radius sets: --g-r-sm, --g-r, --g-r-lg, --g-r-xl, --ui-card-r. 'default' keeps the theme's. */
    const RADIUS = [
        'sharp' => ['3px', '4px', '6px', '8px', '6px'],
        'medium' => ['6px', '8px', '12px', '14px', '12px'],
        'rounded' => ['12px', '16px', '24px', '28px', '24px'],
    ];

    /** @var string[] Modes a user can choose. */
    const MODES = ['light', 'dark', 'auto'];

    /** @var string[] Font sizes a user can choose. */
    const FONTSIZES = ['small', 'medium', 'large'];

    /** @var string[] Densities a user can choose. */
    const DENSITIES = ['comfortable', 'compact'];

    /**
     * Whether the page uses this theme (the panel and the styles only exist in it).
     *
     * @param \moodle_page $page
     * @return bool
     */
    public static function applies(\moodle_page $page): bool {
        return $page->theme->name === 'eadtraining';
    }

    /**
     * An admin setting of this theme, or $default when it is not set.
     *
     * @param string $name
     * @param string $default
     * @return string
     */
    protected static function config(string $name, string $default): string {
        $value = get_config('theme_eadtraining', $name);
        return ($value === false || $value === null || $value === '') ? $default : (string) $value;
    }

    /**
     * Whether dark mode may be used (admin setting, on by default).
     *
     * @return bool
     */
    public static function dark_enabled(): bool {
        return (bool) self::config('darkmodeenabled', '1');
    }

    /**
     * The mode used for users who have not chosen one.
     *
     * @return string light, dark or auto
     */
    public static function default_mode(): string {
        if (!self::dark_enabled()) {
            return 'light';
        }
        $mode = self::config('defaultmode', 'light');
        return in_array($mode, self::MODES, true) ? $mode : 'light';
    }

    /**
     * One of the current user's appearance preferences, or '' when not set or not allowed.
     *
     * @param string $name Without the prefix.
     * @param string[] $allowed
     * @return string
     */
    public static function user_pref(string $name, array $allowed): string {
        if (!isloggedin() || isguestuser()) {
            return '';
        }
        $value = (string) get_user_preferences(self::PREF . $name, '');
        return in_array($value, $allowed, true) ? $value : '';
    }

    /**
     * The current user's effective choices.
     *
     * @return array
     */
    public static function effective(): array {
        $mode = self::dark_enabled() ? self::user_pref('mode', self::MODES) : 'light';
        return [
            'mode' => $mode ?: self::default_mode(),
            'fontsize' => self::user_pref('fontsize', self::FONTSIZES) ?: 'medium',
            'density' => self::user_pref('density', self::DENSITIES) ?: 'comfortable',
            'motion' => self::user_pref('motion', ['1']) === '1',
            'contrast' => self::user_pref('contrast', ['1']) === '1',
        ];
    }

    /**
     * The font family name chosen by the admin, or null for the theme's own font / the system font.
     *
     * @return string|null
     */
    public static function font_name(): ?string {
        $custom = trim(preg_replace('/[^A-Za-z0-9 ]/', '', self::config('customfont', '')));
        if ($custom !== '') {
            return $custom;
        }
        return self::FONTS[self::config('fontfamily', 'default')][0] ?? null;
    }

    /**
     * The Google Fonts stylesheet for the chosen font, or null when none is needed.
     *
     * @return string|null
     */
    public static function font_url(): ?string {
        $custom = trim(preg_replace('/[^A-Za-z0-9 ]/', '', self::config('customfont', '')));
        if ($custom !== '') {
            return 'https://fonts.googleapis.com/css2?family=' . str_replace(' ', '+', $custom)
                . ':wght@400;500;600;700&display=swap';
        }
        $spec = self::FONTS[self::config('fontfamily', 'default')][1] ?? null;
        return $spec ? "https://fonts.googleapis.com/css2?family={$spec}&display=swap" : null;
    }

    /**
     * CSS variables for the admin's font, corner and shadow settings. Empty when all are the theme's defaults.
     *
     * ":root:root" so they win over the theme's own :root rules, which load after this <style>.
     *
     * @return string
     */
    public static function admin_css(): string {
        $vars = [];

        $font = self::config('fontfamily', 'default');
        if ($name = self::font_name()) {
            $stack = '"' . $name . '", ' . self::SYSTEM_STACK;
            $vars[] = "--bs-font-sans-serif:{$stack}";
            $vars[] = "--bs-body-font-family:{$stack}";
            $vars[] = "--g-head:{$stack}";
        } else if ($font === 'system') {
            $vars[] = '--bs-font-sans-serif:' . self::SYSTEM_STACK;
            $vars[] = '--bs-body-font-family:' . self::SYSTEM_STACK;
            $vars[] = '--g-head:' . self::SYSTEM_STACK;
        }

        $radius = self::RADIUS[self::config('radius', 'default')] ?? null;
        if ($radius) {
            [$sm, $r, $lg, $xl, $card] = $radius;
            $vars[] = "--g-r-sm:{$sm}";
            $vars[] = "--g-r:{$r}";
            $vars[] = "--g-r-lg:{$lg}";
            $vars[] = "--g-r-xl:{$xl}";
            $vars[] = "--ui-card-r:{$card}";
            $vars[] = "--bs-border-radius-sm:{$sm}";
            $vars[] = "--bs-border-radius:{$r}";
            $vars[] = "--bs-border-radius-lg:{$lg}";
        }

        $shadow = self::config('shadow', 'default');
        if ($shadow === 'none') {
            $vars[] = '--g-shadow-sm:var(--g-rim)';
            $vars[] = '--g-shadow:var(--g-rim)';
            $vars[] = '--g-shadow-lg:var(--g-rim)';
            $vars[] = '--ui-shadow-card:none';
            $vars[] = '--ui-shadow-hover:none';
        } else if ($shadow === 'strong') {
            $vars[] = '--g-shadow-sm:var(--g-rim), 0 2px 4px rgba(16, 40, 74, .1), 0 10px 22px -6px rgba(16, 40, 74, .26)';
            $vars[] = '--g-shadow:var(--g-rim), 0 2px 6px rgba(16, 40, 74, .1), 0 26px 52px -16px rgba(16, 40, 74, .42)';
            $vars[] = '--g-shadow-lg:var(--g-rim), 0 4px 10px rgba(16, 40, 74, .12), 0 44px 84px -24px rgba(16, 40, 74, .5)';
            $vars[] = '--ui-shadow-card:0 2px 4px rgba(16, 40, 74, .08), 0 14px 32px -14px rgba(16, 40, 74, .34)';
            $vars[] = '--ui-shadow-hover:0 4px 10px rgba(16, 40, 74, .1), 0 24px 44px -18px rgba(16, 40, 74, .44)';
        }

        return $vars ? ':root:root{' . implode(';', $vars) . ';}' : '';
    }

    /**
     * HTML for <head>: the admin's font and look, and a tiny script that sets the user's choices on <html>
     * before the page is drawn, so it does not flash in the wrong mode.
     *
     * @return string
     */
    public static function head_html(): string {
        $html = '';
        if ($url = self::font_url()) {
            $html .= '<link rel="preconnect" href="https://fonts.googleapis.com">'
                . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
                . '<link rel="stylesheet" href="' . s($url) . '">';
        }
        if ($css = self::admin_css()) {
            $html .= '<style id="eadtraining-appearance-site">' . $css . '</style>';
        }

        $e = self::effective();
        $attrs = json_encode([
            'data-ui-mode' => $e['mode'],
            'data-ui-fontsize' => $e['fontsize'],
            'data-ui-density' => $e['density'],
            'data-ui-motion' => $e['motion'] ? 'reduce' : 'normal',
            'data-ui-contrast' => $e['contrast'] ? 'high' : 'normal',
        ]);
        $html .= '<script>(function(){var d=document.documentElement,a=' . $attrs . ';'
            . 'for(var k in a){d.setAttribute(k,a[k]);}'
            . 'var m=a["data-ui-mode"],'
            . 'dark=m==="dark"||(m==="auto"&&window.matchMedia&&matchMedia("(prefers-color-scheme: dark)").matches);'
            . 'd.setAttribute("data-bs-theme",dark?"dark":"light");})();</script>';
        return $html;
    }

    /**
     * The colour theme ticked in the panel: the user's own; for a site administrator with none, the site's (theirs
     * is the site's colour theme), when it is one of the choices.
     *
     * @return string a key of palettes::USER_CHOICES, or '' for "Site default"
     */
    protected static function current_colour(): string {
        $mine = palettes::user_key();
        if ($mine === null && palettes::can_set_site() && in_array(palettes::active_key(), palettes::USER_CHOICES, true)) {
            return palettes::active_key();
        }
        return $mine ?? '';
    }

    /**
     * Context for theme_eadtraining/appearance (the panel), with the user's current choices checked.
     *
     * @return array
     */
    public static function panel_context(): array {
        $e = self::effective();
        $option = fn(string $value, string $current, string $label) => [
            'value' => $value,
            'label' => get_string($label, 'theme_eadtraining'),
            'checked' => $value === $current,
        ];

        $modes = [$option('light', $e['mode'], 'appearance_mode_light')];
        if (self::dark_enabled()) {
            $modes[] = $option('dark', $e['mode'], 'appearance_mode_dark');
            $modes[] = $option('auto', $e['mode'], 'appearance_mode_auto');
        }

        // Colour themes: the same choices as on the profile page (palettes::USER_CHOICES), plus the site's.
        $colours = [];
        if (palettes::users_can_choose()) {
            $mine = self::current_colour();
            $all = palettes::all();
            $colours[] = [
                'value' => '',
                'label' => get_string('appearance_colour_site', 'theme_eadtraining'),
                'swatches' => array_slice($all[palettes::active_key()]['swatches'] ?? [], 0, 3),
                'checked' => $mine === '',
            ];
            foreach (palettes::USER_CHOICES as $key) {
                if (!isset($all[$key])) {
                    continue;
                }
                $colours[] = [
                    'value' => $key,
                    'label' => get_string("colortheme_{$key}", 'theme_eadtraining'),
                    'swatches' => array_slice($all[$key]['swatches'] ?? [], 0, 3),
                    'checked' => $mine === $key,
                ];
            }
        }

        return [
            'darkenabled' => self::dark_enabled(),
            'modes' => $modes,
            'hascolours' => !empty($colours),
            'colours' => $colours,
            'sitecolour' => palettes::can_set_site(),
            'fontsizes' => [
                $option('small', $e['fontsize'], 'appearance_size_small'),
                $option('medium', $e['fontsize'], 'appearance_size_medium'),
                $option('large', $e['fontsize'], 'appearance_size_large'),
            ],
            'densities' => [
                $option('comfortable', $e['density'], 'appearance_density_comfortable'),
                $option('compact', $e['density'], 'appearance_density_compact'),
            ],
            'motion' => $e['motion'],
            'contrast' => $e['contrast'],
        ];
    }

    /**
     * Settings for amd/src/appearance.js.
     *
     * @return array
     */
    public static function js_config(): array {
        $e = self::effective();
        return [
            'mode' => $e['mode'],
            'colour' => self::current_colour(),
            // A site administrator's colour choice sets the whole site's colour theme (sitecolortheme.php).
            'sitecolour' => palettes::can_set_site(),
            'sitecoloururl' => (new \moodle_url('/theme/eadtraining/sitecolortheme.php'))->out(false),
            'fontsize' => $e['fontsize'],
            'density' => $e['density'],
            'motion' => $e['motion'],
            'contrast' => $e['contrast'],
            'defaultmode' => self::default_mode(),
        ];
    }

    /**
     * The user preferences the panel saves (for theme_eadtraining_user_preferences()).
     *
     * NULL_ALLOWED: "Reset" saves null to delete a preference, so the site default applies again.
     * permissioncallback: every logged-in user may set their own look.
     *
     * @return array[]
     */
    public static function user_preferences(): array {
        $base = [
            'null' => NULL_ALLOWED,
            'default' => null,
            'permissioncallback' => [\core_user::class, 'is_current_user'],
        ];
        $text = fn(array $choices) => $base + ['type' => PARAM_ALPHA, 'choices' => $choices];
        $flag = $base + ['type' => PARAM_INT, 'choices' => [0, 1]];
        return [
            self::PREF . 'mode' => $text(self::MODES),
            self::PREF . 'fontsize' => $text(self::FONTSIZES),
            self::PREF . 'density' => $text(self::DENSITIES),
            self::PREF . 'motion' => $flag,
            self::PREF . 'contrast' => $flag,
            palettes::USERPREF => $base + ['type' => PARAM_ALPHANUMEXT, 'choices' => palettes::USER_CHOICES],
        ];
    }
}
