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
 * Landing page students: the admin ticks the students the landing page shows and writes what their cards say.
 *
 * The students already shown are always listed, so saving never loses one; the search finds the others.
 *
 * @package   theme_eadtraining
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use theme_eadtraining\local\landing_students;
use theme_eadtraining\local\landing_texts;

require_once(__DIR__ . "/../../config.php");
require_once("{$CFG->libdir}/adminlib.php");

admin_externalpage_setup("theme_eadtraining_landingstudents");
$search = trim(optional_param("search", "", PARAM_NOTAGS));
$url = new moodle_url("/theme/eadtraining/landingstudents.php");

if (($data = data_submitted()) && confirm_sesskey()) {
    landing_texts::save([
        landing_students::HEADINGS["title"] => $data->title ?? "",
        landing_students::HEADINGS["text"] => $data->text ?? "",
    ]);
    $shown = landing_students::save((array) ($data->people ?? []));
    redirect($url, get_string("landingstudents_saved", "theme_eadtraining", $shown), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

$selection = landing_students::selection() ?? [];
$shown = landing_students::users(array_map("intval", array_keys($selection)));
uasort($shown, fn($a, $b) => $selection[$a->id]["order"] <=> $selection[$b->id]["order"]);
[$others, $more] = landing_students::search($search, array_keys($shown));

$export = function (stdClass $user) use ($selection): array {
    $saved = $selection[$user->id] ?? null;
    $fields = [];
    foreach (landing_students::from_profile($user) as $key => $value) {
        $fields[] = [
            "key" => $key,
            "label" => get_string("landingstudents_{$key}", "theme_eadtraining"),
            "value" => $saved[$key] ?? $value,
            "placeholder" => $value !== "" ? $value : get_string("landingstudents_{$key}_example", "theme_eadtraining"),
            "long" => $key === "comment",
        ];
    }
    return [
        "id" => $user->id,
        "fullname" => fullname($user),
        "email" => $user->email,
        "profileurl" => (new moodle_url("/user/profile.php", ["id" => $user->id]))->out(false),
        "show" => $saved !== null,
        "fields" => $fields,
        "order" => $saved["order"] ?? 0,
    ];
};

$originals = landing_texts::model_texts();
$texts = array_merge($originals, landing_texts::changed());
$people = array_map($export, array_values($shown + $others));

$PAGE->set_url($url);
$PAGE->set_title(get_string("landingstudents", "theme_eadtraining"));
$PAGE->set_heading(get_string("landingstudents", "theme_eadtraining"));

echo $OUTPUT->header();
echo $OUTPUT->render_from_template("theme_eadtraining/landingstudents", [
    "action" => $url->out(false),
    "sesskey" => sesskey(),
    "search" => $search,
    "maxlength" => landing_students::MAX_LENGTH,
    "title" => $texts[landing_students::HEADINGS["title"]],
    "originaltitle" => $originals[landing_students::HEADINGS["title"]],
    "text" => $texts[landing_students::HEADINGS["text"]],
    "originaltext" => $originals[landing_students::HEADINGS["text"]],
    "nobodyshown" => !$shown,
    "notfound" => !$others && ($search !== "" || !$shown),
    "more" => $more,
    "people" => $people,
]);
echo $OUTPUT->footer();
