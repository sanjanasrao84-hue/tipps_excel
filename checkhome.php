<?php
// Read-only check of what Home's news feed (theme_eadtraining\local\home_feed) gets for one user: the seeded
// psychiatry courses, the site and course announcements, the course updates and the cards Home builds from them.
// Changes nothing.
//
//   php checkhome.php [--user=<username>]      default: the main admin

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params(['user' => '', 'help' => false], ['h' => 'help']);
if ($options['help']) {
    cli_writeln("What Home's feed gets for a user. Changes nothing.\n\nphp checkhome.php [--user=<username>]");
    exit(0);
}
$user = $options['user'] !== '' ? $DB->get_record('user', ['username' => $options['user'], 'deleted' => 0]) : get_admin();
if (!$user) {
    cli_error("No user {$options['user']}");
}
\core\session\manager::set_user($user);
$site = getenv('TENANT') ?: '(main site)';
cli_writeln("Site $site ({$CFG->wwwroot}), user $user->username" . (is_siteadmin($user) ? ' (site admin)' : ''));

$out = function (string $label, $value) {
    cli_writeln(str_pad($label, 34) . (is_array($value) ? implode(' | ', $value) : $value));
};

// Courses.
$psyc = $DB->get_records_select('course', $DB->sql_like('shortname', ':p'), ['p' => 'PSYC3%'], 'id', 'id, shortname');
$out('Psychiatry courses (PSYC3..)', $psyc ? array_column($psyc, 'shortname') : 'none: run seedpsychiatry.php');
$out('All courses on the site', $DB->count_records_select('course', 'id <> ?', [SITEID]));
$out('Courses this user is in', count(enrol_get_all_users_courses($user->id, true, 'id')));

// Forum posts.
$sitenews = $DB->get_record('forum', ['course' => SITEID, 'type' => 'news']);
$out('Site news articles', $sitenews ? $DB->count_records('forum_discussions', ['forum' => $sitenews->id]) : 'no site news forum');
$out('Course announcements (all)', $DB->count_records_sql(
    "SELECT COUNT(1) FROM {forum_discussions} d JOIN {forum} f ON f.id = d.forum WHERE f.type = 'news' AND f.course <> ?",
    [SITEID]));
$out('Course updates (Updates forums)', $DB->count_records_sql(
    "SELECT COUNT(1) FROM {forum_discussions} d JOIN {course_modules} cm ON cm.instance = d.forum
       JOIN {modules} m ON m.id = cm.module AND m.name = 'forum' WHERE cm.idnumber = 'courseupdates'"));
if ($DB->get_manager()->table_exists('logstore_standard_log')) {
    $out('Log entries, last 14 days', $DB->count_records_select('logstore_standard_log', 'timecreated > ?',
        [time() - 14 * DAYSECS]));
    $out('Log store enabled', get_config('tool_log', 'enabled_stores') ?: '(none)');
}

// What the sources return.
if (class_exists('\block_course_announcements\local\announcements')) {
    $ann = \block_course_announcements\local\announcements::fetch(40);
    $out('Announcements source: items', $ann['items'] ? count($ann['items']) . ' of ' . $ann['total'] : '0');
    foreach (array_slice($ann['items'], 0, 5) as $item) {
        cli_writeln('    - ' . ($item['issite'] ? '[site] ' : '[' . strip_tags($item['coursename']) . '] ') . strip_tags($item['title']));
    }
} else {
    $out('Announcements source', 'block_course_announcements not installed');
}
if (class_exists('\block_courseupdates\local\feed')) {
    $out('Update kinds switched on', get_config('block_courseupdates', 'types') ?: '(default)');
    $feed = \block_courseupdates\local\feed::fetch(0, 40, 0, false, null, 'dashboard');
    $kinds = array_count_values(array_column($feed['items'], 'type'));
    $out('Updates source: items', count($feed['items']) . ' of ' . $feed['total'] .
        ($kinds ? ' (' . implode(', ', array_map(fn($k, $n) => "$k $n", array_keys($kinds), $kinds)) . ')' : ''));
} else {
    $out('Updates source', 'block_courseupdates not installed');
}

// Home itself.
if (class_exists('\theme_eadtraining\local\home_feed')) {
    $PAGE->set_context(context_system::instance());
    $home = \theme_eadtraining\local\home_feed::export($OUTPUT);
    $groups = array_count_values(array_column($home['items'], 'group'));
    $out('Home cards', count($home['items']) . ($groups ? ' (' . implode(', ', array_map(fn($k, $n) => "$k $n",
        array_keys($groups), $groups)) . ')' : ''));
    foreach (array_slice($home['items'], 0, 8) as $item) {
        cli_writeln("    - [{$item['group']}] " . strip_tags($item['title']));
    }
}
