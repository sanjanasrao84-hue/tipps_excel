<?php
// Makes sure the test users of seedplans.php can log in: sets their password to Admin@123, unlocks them after failed logins,
// and tries the password. Only those users (department "Plans demo"), and only on a local copy, as one is an administrator.
//
//   TENANT=<slug> php planlogins.php        a tenant   (PowerShell: $env:TENANT="<slug>")

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/authlib.php');

const PLANS_PASSWORD = 'Admin@123';

if (!preg_match('~^https?://([\w-]+\.)*(localhost|127\.0\.0\.1)(:\d+)?(/|$)~', $CFG->wwwroot)) {
    cli_error("{$CFG->wwwroot} is not a local copy: nothing was changed.");
}
$users = array_filter($DB->get_records('user', ['department' => 'Plans demo', 'deleted' => 0], 'username'),
    fn($user) => $user->email === "$user->username@example.com");
if (!$users) {
    cli_error('No test users: add them with plans.bat (4) first.');
}
cli_writeln("Login page: {$CFG->wwwroot}/login/index.php\nPassword of everyone below: " . PLANS_PASSWORD . "\n");
$failed = 0;
foreach ($users as $user) {
    $waslocked = (bool) login_is_lockedout($user);
    update_internal_user_password($user, PLANS_PASSWORD);
    login_unlock_account($user);
    $fresh = $DB->get_record('user', ['id' => $user->id], '*', MUST_EXIST);
    $problem = $fresh->suspended ? 'the account is suspended' : (!$fresh->confirmed ? 'the account is not confirmed'
        : ($fresh->auth !== 'manual' ? "login method $fresh->auth"
        : (!validate_internal_user_password($fresh, PLANS_PASSWORD) ? 'the password is not accepted' : '')));
    $failed += $problem ? 1 : 0;
    cli_writeln('  ' . str_pad($user->username, 20) . ($problem ? "FAIL  $problem" : 'OK')
        . ($waslocked ? '  (was locked after failed logins, now unlocked)' : ''));
}
cli_writeln("\n" . ($failed ? "FAIL: $failed cannot log in." : 'OK: all ' . count($users) . ' can log in.'));
exit($failed ? 1 : 0);
