<?php
// Why does the Activity tracker show no data? Runs its web service as a user, exactly as the Dashboard does, and
// prints the result or the full error (with debug info). Changes nothing (except the tracker's 5-minute cache,
// which it clears for that user first so the stats are computed fresh).
//
//   set TENANT=mindcare
//   php trackercheck.php                      as the main admin
//   php trackercheck.php --user=varun.joshi   as another user
//   php trackercheck.php --courseid=5         the block on a course page
define('CLI_SCRIPT', true);
require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['user' => '', 'courseid' => 0, 'help' => false], ['u' => 'user', 'h' => 'help']);
if ($options['help']) {
    echo "php trackercheck.php [--user=<username>] [--courseid=<id>]\n";
    exit(0);
}

$CFG->debug = DEBUG_DEVELOPER;
$CFG->debugdisplay = 1;

$user = $options['user'] !== '' ? $DB->get_record('user', ['username' => $options['user'], 'deleted' => 0])
    : get_admin();
if (!$user) {
    cli_error("No user {$options['user']}");
}
\core\session\manager::set_user($user);
$courseid = (int) $options['courseid'];

cli_writeln("Site: " . (getenv('TENANT') ?: '(main site)') . "   user: $user->username (id $user->id)   course: " .
    ($courseid ?: 'all'));
cli_writeln('Plugin version: ' . (get_config('block_activitytracker', 'version') ?: 'NOT INSTALLED'));
cli_writeln('Web service registered: ' .
    ($DB->record_exists('external_functions', ['name' => 'block_activitytracker_get_stats']) ? 'yes' : 'NO'));
cli_writeln('Theme: ' . ($CFG->theme ?? '?'));

// Fresh stats, not the cached ones.
\cache::make('block_activitytracker', 'stats')->purge();

cli_writeln("\n1. Computing the stats (tracker::build)");
try {
    $data = \block_activitytracker\local\tracker::build($courseid);
    cli_writeln('   OK. Tabs: ' . (implode(', ', array_column($data['tabs'], 'key')) ?: '(none: empty state)'));
} catch (\Throwable $e) {
    cli_writeln('   FAILED: ' . get_class($e) . ': ' . $e->getMessage());
    if (!empty($e->debuginfo)) {
        cli_writeln('   Debug: ' . $e->debuginfo);
    }
    cli_writeln('   at ' . $e->getFile() . ':' . $e->getLine());
    cli_writeln(preg_replace('/^/m', '   ', $e->getTraceAsString()));
    exit(1);
}

// The web service's own steps, without its login check (the command line has no browser session, so Moodle refuses
// every login-required web service there): execute, then the response check against execute_returns().
cli_writeln("\n2. The web service's response check (what the browser receives)");
try {
    $result = \block_activitytracker\external\get_stats::execute($courseid);
    $clean = \core_external\external_api::clean_returnvalue(
        \block_activitytracker\external\get_stats::execute_returns(), $result);
} catch (\Throwable $e) {
    cli_writeln('   FAILED: ' . get_class($e) . ': ' . $e->getMessage());
    if (!empty($e->debuginfo)) {
        cli_writeln('   Debug: ' . $e->debuginfo);
    }
    cli_writeln('   at ' . $e->getFile() . ':' . $e->getLine());
    exit(1);
}
cli_writeln('   OK, ' . strlen(json_encode($clean)) . ' bytes of JSON.');
foreach (['learner', 'teacher', 'overview'] as $view) {
    if (isset($clean[$view])) {
        cli_writeln("   $view: " . substr(json_encode($clean[$view]), 0, 300) . ' ...');
    }
}

// What "Courses you teach" on the Dashboard shows as "Last viewed", per course the user is enrolled in.
cli_writeln("\n3. Last viewed, per course (shown under each course in \"Courses you teach\")");
$courseids = array_keys(enrol_get_my_courses('id'));
if ($courseid) {
    $courseids = array_intersect($courseids, [$courseid]);
}
$last = \block_activitytracker\local\lastviewed::for_courses((int) $user->id, array_values($courseids));
foreach ($courseids as $id) {
    $item = $last[$id] ?? null;
    cli_writeln("   course $id: " . (!$item ? '(nothing viewed yet)'
        : strip_tags($item['sectionname']) . ($item['hasactivity'] ? ' > ' . strip_tags($item['name']) .
            " ({$item['modname']})" : '') . "  [{$item['date']}]  -> " . ($item['url'] ?: $item['sectionurl'])));
}
