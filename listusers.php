<?php
// Lists a site's users with their roles and the courses they are in: a line per user and course, then their roles
// outside courses (whole site or a category). Reads only, changes nothing.
//
//   php listusers.php                         main site (TENANT=<slug> for a tenant)
//   php tenants.php each listusers.php        main site and every tenant
//   --role=practitioner,psychologist          only these roles (short names, see listcourses.php)
//   --csv=C:/folder/users.csv                 to a file for Excel instead (a tenant's slug is added to its name).
//                                             It holds personal data: keep it out of git and out of public/

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unknown] = cli_get_params(['role' => '', 'csv' => '']);
if ($unknown) {
    cli_error('Unknown option: ' . implode(' ', $unknown));
}
$only = array_filter(array_map('trim', explode(',', strtolower((string) $options['role']))));
$tenant = getenv('TENANT') ?: '';

$rolenames = [];
foreach (role_fix_names(get_all_roles()) as $role) {
    $rolenames[$role->id] = ['short' => $role->shortname, 'name' => $role->localname];
}
if ($missing = array_diff($only, array_column($rolenames, 'short'))) {
    cli_error('No role with the short name: ' . implode(', ', $missing));
}

$users = $DB->get_records_select('user', 'deleted = 0 AND id <> ?', [$CFG->siteguest], 'lastname, firstname, id',
    'id, username, firstname, lastname, email, suspended');
$courses = $DB->get_records_select_menu('course', 'id <> ?', [SITEID], '', 'id, fullname');
$categories = $DB->get_records_menu('course_categories', null, '', 'id, name');

// Places of each user: 'c<course id>' for a course, else a site or category role. Place => role ids.
$places = $labels = [];
$rows = $DB->get_recordset_sql(
    "SELECT ra.id, ra.userid, ra.roleid, ctx.contextlevel, ctx.instanceid
       FROM {role_assignments} ra
       JOIN {context} ctx ON ctx.id = ra.contextid
      WHERE ctx.contextlevel IN (?, ?, ?)", [CONTEXT_SYSTEM, CONTEXT_COURSECAT, CONTEXT_COURSE]);
foreach ($rows as $row) {
    if ($row->contextlevel == CONTEXT_COURSE) {
        if (!isset($courses[$row->instanceid])) {
            continue;   // The front page.
        }
        $place = 'c' . $row->instanceid;
        $labels[$place] = $courses[$row->instanceid];
    } else if ($row->contextlevel == CONTEXT_COURSECAT) {
        $place = 'k' . $row->instanceid;
        $labels[$place] = '(category: ' . ($categories[$row->instanceid] ?? '?') . ')';
    } else {
        $place = 'site';
        $labels[$place] = '(whole site)';
    }
    $places[$row->userid][$place][$row->roleid] = true;
}
$rows->close();

// Enrolments: active when at least one of them is (switched on, not suspended, within its dates).
$active = [];
$now = time();
$rows = $DB->get_recordset_sql(
    "SELECT ue.id, ue.userid, e.courseid, ue.status, ue.timestart, ue.timeend, e.status AS methodstatus
       FROM {user_enrolments} ue
       JOIN {enrol} e ON e.id = ue.enrolid");
foreach ($rows as $row) {
    if (!isset($courses[$row->courseid])) {
        continue;
    }
    $place = 'c' . $row->courseid;
    $labels[$place] = $courses[$row->courseid];
    $places[$row->userid][$place] = $places[$row->userid][$place] ?? [];
    $active[$row->userid][$place] = !empty($active[$row->userid][$place])
        || ($row->status == 0 && $row->methodstatus == 0 && $row->timestart <= $now && (!$row->timeend || $row->timeend > $now));
}
$rows->close();

$admins = array_fill_keys(explode(',', $CFG->siteadmins), true);
$out = [];
$people = [];
foreach ($users as $user) {
    $mine = $places[$user->id] ?? [];
    uksort($mine, fn($a, $b) => strnatcasecmp($labels[$a], $labels[$b]));
    if (isset($admins[$user->id]) && !$only) {
        $out[] = [$user, 'Site administrator', '(whole site)', ''];
        $people[$user->id] = true;
    }
    foreach ($mine as $place => $roleids) {
        $roles = array_intersect_key($rolenames, $roleids);
        if ($only && !array_intersect($only, array_column($roles, 'short'))) {
            continue;
        }
        $status = $place[0] !== 'c' ? '' : (!isset($active[$user->id][$place]) ? 'not enrolled'
            : ($active[$user->id][$place] ? 'active' : 'inactive'));
        $out[] = [$user, implode(', ', array_column($roles, 'name')) ?: '(no role)', $labels[$place], $status];
        $people[$user->id] = true;
    }
    if (!$mine && !isset($admins[$user->id]) && !$only) {
        $out[] = [$user, '(no role)', '(no course)', ''];
        $people[$user->id] = true;
    }
}
$cells = fn(array $line) => [trim($line[0]->firstname . ' ' . $line[0]->lastname) . ($line[0]->suspended ? ' [suspended]' : ''),
    $line[0]->username, $line[0]->email, $line[1], $line[2], $line[3]];
$head = ['NAME', 'USERNAME', 'EMAIL', 'ROLE', 'COURSE', 'ENROLMENT'];

echo "\nSite: " . ($tenant ?: '(main site)') . "  {$CFG->wwwroot}  (database {$CFG->dbname})\n\n";
if ($options['csv'] !== '') {
    $file = (string) $options['csv'];
    $file = $tenant === '' ? $file : preg_replace('/(\.[^.\/\\\\]*)?$/', "-{$tenant}\$1", $file, 1);
    $handle = @fopen($file, 'w');
    if (!$handle) {
        cli_error("Cannot write {$file} (does the folder exist, is the file open in Excel?)");
    }
    fwrite($handle, "\xEF\xBB\xBF");   // Excel then reads names with accents correctly.
    fputcsv($handle, $head, ',', '"', '');
    foreach ($out as $line) {
        // Text a user typed must not run as a formula in Excel.
        fputcsv($handle, array_map(fn($cell) => preg_match('/^[=+\-@\t\r]/', $cell) ? "'" . $cell : $cell, $cells($line)),
            ',', '"', '');
    }
    fclose($handle);
    echo "Written: {$file}\n";
} else {
    $cut = fn(string $text, int $width) => \core_text::strlen($text) > $width
        ? \core_text::substr($text, 0, $width - 1) . '~' : $text . str_repeat(' ', $width - \core_text::strlen($text));
    $widths = [26, 20, 32, 26, 44, 12];
    foreach (array_merge([$head], array_map($cells, $out)) as $line) {
        echo rtrim(implode(' ', array_map($cut, $line, $widths))) . "\n";
    }
}
echo "\n" . count($people) . ' user(s), ' . count($out) . " line(s)\n";
