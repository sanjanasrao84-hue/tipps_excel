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

namespace theme_eadtraining\output;

use Exception;

/**
 * phpcs:disable moodle.PHP.ForbiddenGlobalUse.BadGlobal
 *
 * Renderers footer
 *
 * @package   theme_eadtraining
 * @copyright 2025 Eduardo Kraus {@link https://eduardokraus.com}
 * @copyright based on work by 2012 Bas Brands, www.basbrands.nl
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class footer_renderer {
    /** @var string Default footer text. {poweredbylogo}: the Summit Solutions logo (pix/poweredby.svg). */
    const DEFAULT_COPYWRITER_TEXT = 'Powered by {poweredbylogo}';

    /** @var string The default before, still saved on older sites: shown as the current default. */
    const OLD_COPYWRITER_TEXT = 'Powered by <a href="https://moodle.org" target="_blank">Moodle</a>';

    /**
     * Mustache data
     *
     * @return array
     * @throws Exception
     */
    public static function mustache_data() {
        global $PAGE;

        $cache = \cache::make("theme_eadtraining", "data_cache");
        $cachekey = "mustache_data";
        if (!$PAGE->user_is_editing() && $cache->has($cachekey)) {
            return json_decode($cache->get($cachekey), true);
        }

        $data = [
            "footercount" => 0,
            "footercontents" => [],
            "footer_show_copywriter" => get_config("theme_eadtraining", "footer_show_copywriter"),
            "footer_copywriter_text" => self::get_copywriter_text(),
        ];
        for ($i = 1; $i <= 4; $i++) {
            $footertitle = get_config("theme_eadtraining", "footer_title_{$i}");
            $footerhtml = get_config("theme_eadtraining", "footer_html_{$i}");
            if (isset($footerhtml[5])) {
                $data["footercount"]++;
                $data["footercontents"][] = [
                    "footertitle" => $footertitle,
                    "footerhtml" => $footerhtml,
                ];
            }
        }

        $cache->set($cachekey, json_encode($data));

        return $data;
    }

    /**
     * reset_cache
     *
     * Settings callback: resets theme caches and the cached footer data.
     */
    public static function reset_cache() {
        theme_reset_all_caches();
        \cache::make("theme_eadtraining", "data_cache")->delete("mustache_data");
    }

    /**
     * get_copywriter_text
     *
     * @return string
     */
    public static function get_copywriter_text() {
        global $OUTPUT;

        $text = get_config("theme_eadtraining", "footer_copywriter_text");
        if ($text === false || trim($text) === self::OLD_COPYWRITER_TEXT) {
            $text = self::DEFAULT_COPYWRITER_TEXT;
        }
        $text = format_text($text, FORMAT_HTML, ["context" => \context_system::instance()]);

        return str_replace("{poweredbylogo}", '<img src="' . $OUTPUT->image_url("poweredby", "theme_eadtraining")
            . '" alt="Summit Solutions" height="18"'
            . ' style="height: 18px; width: auto; margin-left: .25rem; vertical-align: middle;">', $text);
    }

    /**
     * get_footer_color
     *
     * @param string $bgcolor
     * @param string $darkcolor
     * @param string $lightcolor
     * @return float|null
     */
    public static function get_footer_color($bgcolor, $darkcolor, $lightcolor) {
        // Remove o # e garante que tenha 6 caracteres.
        $bgcolor = ltrim($bgcolor, "#");
        if (strlen($bgcolor) !== 6) {
            return $darkcolor; // Invalid color.
        }

        // Converte para números (base 16).
        $r = hexdec(substr($bgcolor, 0, 2));
        $g = hexdec(substr($bgcolor, 2, 2));
        $b = hexdec(substr($bgcolor, 4, 2));

        // Calcula a luminância percebida (fórmula de acessibilidade W3C).
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

        return $luminance > 0.6 ? $darkcolor : $lightcolor;
    }
}
