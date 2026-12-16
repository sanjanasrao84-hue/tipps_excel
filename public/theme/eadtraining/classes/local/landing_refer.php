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
 * The referral banner, the last section of the Dashboard. The admin changes its texts and its button's link, and hides
 * it, with the landing page's sections (landingfaculty.php).
 *
 * @package    theme_eadtraining
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing_refer {

    /**
     * Context of theme_eadtraining/dashboard_refer, whose output has to go through landing_texts::remove_hidden(); null when the admin hid the banner.
     *
     * @return array|null
     */
    public static function export(): ?array {
        global $CFG;

        if (isset(landing_sections::hidden()['refer'])) {
            return null;
        }
        $text = array_merge(landing_texts::model_texts(), landing_texts::for_page());
        $css = '/theme/eadtraining/_editor/model/tipps-refer/style.css';
        // Without a link there is nothing for the button to open.
        $url = landing_sections::url($text['tipps_refer_link']);
        return [
            'cssurl' => $CFG->wwwroot . $css . '?v=' . filemtime($CFG->dirroot . $css),
            'tag' => $text['tipps_refer_tag'],
            'title' => $text['tipps_refer_title'],
            'text' => $text['tipps_refer_text'],
            'button' => $url !== null ? ['label' => $text['tipps_refer_go'], 'url' => $url] : null,
        ];
    }
}
