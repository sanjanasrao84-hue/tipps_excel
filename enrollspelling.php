<?php
// Changes "Enrol" to "Enroll" in the Moodle core strings learners and teachers see
// (the "Enrol me" button on a course, "Enrol users", ...), without editing core files.
//
//   php enrollspelling.php                       main site (TENANT=<slug> for a tenant)
//   php tenants.php each enrollspelling.php      every site
//
// It writes the same files Site administration > Language > Language customisation writes:
// <dataroot>/lang/en_local/enrol.php and enrol_self.php. Existing customisations in those files are kept.
// Then it resets the string cache so the new wording shows at once.
// To undo: delete those two files (or the lines in them) and purge caches.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');

$changes = [
    'enrol' => [
        'enrol' => 'Enroll',
        'enrolme' => 'Enroll me in this course',
        'enrolusers' => 'Enroll users',
        'enrolcohort' => 'Enroll cohort',
        'enrolcohortusers' => 'Enroll users',
        'enrolxusers' => 'Enroll {$a} users',
    ],
    'enrol_self' => [
        'enrolme' => 'Enroll me',
    ],
];

$dir = $CFG->langlocalroot . '/en_local';
if (!is_dir($dir) && !mkdir($dir, $CFG->directorypermissions, true)) {
    cli_error("Cannot create {$dir}");
}

foreach ($changes as $file => $strings) {
    $path = "{$dir}/{$file}.php";
    $string = [];
    if (is_file($path)) {
        include($path); // Keeps customisations already in the file.
    }
    $string = array_merge($string, $strings);
    ksort($string);

    $out = "<?php\n// Local language customisation (written by enrollspelling.php).\n\ndefined('MOODLE_INTERNAL') || die();\n\n";
    foreach ($string as $id => $text) {
        $out .= '$string[' . var_export((string) $id, true) . '] = ' . var_export((string) $text, true) . ";\n";
    }
    if (file_put_contents($path, $out) === false) {
        cli_error("Cannot write {$path}");
    }
    echo "Wrote {$path}\n";
}

get_string_manager()->reset_caches();
echo "Done. Reload the page to see \"Enroll\".\n";
