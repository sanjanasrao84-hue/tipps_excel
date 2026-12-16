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
 * Landing page texts and faculty: the admin hides sections of the landing page and adds own ones, changes the headings and
 * texts, ticks the faculty users it shows, writes what their cards say, and manages the frequently asked questions.
 * Sub-sections (tabs) are managed here too. Five forms, saved on their own.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use theme_eadtraining\local\landing_cards;
use theme_eadtraining\local\landing_faculty;
use theme_eadtraining\local\landing_faq;
use theme_eadtraining\local\landing_sections;
use theme_eadtraining\local\landing_tabs;
use theme_eadtraining\local\landing_texts;

require_once(__DIR__ . "/../../config.php");
require_once("{$CFG->libdir}/adminlib.php");

admin_externalpage_setup("theme_eadtraining_landingfaculty");
$url = new moodle_url("/theme/eadtraining/landingfaculty.php");

if (($data = data_submitted()) && confirm_sesskey()) {
    if (isset($data->texts)) {
        $refused = landing_texts::save((array) $data->texts);
        landing_texts::save_shown((array) ($data->showtext ?? []));
        landing_sections::save_shown((array) ($data->showsection ?? []));
        redirect($url, $refused ? get_string("landingtexts_refused", "theme_eadtraining", implode(", ", $refused))
            : get_string("landingtexts_saved", "theme_eadtraining"), null,
            $refused ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS);
    }
    if (isset($data->savesections)) {
        landing_texts::save_names(landing_sections::HEADINGS, (array) ($data->names ?? []));
        $incomplete = landing_sections::save((array) ($data->shown ?? []), (array) ($data->custom ?? []));
        // After the sections, so that a sub-section can be in any that is left.
        $incompletetabs = landing_tabs::save((array) ($data->owntabs ?? []), (array) ($data->tabs ?? []));
        $messages = array_filter([$incomplete ? "landingsections_incomplete" : "", $incompletetabs ? "landingtabs_incomplete" : ""]);
        redirect($url, implode(" ", array_map(fn($key) => get_string($key, "theme_eadtraining"), $messages ?: ["landingsections_saved"])), null,
            $messages ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS);
    }
    if (isset($data->savecards)) {
        $incomplete = landing_cards::save((string) $data->savecards, (array) ($data->cards ?? []), !empty($data->separate),
            isset($data->level) ? (int) $data->level : null);
        redirect($url, get_string($incomplete ? "landingcards_incomplete" : "landingcards_saved", "theme_eadtraining"), null,
            $incomplete ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS);
    }
    if (isset($data->savefaq)) {
        landing_texts::save([landing_faq::HEADING => $data->faqheading ?? ""]);
        $incomplete = landing_faq::save((array) ($data->faq ?? []));
        redirect($url, get_string($incomplete ? "landingfaq_incomplete" : "landingfaq_saved", "theme_eadtraining"), null,
            $incomplete ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS);
    }
    $shown = landing_faculty::save((array) ($data->people ?? []));
    redirect($url, get_string("landingfaculty_saved", "theme_eadtraining", $shown), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

$selection = landing_faculty::selection();
$people = [];
foreach (landing_faculty::users() as $user) {
    $saved = $selection[$user->id] ?? null;
    $profile = landing_faculty::from_profile($user);
    $fields = [];
    foreach ($profile as $key => $value) {
        $fields[] = [
            "key" => $key,
            "label" => get_string("landingfaculty_{$key}", "theme_eadtraining"),
            "value" => $saved[$key] ?? $value,
            // Left empty, the card takes the profile's text; without one, an example of what to write.
            "placeholder" => $value !== "" ? $value : get_string("landingfaculty_{$key}_example", "theme_eadtraining"),
        ];
    }
    $people[] = [
        "id" => $user->id,
        "fullname" => fullname($user),
        "email" => $user->email,
        "roles" => implode(", ", $user->rolenames),
        "profileurl" => (new moodle_url("/user/profile.php", ["id" => $user->id]))->out(false),
        "show" => $saved !== null,
        "fields" => $fields,
        "order" => $saved["order"] ?? 0,
    ];
}
// The people shown first, in their order on the page.
usort($people, fn($a, $b) => [!$a["show"], $a["order"]] <=> [!$b["show"], $b["order"]]);

$PAGE->set_url($url);
$PAGE->set_title(get_string("landingfaculty", "theme_eadtraining"));
$PAGE->set_heading(get_string("landingfaculty", "theme_eadtraining"));

echo $OUTPUT->header();
echo $OUTPUT->render_from_template("theme_eadtraining/landingfaculty", [
    "action" => $url->out(false),
    "sesskey" => sesskey(),
    "maxlength" => landing_faculty::MAX_LENGTH,
    "unsaved" => $selection === null,
    "haspeople" => (bool) $people,
    "people" => $people,
    "textmaxlength" => landing_texts::MAX_LENGTH,
    "sections" => landing_texts::export_form(),
    "faq" => landing_faq::export_form(),
    "pagesections" => landing_sections::export_form(),
    "cardsections" => landing_cards::export_form(),
]);
echo $OUTPUT->footer();
