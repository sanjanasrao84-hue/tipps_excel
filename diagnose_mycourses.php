<?php
// Read-only check of what a user's "My courses" page (my/courses.php) depends on. Changes nothing.
//
//   php diagnose_mycourses.php <username>          main site (TENANT=<slug> for a tenant)
//   cmd:  set TENANT=mindcare && php diagnose_mycourses.php aryan.naidu

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/my/lib.php');
require_once($CFG->libdir . '/enrollib.php');

[$options, $unrecognised] = cli_get_params(['help' => false], ['h' => 'help']);
$username = $unrecognised[0] ?? '';
if ($options['help'] || $username === '') {
    echo "Usage: php diagnose_mycourses.php <username>   (TENANT=<slug> for a tenant)\n";
    exit($options['help'] ? 0 : 1);
}

$ok = fn(bool $good, string $text) => print(($good ? '  OK    ' : '  PROBLEM ') . $text . "\n");

echo "Site:     " . (getenv('TENANT') ?: '(main site)') . "  {$CFG->wwwroot}\n";
echo "Code:     " . trim((string) @shell_exec('git -C ' . escapeshellarg(__DIR__) . ' log --oneline -1')) . "\n";
echo "PHP:      " . PHP_VERSION . "\n";
echo "Moodle:   {$CFG->release}\n";
echo "Theme:    {$CFG->theme}\n\n";

// The user.
$user = $DB->get_record('user', ['username' => core_text::strtolower($username), 'mnethostid' => $CFG->mnet_localhost_id]);
$ok((bool) $user, "user '{$username}' exists");
if (!$user) {
    exit(1);
}
$ok(!$user->deleted, 'not deleted');
$ok(!$user->suspended, 'not suspended');
$ok((bool) $user->confirmed, 'confirmed');
echo "          auth: {$user->auth}, last login: " . ($user->lastlogin ? userdate($user->lastlogin) : 'never') . "\n\n";

// Courses the page lists (active enrolments in visible courses, as block_myoverview gets them).
$all = enrol_get_all_users_courses($user->id, false, 'id, fullname, visible');
$active = enrol_get_all_users_courses($user->id, true, 'id, fullname, visible');
$ok(count($active) > 0, 'active enrolments: ' . count($active) . ' (all, incl. suspended/ended: ' . count($all) . ')');
foreach ($all as $course) {
    echo '          - ' . format_string($course->fullname) . (isset($active[$course->id]) ? '' : '  [not active]') .
        ($course->visible ? '' : '  [course hidden]') . "\n";
}
echo "\n";

// The block that draws the course list, and the page it sits on.
$block = $DB->get_record('block', ['name' => 'myoverview']);
$ok($block && $block->visible, 'block_myoverview installed and enabled' . ($block ? '' : ' (not installed)'));
$page = my_get_page(null, MY_PAGE_PUBLIC, MY_PAGE_COURSES);
$ok((bool) $page, 'default My courses page exists' . ($page ? " (id {$page->id})" : ''));
if ($page) {
    $instances = $DB->count_records('block_instances',
        ['blockname' => 'myoverview', 'pagetypepattern' => 'my-index', 'subpagepattern' => $page->id]);
    $ok($instances > 0, "Course overview block on the default My courses page: {$instances}");
}
$own = my_get_page($user->id, MY_PAGE_PRIVATE, MY_PAGE_COURSES);
if ($own && (!$page || $own->id != $page->id)) {
    $instances = $DB->count_records('block_instances',
        ['blockname' => 'myoverview', 'pagetypepattern' => 'my-index', 'subpagepattern' => $own->id]);
    $ok($instances > 0, "the user's own My courses page (id {$own->id}) has the Course overview block: {$instances}");
}
echo "\n";

// Settings that hide the page or its menu link.
echo '          forcelogin: ' . (empty($CFG->forcelogin) ? 'off' : 'on') .
    ', defaulthomepage: ' . ($CFG->defaulthomepage ?? '(unset)') . "\n";
$ok(get_config('theme_eadtraining', 'version') !== false, 'theme_eadtraining installed (version ' .
    get_config('theme_eadtraining', 'version') . ')');
echo "\nSend this whole output.\n";
