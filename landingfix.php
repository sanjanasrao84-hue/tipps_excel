<?php
// Makes the landing page show the site's courses as cards, in one "All courses" section under the banner.
//
//   php landingfix.php                     main site (TENANT=<slug> for a tenant)
//   php tenants.php each landingfix.php    every site
//   add --dry-run to only report what it would do
//
// The course sections ("Featured courses" psy-featured-courses, "All courses" all-courses) list every course a
// visitor can see by themselves. A copy taken from another site (sitesettings.php, tenants.php syncdesign) or saved
// by an older theme version can carry broken settings, so the course list is never added to it. This script:
//  - turns off "Force users to log in", so visitors see the landing page;
//  - leaves one course section: a new "All courses" section made from the theme's model (the site's courses as
//    cards in a grid), right after the first section (the banner), shown and rebuilt on every visit. The old course
//    sections are removed, "Featured courses" too, so the courses do not show twice;
//  - purges all caches;
//  - builds the course sections as a visitor would and prints how many courses each one shows.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options] = cli_get_params(['dry-run' => false, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Recreates the landing page's course sections so they list this site's courses.\n" .
        "Usage: php landingfix.php [--dry-run]   (TENANT=<slug> for a tenant)\n";
    exit(0);
}
$dry = (bool) $options['dry-run'];
$do = fn(string $what) => print(($dry ? '[dry run] would ' : '') . $what . "\n");

const AUTO_TEMPLATES = ['all-courses', 'psy-featured-courses'];

echo 'Site: ' . (getenv('TENANT') ?: '(main site)') . " ({$CFG->dbname})\n";
$courses = $DB->count_records_select('course', 'id <> ?', [SITEID]);
echo "Courses on this site: $courses\n";

if (!empty($CFG->forcelogin)) {
    $do('turn off "Force users to log in"');
    if (!$dry) {
        set_config('forcelogin', 0);
    }
}
// With "Enable Home" off, Moodle sends every visitor who is not logged in from the landing page to the login page.
if (empty($CFG->enablemyhome)) {
    $do('turn on "Enable Home" (Appearance > Navigation), so visitors are not sent to the login page');
    if (!$dry) {
        set_config('enablemyhome', 1);
    }
}
if ($CFG->theme !== 'eadtraining') {
    cli_error("The site theme is '{$CFG->theme}'. Switch it first: php admin/cli/cfg.php --name=theme --set=eadtraining");
}
if (!get_config('theme_eadtraining', 'homemode')) {
    cli_error('The landing page builder is off here (Moodle\'s own front page is used): run php landingcourses.php');
}

require_once($CFG->dirroot . '/theme/eadtraining/_editor/editor-lib.php');

$pages = $DB->get_records('theme_eadtraining_pages', ['local' => 'home'], 'sort ASC, id ASC');
$auto = array_filter($pages, fn($p) => in_array($p->template, AUTO_TEMPLATES, true));
$others = array_values(array_diff_key($pages, $auto));

// One course section: "All courses" (course cards), right after the first section (the banner). The others that
// list the same courses ("Featured courses") are removed, so the courses do not show twice.
foreach ($auto as $old) {
    $do("remove the old course section {$old->id} ({$old->template})");
}
$do('add the "All courses" section (course cards) right after the first section'
    . ($others ? " ({$others[0]->template})" : ''));

$newids = [];
if (!$dry) {
    $transaction = $DB->start_delegated_transaction();
    if ($auto) {
        $DB->delete_records_list('theme_eadtraining_pages', 'id', array_keys($auto));
    }
    // Every language ('all'), so the section shows whatever language the visitor uses.
    $page = theme_eadtraining_editor_create_page('all-courses', 'all', 'home');
    $info = json_decode($page->info) ?: new stdClass();
    $info->hidden = 0;
    $info->nocache = true;
    $DB->set_field('theme_eadtraining_pages', 'info', json_encode($info, JSON_PRETTY_PRINT), ['id' => $page->id]);

    // New order: first section, the course section, then the rest as they were.
    $order = array_merge(array_slice($others, 0, 1), [$page], array_slice($others, 1));
    foreach ($order as $i => $p) {
        $DB->set_field('theme_eadtraining_pages', 'sort', $i + 1, ['id' => $p->id]);
    }
    $transaction->allow_commit();
    $newids[] = $page->id;
    echo "  section {$page->id} (all-courses) created at position 2\n";
}

if (!$dry) {
    purge_all_caches();
    echo "Caches purged.\n";
}

// Check: build the course sections as a visitor who is not logged in.
echo "\nWhat a visitor gets:\n";
$PAGE->set_url('/');
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('frontpage');
$PAGE->force_theme('eadtraining');
$check = $dry ? $auto : $DB->get_records_list('theme_eadtraining_pages', 'id', $newids);
$total = 0;
foreach ($check as $page) {
    if (empty($page->html)) {
        continue;
    }
    try {
        $compiled = theme_eadtraining_compile_pages([$page], 'all', false);
        $html = (string) ($compiled->pages[0]->html ?? '');
        preg_match_all('#course/view\.php\?id=(\d+)#', $html, $m);
        $n = count(array_unique($m[1]));
        $total = max($total, $n);
        $empty = strpos($html, '__empty') !== false;
        echo "  section {$page->id} ({$page->template}): $n courses" . ($empty ? ' ("No courses available yet.")' : '') . "\n";
    } catch (Throwable $e) {
        echo "  section {$page->id} ({$page->template}): FAILED: " . $e->getMessage() . ' at ' . $e->getFile() . ':' .
            $e->getLine() . "\n";
    }
}

echo "\n";
if ($dry) {
    echo "Dry run: nothing changed.\n";
} else if ($courses && !$total) {
    echo "The sections still list no courses although the site has $courses: paste this output to the developer.\n";
} else {
    echo "Done. Open " . $CFG->wwwroot . "/ in a private window (logged-in users go to their Dashboard).\n";
}
