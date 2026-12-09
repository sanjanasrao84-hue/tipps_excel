<?php
// Points every "Lecture video: ..." activity of a site at one VdoCipher video, without reseeding.
//
//   - a lecture video that is a page: its [vdo id="..."] code is replaced (added when it has none);
//   - one that is an uploaded video file (seeded before samples/videos/vdocipher.txt had ids): replaced by a page
//     with the VdoCipher player, at the same place in the course, with the same name and description;
//   - switches the VdoCipher filter on, and warns when its API secret is missing;
//   - purges the caches, so the players show at once.
//
//   set TENANT=mindcare
//   php lecturevideos.php --id=d2c2bae4279e4abc89b6787849c82f5b             one video for all of them
//   php lecturevideos.php --id=<id>,<id>,<id>                               several, used in turn
//   php lecturevideos.php --id=<id> --dry-run                               show what would change

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/filterlib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options, $unrecognised] = cli_get_params(['id' => '', 'dry-run' => false, 'help' => false], ['h' => 'help']);
if ($unrecognised) {
    cli_error('Unknown option: ' . implode(', ', $unrecognised));
}
if ($options['help'] || $options['id'] === '') {
    echo "Points every \"Lecture video: ...\" activity at VdoCipher video(s).\n" .
        "Usage: php lecturevideos.php --id=<video id>[,<video id>...] [--dry-run]   (TENANT=<slug> for a tenant)\n";
    exit($options['help'] ? 0 : 1);
}
// Accepts the ids alone or as the full code: [vdo id="..."].
preg_match_all('/[A-Za-z0-9]{32}/', (string) $options['id'], $matches);
$ids = $matches[0];
if (!$ids) {
    cli_error('No VdoCipher video id (32 letters and digits) in --id');
}
$dryrun = (bool) $options['dry-run'];
if (!core_component::get_component_directory('filter_vdocipher')) {
    cli_error('The filter_vdocipher plugin is not installed on this site.');
}

\core\session\manager::set_user(get_admin());
echo 'Site: ' . (getenv('TENANT') ?: '(main site)') . "  $CFG->wwwroot" . ($dryrun ? '  (dry run: nothing changes)' : '') . "\n";

$code = fn(string $id) => "[vdo id=\"$id\"]";
$pagemodule = $DB->get_field('modules', 'id', ['name' => 'page'], MUST_EXIST);
$resourcemodule = $DB->get_field('modules', 'id', ['name' => 'resource'], MUST_EXIST);

$cms = $DB->get_records_sql(
    "SELECT cm.id, cm.course, cm.instance, cm.section, m.name AS modname, c.shortname
       FROM {course_modules} cm
       JOIN {modules} m ON m.id = cm.module
       JOIN {course} c ON c.id = cm.course
      WHERE cm.module IN (:page, :resource) AND cm.deletioninprogress = 0
   ORDER BY c.id, cm.section, cm.id",
    ['page' => $pagemodule, 'resource' => $resourcemodule]);

$gen = null;
$n = 0;
$changed = [];
foreach ($cms as $cm) {
    $instance = $DB->get_record($cm->modname, ['id' => $cm->instance]);
    if (!$instance || !str_starts_with($instance->name, 'Lecture video:')) {
        continue;
    }
    $id = $ids[$n++ % count($ids)];
    $label = "$cm->shortname: $instance->name";

    if ($cm->modname === 'page') {
        $content = preg_match('/\[vdo\s[^\]]*\]/', $instance->content)
            ? preg_replace('/\[vdo\s[^\]]*\]/', $code($id), $instance->content, 1)
            : '<p>' . $code($id) . '</p>' . $instance->content;
        if (!$dryrun) {
            $DB->update_record('page', (object) ['id' => $instance->id, 'content' => $content, 'contentformat' => FORMAT_HTML,
                'timemodified' => time(), 'revision' => $instance->revision + 1]);
            rebuild_course_cache($cm->course, true);
        }
        $changed[] = "page updated      $label -> $id";
        continue;
    }

    // An uploaded video file: a page with the player takes its place.
    if (!$dryrun) {
        $gen ??= \core\test\phpunit\phpunit_util::get_data_generator();
        $sectionnum = $DB->get_field('course_sections', 'section', ['id' => $cm->section]);
        $page = $gen->create_module('page', [
            'course' => $cm->course, 'section' => $sectionnum, 'visible' => 1,
            'name' => $instance->name, 'intro' => $instance->intro, 'introformat' => $instance->introformat,
            'printintro' => 1, 'content' => '<p>' . $code($id) . '</p><p>The slides and lecture notes for this video are ' .
                'in this section. Note one question for the live class.</p>', 'contentformat' => FORMAT_HTML,
        ]);
        // Same place in the section as the file it replaces.
        $course = get_course($cm->course);
        $section = $DB->get_record('course_sections', ['id' => $cm->section]);
        moveto_module(get_fast_modinfo($course)->get_cm($page->cmid), $section, (object) ['id' => $cm->id]);
        course_delete_module($cm->id);
    }
    $changed[] = "file -> page      $label -> $id";
}

foreach ($changed as $line) {
    echo "  $line\n";
}
echo count($changed) ? count($changed) . " lecture video(s)\n" : "No \"Lecture video: ...\" activities on this site.\n";

if (!$dryrun) {
    filter_set_global_state('vdocipher', TEXTFILTER_ON);
    echo "VdoCipher filter: on\n";
    purge_caches();
    echo "Caches purged\n";
}
$secret = (string) get_config('filter_vdocipher', 'csk');
if (strlen($secret) !== 64) {
    echo "\nNOTE: the VdoCipher API secret is " . ($secret === '' ? 'not set' : 'not 64 characters long') .
        ": the pages will not play. Set it in Site administration > Plugins > Filters > VdoCipher, or:\n" .
        "  php admin/cli/cfg.php --component=filter_vdocipher --name=csk --set=<API secret>\n";
}
