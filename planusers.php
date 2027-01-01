<?php
// The users of a site by their active subscription plans, and what each of them gets on Home (Featured Feed, course updates,
// system updates) by the site's own rules. Changes nothing.
//
//   php planusers.php                      everyone with an active plan
//   php planusers.php --all                also the users without one
//   TENANT=<slug> php planusers.php        a tenant   (PowerShell: $env:TENANT="<slug>")

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');

use local_editorial\editor_role;
use local_editorial\post;
use local_editorial\system_updates;
use local_lmssub\access_engine;
use local_lmssub\account_role;
use local_lmssub\plan_manager;

[$options, $unknown] = cli_get_params(['all' => false]);
if ($unknown) {
    cli_error('Unknown option: ' . implode(' ', $unknown));
}
cli_writeln("\nSite: " . (getenv('TENANT') ?: '(main site)') . "  {$CFG->wwwroot}");
if (!class_exists(plan_manager::class) || !get_config('local_lmssub', 'version') || !class_exists(post::class)
        || !post::available()) {
    cli_error('The subscription plugins or the Featured Feed are not installed: run admin/cli/upgrade.php first.');
}

$subscribed = $options['all'] ? '' : 'AND id IN (SELECT userid FROM {local_lmssub_sub})';
$users = $DB->get_records_select('user', "deleted = 0 AND suspended = 0 AND confirmed = 1 AND id <> :guest $subscribed",
    ['guest' => $CFG->siteguest], 'username');
$feeds = system_updates::feeds_id();
$names = $DB->get_records_menu('local_lmssub_plan', null, 'sortorder, id', 'id, name');
$groups = [];
foreach ($users as $user) {
    $planids = access_engine::live_planids((int) $user->id);
    if (!$planids && !$options['all']) {
        continue;
    }
    // In the order of the plans, so that the same plans make the same group.
    $planids = array_values(array_intersect(array_keys($names), $planids));
    $role = (editor_role::has((int) $user->id) ? 'Feed editor, ' : '') . account_role::of_user((int) $user->id)['names'];
    \core\session\manager::set_user($user);
    $courses = array_diff_key(enrol_get_all_users_courses($user->id, true, 'id, shortname'), [$feeds => true]);
    $updates = system_updates::can_see();
    $groups[implode(',', $planids)][] = [$user->username, fullname($user), $role, post::can_read() ? 'YES' : 'NO',
        $updates && $courses ? 'YES' : 'NO', $updates ? 'YES' : 'NO', implode(', ', array_column($courses, 'shortname'))];
}
uksort($groups, fn($a, $b) => [$a === '', substr_count($a, ','), $a] <=> [$b === '', substr_count($b, ','), $b]);

$row = function (array $cells): void {
    $text = '  ';
    foreach ([26, 26, 24, 9, 9, 9, 0] as $i => $width) {
        // Cut to the column, so that the next one stays in line.
        $text .= $width ? core_text::substr($cells[$i], 0, $width - 2)
            . str_repeat(' ', max(2, $width - core_text::strlen($cells[$i]))) : $cells[$i];
    }
    cli_writeln(rtrim($text));
};
$total = 0;
foreach ($groups as $key => $rows) {
    $key = (string) $key;
    $plans = $key === '' ? 'No active plan' : implode(' + ', array_map(fn($id) => $names[$id], explode(',', $key)));
    cli_writeln("\n$plans: " . count($rows) . ' user(s)');
    $row(['Username', 'Name', 'Role', 'Feed', 'Course', 'System', 'Courses']);
    array_map($row, $rows);
    $total += count($rows);
}
cli_writeln("\n$total user(s) in " . count($groups) . ' group(s). Feed, Course, System: what they get on Home.');
