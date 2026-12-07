<?php
// Read-only: why does (or doesn't) the landing page list courses? Changes nothing.
//
//   php landingcheck.php                     main site (TENANT=<slug> for a tenant)
//   php tenants.php each landingcheck.php    every site
//
// Runs as a visitor who is not logged in (as CLI scripts do), so the course counts are what such a visitor sees.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->dirroot . '/course/lib.php');

$problems = [];
$say = fn(string $label, $value) => printf("%-46s %s\n", $label, $value);

echo 'Site: ' . (getenv('TENANT') ?: '(main site)') . "  {$CFG->wwwroot}  (database {$CFG->dbname})\n\n";

// 1. Can a visitor reach the landing page at all?
$say('Theme', $CFG->theme);
$say('Force users to log in (forcelogin)', empty($CFG->forcelogin) ? 'no' : 'YES');
if (!empty($CFG->forcelogin)) {
    $problems[] = 'Force users to log in is on: visitors are sent to the login page and never see the landing page. '
        . 'Turn it off: php admin/cli/cfg.php --name=forcelogin --set=0';
}
$say('Enable Home (enablemyhome)', empty($CFG->enablemyhome) ? 'NO' : 'yes');
if (empty($CFG->enablemyhome)) {
    $problems[] = '"Enable Home" is off: Moodle sends every visitor who is not logged in to the login page. '
        . 'Turn it on: php landingfix.php (or php admin/cli/cfg.php --name=enablemyhome --set=1)';
}
$say('Home page for logged-in users (defaulthomepage)', ['0' => 'Site home', '1' => 'Dashboard', '3' => 'My courses']
    [(string) ($CFG->defaulthomepage ?? '1')] ?? (string) $CFG->defaulthomepage);
if ((string) ($CFG->defaulthomepage ?? '1') !== '0') {
    echo "    (logged-in users land on their Dashboard / My courses; log out or open a private window to see the landing page)\n";
}
if ($CFG->theme !== 'eadtraining') {
    $problems[] = "The theme is '{$CFG->theme}': the landing page sections belong to eadtraining. "
        . 'Switch: php admin/cli/cfg.php --name=theme --set=eadtraining';
}

// 2. Which courses exist, and which can a visitor see?
$all = $DB->count_records_select('course', 'id <> ?', [SITEID]);
$visible = $DB->count_records_select('course', 'id <> ? AND visible = 1', [SITEID]);
$say('Courses on this site', "$all ($visible visible, " . ($all - $visible) . ' hidden)');
$hiddencats = $DB->count_records('course_categories', ['visible' => 0]);
$say('Hidden course categories', $hiddencats);
$seen = core_course_category::top()->get_courses(['recursive' => true]);
$say('Courses a visitor can see', count($seen));
foreach (array_slice($seen, 0, 10) as $course) {
    echo "    - {$course->shortname}: " . format_string($course->fullname) . "\n";
}
if (!$all) {
    $problems[] = 'There are no courses on this site. Create some, or seed: php seed.php (TENANT=<slug>) / php seedtenants.php';
} else if (!count($seen)) {
    $problems[] = 'Courses exist but a visitor sees none: they are hidden, in hidden categories, or both. '
        . 'Show them (course settings > Visibility, or the eye icon in Site administration > Courses > Manage).';
}

// 3. What does the landing page consist of?
$homemode = get_config('theme_eadtraining', 'homemode');
$say('Landing page builder (theme_eadtraining homemode)', $homemode ? 'on' : 'off');
if ($homemode) {
    $sections = $DB->get_records('theme_eadtraining_pages', ['local' => 'home'], 'sort ASC, id ASC');
    $say('Landing page sections', count($sections));
    $listing = 0;
    foreach ($sections as $s) {
        $info = json_decode((string) $s->info);
        $hidden = !empty($info->hidden);
        $lists = in_array($s->template, ['all-courses', 'psy-featured-courses'], true);
        $picked = [];
        foreach ((array) ($info->savedata ?? []) as $data) {
            foreach ((array) ($data->courseid ?? []) as $id) {
                if ((int) $id > 0) {
                    $picked[] = (int) $id . ($DB->record_exists('course', ['id' => $id]) ? '' : ' (MISSING)');
                }
            }
        }
        printf("    %-4d %-26s lang %-4s %s%s%s\n", $s->id, $s->template, $s->lang, $hidden ? 'HIDDEN ' : '',
            $lists ? 'lists courses automatically' : '', $picked ? 'picked courses: ' . implode(', ', $picked) : '');
        if ($lists && !$hidden && in_array($s->lang, ['all', $CFG->lang], true)) {
            $listing++;
        }
    }
    if (!$listing) {
        $problems[] = 'No visible section lists courses (in language "all" or the site language ' . $CFG->lang . '). '
            . 'Add one: php landingcourses.php';
    }
} else {
    $items = fn($v) => implode(',', array_filter(explode(',', (string) $v), 'strlen'));
    $say('Front page items, visitors (frontpage)', $items($CFG->frontpage ?? '') ?: '(none)');
    $say('Front page items, logged in (frontpageloggedin)', $items($CFG->frontpageloggedin ?? '') ?: '(none)');
    if (!in_array(FRONTPAGEALLCOURSELIST, explode(',', (string) ($CFG->frontpage ?? '')), true)) {
        $problems[] = 'The front page does not include "List of all courses" for visitors. Add it: php landingcourses.php';
    }
}

echo "\n";
if ($problems) {
    echo "WHY THE COURSES ARE NOT SHOWN:\n";
    foreach ($problems as $i => $p) {
        echo '  ' . ($i + 1) . ". $p\n";
    }
} else {
    echo "Nothing wrong found: a visitor should see " . count($seen) . " courses on the landing page.\n"
        . "If they still do not show: purge caches (php admin/cli/purge_caches.php) and open the site in a private window.\n";
}
