<?php
// Lists the accounts made by seed.php (email @example.com) and makes sure each one can log in:
// sets the password, unlocks it after failed logins, unsuspends it and switches it to manual login.
// Site admins are never touched.
//
//   php seedlogins.php                         password Admin@123 (TENANT=<slug> for a tenant)
//   php seedlogins.php --password=Other#123

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/authlib.php');

[$options, $unrecognised] = cli_get_params(['password' => 'Admin@123', 'help' => false], ['h' => 'help']);
if ($unrecognised) {
    cli_error('Unknown option: ' . implode(', ', $unrecognised));
}
if ($options['help']) {
    echo "Lists the seeded accounts and resets their password. Usage: php seedlogins.php [--password=<password>]\n";
    exit(0);
}

$site = getenv('TENANT') ?: '(main site)';
cli_writeln("Site: $site  login page: {$CFG->wwwroot}/login/index.php");

$admins = array_map('intval', explode(',', $CFG->siteadmins));
$users = $DB->get_records_select('user', 'deleted = 0 AND ' . $DB->sql_like('email', ':email', false),
    ['email' => '%@example.com'], 'id');
$users = array_filter($users, fn($u) => !in_array((int) $u->id, $admins, true));
if (!$users) {
    cli_error("No seeded accounts on $site. Run seed.php for this site first.");
}

$systemcontext = context_system::instance();
$coursecreator = (int) $DB->get_field_sql("SELECT MIN(id) FROM {role} WHERE archetype = 'coursecreator'");
$rows = [];
foreach ($users as $user) {
    // Set the password through Moodle, so it is hashed the same way as a password change.
    update_internal_user_password($user, $options['password']);
    $DB->update_record('user', (object) ['id' => $user->id, 'auth' => 'manual', 'suspended' => 0, 'confirmed' => 1]);
    login_unlock_account($user);

    $teaches = $DB->get_fieldset_sql("SELECT DISTINCT c.shortname FROM {role_assignments} ra
        JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
        JOIN {course} c ON c.id = ctx.instanceid
        JOIN {role} r ON r.id = ra.roleid AND r.archetype = 'editingteacher'
        WHERE ra.userid = :userid", ['level' => CONTEXT_COURSE, 'userid' => $user->id]);
    $faculty = $teaches || user_has_role_assignment($user->id, $coursecreator, $systemcontext->id);
    $rows[] = [$faculty ? 'Faculty' : 'Student', $user->username, fullname($user), implode(', ', $teaches)];
}

usort($rows, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
cli_writeln(sprintf('%-8s %-24s %-24s %s', 'Type', 'Username', 'Name', 'Teaches'));
foreach ($rows as $row) {
    cli_writeln(sprintf('%-8s %-24s %-24s %s', ...$row));
}
cli_writeln(count($rows) . " accounts ready. Password for all of them: {$options['password']}");
