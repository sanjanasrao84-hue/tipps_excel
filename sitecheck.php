<?php
// Read-only: prints the settings that decide what a visitor sees at the site's address (landing page or home page),
// so two developer machines can be compared. Changes nothing.
//
//   php sitecheck.php          (TENANT=<slug> for a tenant)

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');

$theme = theme_config::load($CFG->theme);
$rows = [
    'Site address (wwwroot)' => $CFG->wwwroot,
    'Database' => $CFG->dbname,
    'Site theme (theme)' => $CFG->theme,
    'Theme actually loaded' => $theme->name,
    'Allow user themes (allowuserthemes)' => (int) ($CFG->allowuserthemes ?? 0),
    'Allow course themes (allowcoursethemes)' => (int) ($CFG->allowcoursethemes ?? 0),
    'Allow category themes (allowcategorythemes)' => (int) ($CFG->allowcategorythemes ?? 0),
    'Login theme (theme_eadtraining/logintheme)' => get_config('theme_eadtraining', 'logintheme') ?: '(not set: dark-elegante)',
    'Force users to log in (forcelogin)' => (int) ($CFG->forcelogin ?? 0),
    'Force login for profiles (forceloginforprofiles)' => (int) ($CFG->forceloginforprofiles ?? 0),
    'Home page for users (defaulthomepage)' => $CFG->defaulthomepage ?? '(not set)',
    'Alternate login URL (alternateloginurl)' => ($CFG->alternateloginurl ?? '') ?: '(none)',
    'Guest login button (guestloginbutton)' => (int) ($CFG->guestloginbutton ?? 0),
    'Auto-login guests (autologinguests)' => (int) ($CFG->autologinguests ?? 0),
    'Self registration (registerauth)' => ($CFG->registerauth ?? '') ?: '(off)',
    'Front page items, logged out (frontpage)' => $CFG->frontpage ?? '',
    'Front page items, logged in (frontpageloggedin)' => $CFG->frontpageloggedin ?? '',
    'Theme designer mode (themedesignermode)' => (int) ($CFG->themedesignermode ?? 0),
    'Cache templates (cachetemplates)' => (int) ($CFG->cachetemplates ?? 1),
    'Code version (git HEAD)' => trim((string) @shell_exec('git -C ' . escapeshellarg(__DIR__) . ' log -1 --format="%h %s"')),
];

echo 'Site: ' . (getenv('TENANT') ?: '(main site)') . "\n";
foreach ($rows as $label => $value) {
    printf("%-48s %s\n", $label, $value);
}
echo "\nCompare this output with the other machine: every line except the database and site address should match.\n";
