<?php
// Makes the site's landing page show the site's own courses.
//
//   php landingcourses.php                     main site (TENANT=<slug> for a tenant)
//   php tenants.php each landingcourses.php    every site
//   add --dry-run to only report what it would do
//
// Every tenant has its own database, so the courses listed are always that tenant's own courses.
//
// What it does (safe to run again: it never adds a second course section):
//  - turns off "Force users to log in", so visitors who are not logged in see the landing page and its courses;
//    a site with no courses shows "No courses available yet." in its course sections.
//  - theme_eadtraining landing page (page builder, "homemode" on): when no section lists courses automatically,
//    adds the "All courses" section right after the first section (usually the hero banner). The section, new or
//    existing, is set to be rebuilt on every visit, so a course added later shows at once (the other sections
//    stay cached for a day).
//  - Moodle's own front page (homemode off): adds "List of all courses" to the front page items for visitors
//    and for logged-in users, if missing.
//  - Reports hand-picked course sections ("Courses" models) whose courses do not exist on this site, for
//    example after copying a landing page from another site with sitesettings.php.
// Then purges the landing page cache.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options] = cli_get_params(['dry-run' => false, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Makes the landing page list this site's own courses.\n" .
        "Usage: php landingcourses.php [--dry-run]   (TENANT=<slug> for a tenant)\n";
    exit(0);
}
$dry = (bool) $options['dry-run'];
$do = fn(string $what) => print(($dry ? '[dry run] would ' : '') . $what . "\n");

echo 'Site: ' . (getenv('TENANT') ?: '(main site)') . " ({$CFG->dbname})\n";

$courses = $DB->count_records_select('course', 'id <> :site', ['site' => SITEID]);
echo "Courses on this site: {$courses}\n";

// Open: visitors who are not logged in see the landing page and its courses, not the login page.
if (!empty($CFG->forcelogin)) {
    $do('turn off "Force users to log in", so visitors see the landing page and its courses');
    if (!$dry) {
        set_config('forcelogin', 0);
    }
} else {
    echo "Visitors can open the landing page (Force users to log in is off).\n";
}
// With "Enable Home" off, Moodle sends every visitor who is not logged in from the landing page to the login page.
if (empty($CFG->enablemyhome)) {
    $do('turn on "Enable Home" (Appearance > Navigation), so visitors are not sent to the login page');
    if (!$dry) {
        set_config('enablemyhome', 1);
    }
}

if ($CFG->theme !== 'eadtraining') {
    echo "The site theme is '{$CFG->theme}', not eadtraining: nothing to do. Switch it with\n" .
        "  php admin/cli/cfg.php --name=theme --set=eadtraining   (then run this again)\n";
    exit(0);
}

// Sections that list the visitor's courses by themselves (no course picked by hand).
const AUTO_TEMPLATES = ['all-courses', 'psy-featured-courses'];
// Sections where an admin picks courses by id.
const PICKED_TEMPLATES = ['courses', 'my-courses', 'my-courses-3', 'my-courses-4', 'my-courses-minimalist',
    'my-courses-minimalist-3', 'my-courses-minimalist-4'];

if (get_config('theme_eadtraining', 'homemode')) {
    require_once($CFG->dirroot . '/theme/eadtraining/_editor/editor-lib.php');

    $pages = $DB->get_records('theme_eadtraining_pages', ['local' => 'home'], 'sort ASC, id ASC');
    $auto = array_filter($pages, fn($p) => in_array($p->template, AUTO_TEMPLATES, true));

    if (!$auto) {
        $do('add the "All courses" section to the landing page');
        if (!$dry) {
            // Every language ('all'), so the section shows whatever language the visitor uses.
            $page = theme_eadtraining_editor_create_page('all-courses', 'all', 'home');
            // Right after the first section; the rest move down one place.
            $first = reset($pages);
            $sort = $first ? (int) $first->sort + 1 : 1;
            $DB->execute('UPDATE {theme_eadtraining_pages} SET sort = sort + 1 WHERE local = ? AND sort >= ? AND id <> ?',
                ['home', $sort, $page->id]);
            $DB->set_field('theme_eadtraining_pages', 'sort', $sort, ['id' => $page->id]);
            $auto = [$page->id => $DB->get_record('theme_eadtraining_pages', ['id' => $page->id])];
        }
    } else {
        foreach ($auto as $p) {
            echo "Landing page already has a course section: {$p->template} (section {$p->id})\n";
        }
    }

    foreach ($auto as $p) {
        $info = json_decode((string) $p->info) ?: new stdClass();
        if (!empty($info->hidden)) {
            $do("show the hidden course section {$p->id}");
            $info->hidden = 0;
        }
        if (empty($info->nocache)) {
            $do("rebuild course section {$p->id} on every visit, so new courses show at once");
            $info->nocache = true;
        }
        if (!$dry) {
            $DB->set_field('theme_eadtraining_pages', 'info', json_encode($info, JSON_PRETTY_PRINT), ['id' => $p->id]);
        }
    }

    // Hand-picked courses that are not on this site.
    foreach ($pages as $p) {
        if (!in_array($p->template, PICKED_TEMPLATES, true)) {
            continue;
        }
        $info = json_decode((string) $p->info);
        $missing = [];
        foreach ($info->savedata ?? [] as $data) {
            $id = (int) ($data->courseid ?? 0);
            if ($id > 0 && !$DB->record_exists('course', ['id' => $id])) {
                $missing[] = $id;
            }
        }
        if ($missing) {
            echo "Check section {$p->id} ({$p->template}): its picked course ids " . implode(', ', $missing) .
                " do not exist on this site. Pick this site's courses in the landing page editor.\n";
        }
    }

    if (!$dry) {
        cache::make('theme_eadtraining', 'frontpage_cache')->purge();
    }
} else {
    echo "The landing page builder is off: Moodle's own front page is used.\n";
    foreach (['frontpage' => 'visitors', 'frontpageloggedin' => 'logged-in users'] as $name => $who) {
        $items = array_filter(explode(',', (string) ($CFG->$name ?? '')), 'strlen');
        if (in_array(FRONTPAGEALLCOURSELIST, $items, true)) {
            echo "Front page already lists all courses for {$who}.\n";
            continue;
        }
        $do("add \"List of all courses\" to the front page for {$who}");
        if (!$dry) {
            // First, so the courses are what the page opens with.
            array_unshift($items, FRONTPAGEALLCOURSELIST);
            set_config($name, implode(',', $items));
        }
    }
}

echo ($dry ? "Dry run: nothing changed.\n" : "Done.\n");
