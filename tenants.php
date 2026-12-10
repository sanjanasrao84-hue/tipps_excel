<?php
// Tenant management for the multi-tenant setup in config.php.
//
//   php tenants.php create <slug> <adminpass> [site full name]
//   php tenants.php delete <slug> [--yes]            drops the tenant's database and dataroot (asks to confirm)
//   php tenants.php deactivate <slug>                blocks the tenant's site without touching its data
//   php tenants.php activate <slug>                  un-blocks a deactivated tenant
//   php tenants.php resetpassword <slug> <newpassword> [username]  reset a user's password (default username: admin)
//   php tenants.php seed <slug> [XS|S|M] [userpass]  fill a tenant with generated test courses/users (test tenants only)
//   php tenants.php syncdesign [slug]                the main site's look and landing page on every tenant (or one),
//                                                    listing each tenant's own courses
//   php tenants.php colortheme <slug|main> [key]     set a site's colour theme (sitecolours.php); no key lists them
//   php tenants.php list
//   php tenants.php each <cli script> [args...]   run a Moodle CLI script for the main site and every tenant, e.g.
//       php tenants.php each admin/cli/cron.php --keep-alive=0
//       php tenants.php each admin/cli/upgrade.php --non-interactive
//       php tenants.php each admin/cli/purge_caches.php

// Some Moodle CLI scripts (e.g. the test generator) start plain `php`; make it this PHP.
putenv('PATH=' . dirname(PHP_BINARY) . PATH_SEPARATOR . getenv('PATH'));

// New tenants get this theme instead of Moodle's installer default (Boost).
define('DEFAULT_TENANT_THEME', 'eadtraining');

define('CLI_SCRIPT', true);
define('ABORT_AFTER_CONFIG', true);  // Only need the settings, not a DB connection.
putenv('TENANT=');
require(__DIR__ . '/config.php');

function tenants(string $root): array {
    return array_map('basename', glob("$root/*", GLOB_ONLYDIR) ?: []);
}

function fail(string $msg): never {
    fwrite(STDERR, "$msg\n");
    exit(1);
}

function rmtree(string $dir): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f) : unlink($f);
    }
    rmdir($dir);
}

function run_for(string $slug, array $args): int {
    putenv("TENANT=$slug");
    passthru(implode(' ', array_map('escapeshellarg', [PHP_BINARY, ...$args])), $rc);
    return $rc;
}

/**
 * Gives tenants the main site's look and landing page (sitesettings.php export on the main site, import on each),
 * then makes each landing page list the tenant's own courses (landingcourses.php). Courses picked in landing page
 * sections are matched by short name; the tenant's courses, users and other data are not touched.
 *
 * @param string[] $slugs
 * @return string[] The tenants it failed for.
 */
function sync_design(array $slugs): array {
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tipps_design_' . getmypid();
    echo "== (main site): export the look and landing page\n";
    if (run_for('', [__DIR__ . '/sitesettings.php', 'export', "--dir=$dir"]) !== 0) {
        fail('Export from the main site failed; no tenant was changed.');
    }
    $failed = [];
    foreach ($slugs as $slug) {
        echo "== $slug\n";
        if (run_for($slug, [__DIR__ . '/sitesettings.php', 'import', "--dir=$dir", '--keepcolours']) !== 0
                || run_for($slug, [__DIR__ . '/landingcourses.php']) !== 0) {
            $failed[] = $slug;
        }
    }
    if (is_dir($dir)) {
        rmtree($dir);
    }
    return $failed;
}

// A database account allowed to CREATE / DROP DATABASE, for when Moodle's own account ($CFG->dbuser) is not:
// --dbadmin=<user> [--dbadminpass=<password>], or $dbadminuser / $dbadminpass in config-local.php.
// The new tenant's database is then granted to Moodle's account.
$dbadminuser = $dbadminuser ?? null;
$dbadminpass = $dbadminpass ?? '';
foreach ($argv as $i => $arg) {
    if (preg_match('/^--dbadmin=(.*)$/', $arg, $m)) {
        $dbadminuser = $m[1];
        unset($argv[$i]);
    } else if (preg_match('/^--dbadminpass=(.*)$/', $arg, $m)) {
        $dbadminpass = $m[1];
        unset($argv[$i]);
    }
}
$argv = array_values($argv);

/**
 * A connection that may create and drop tenant databases: the --dbadmin account if given, else Moodle's own.
 *
 * @return mysqli
 */
function db_admin(): mysqli {
    global $CFG, $dbadminuser, $dbadminpass;
    try {
        return new mysqli($CFG->dbhost, $dbadminuser ?: $CFG->dbuser, $dbadminuser ? $dbadminpass : $CFG->dbpass, '',
            $CFG->dboptions['dbport']);
    } catch (mysqli_sql_exception $e) {
        fail('Cannot connect to the database server' . ($dbadminuser ? " as '$dbadminuser'" : '') . ': ' . $e->getMessage());
    }
}

$cmd = $argv[1] ?? '';

if ($cmd === 'list') {
    echo implode("\n", tenants($tenantsroot)), "\n";

} else if ($cmd === 'create' && isset($argv[3])) {
    [, , $slug, $adminpass] = $argv;
    $fullname = $argv[4] ?? $slug;
    if (!preg_match('/^[a-z0-9]{1,30}$/', $slug)) {
        fail('Slug must be 1-30 lowercase letters/digits.');
    }
    $dir = "$tenantsroot/$slug";
    if (is_dir($dir)) {
        fail("Tenant '$slug' already exists.");
    }

    $db = db_admin();
    try {
        $db->query("CREATE DATABASE `tipps_$slug` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        if ($dbadminuser && $dbadminuser !== $CFG->dbuser) {
            // Moodle connects with its own account: give it the new database (as user@host it is known by).
            $app = new mysqli($CFG->dbhost, $CFG->dbuser, $CFG->dbpass, '', $CFG->dboptions['dbport']);
            [$appuser, $apphost] = explode('@', $app->query('SELECT CURRENT_USER()')->fetch_row()[0], 2);
            $db->query("GRANT ALL PRIVILEGES ON `tipps_$slug`.* TO '" . $db->real_escape_string($appuser) . "'@'" .
                $db->real_escape_string($apphost) . "'");
        }
    } catch (mysqli_sql_exception $e) {
        try {
            $db->query("DROP DATABASE IF EXISTS `tipps_$slug`");
        } catch (mysqli_sql_exception $ignored) {
            // Nothing was created.
        }
        fail("Could not create database tipps_$slug: " . $e->getMessage() .
            ($dbadminuser ? '' : "\nIf Moodle's database account may not create databases, add --dbadmin=root " .
                "(and --dbadminpass=<password> if it has one)."));
    }
    mkdir($dir, 0777, true);

    $rc = run_for($slug, [__DIR__ . '/admin/cli/install_database.php', '--agree-license',
        "--adminpass=$adminpass", "--fullname=$fullname", "--shortname=$slug"]);
    if ($rc !== 0) {
        // Roll back so the slug can be retried.
        $db->query("DROP DATABASE `tipps_$slug`");
        rmtree($dir);
        fail("Install failed for '$slug', rolled back.");
    }
    // Moodle's installer always defaults to Boost; give new tenants this project's own theme instead.
    run_for($slug, [__DIR__ . '/admin/cli/cfg.php', '--name=theme', '--set=' . DEFAULT_TENANT_THEME]);
    // The main site's look and landing page, listing the tenant's own courses (its database holds only its own).
    if (sync_design([$slug])) {
        echo "Warning: could not copy the main site's landing page; run: php tenants.php syncdesign $slug\n";
    }
    echo "Created tenant '$slug': " . sprintf($urlpattern, "$slug.$basedomain") . "\n";

} else if ($cmd === 'delete' && isset($argv[2])) {
    $slug = $argv[2];
    $dir = "$tenantsroot/$slug";
    if (!preg_match('/^[a-z0-9]{1,30}$/', $slug) || !is_dir($dir)) {
        fail("No tenant '$slug'.");
    }
    if (!in_array('--yes', $argv, true)) {
        echo "This permanently deletes database tipps_$slug and $dir.\nType the slug to confirm: ";
        if (trim((string)fgets(STDIN)) !== $slug) {
            fail('Aborted.');
        }
    }
    $db = db_admin();
    try {
        $db->query("DROP DATABASE IF EXISTS `tipps_$slug`");
    } catch (mysqli_sql_exception $e) {
        fail("Could not drop database tipps_$slug: " . $e->getMessage() . "; nothing was deleted, the tenant is unchanged.");
    }
    rmtree($dir);
    echo "Deleted tenant '$slug'.\n";

} else if ($cmd === 'deactivate' && isset($argv[2])) {
    $slug = $argv[2];
    $dir = "$tenantsroot/$slug";
    if (!preg_match('/^[a-z0-9]{1,30}$/', $slug) || !is_dir($dir)) {
        fail("No tenant '$slug'.");
    }
    file_put_contents("$dir/.disabled", date('c'));
    echo "Deactivated tenant '$slug'. Its data is untouched; the site is blocked until reactivated.\n";

} else if ($cmd === 'activate' && isset($argv[2])) {
    $slug = $argv[2];
    $dir = "$tenantsroot/$slug";
    if (!preg_match('/^[a-z0-9]{1,30}$/', $slug) || !is_dir($dir)) {
        fail("No tenant '$slug'.");
    }
    @unlink("$dir/.disabled");
    echo "Activated tenant '$slug'.\n";

} else if ($cmd === 'resetpassword' && isset($argv[3])) {
    [, , $slug, $newpass] = $argv;
    $username = $argv[4] ?? 'admin'; // The admin may have renamed their own account since creation.
    if (!preg_match('/^[a-z0-9]{1,30}$/', $slug) || !is_dir("$tenantsroot/$slug")) {
        fail("No tenant '$slug'.");
    }
    $rc = run_for($slug, [__DIR__ . '/admin/cli/reset_password.php',
        "--username=$username", "--password=$newpass", '--ignore-password-policy']);
    if ($rc !== 0) {
        fail("Could not reset the password for '$slug' (username '$username').");
    }
    echo "Password reset for '$slug' (username '$username').\n";

} else if ($cmd === 'seed' && isset($argv[2])) {
    $slug = $argv[2];
    $size = strtoupper($argv[3] ?? 'XS');
    $userpass = $argv[4] ?? 'Test#Pass123';
    if (!preg_match('/^[a-z0-9]{1,30}$/', $slug) || !is_dir("$tenantsroot/$slug")) {
        fail("No tenant '$slug'.");
    }
    if (!in_array($size, ['XS', 'S', 'M'])) {
        fail('Size must be XS, S or M.');
    }
    // Generated users only get a password if this setting exists.
    $rc = run_for($slug, [__DIR__ . '/admin/cli/cfg.php', '--name=tool_generator_users_password', "--set=$userpass"])
        ?: run_for($slug, [__DIR__ . '/public/admin/tool/generator/cli/maketestsite.php', "--size=$size",
            '--bypasscheck', '--fixeddataset']);
    if ($rc !== 0) {
        fail("Seeding '$slug' failed.");
    }
    echo "Seeded '$slug'. Test users: tool_generator_000001, tool_generator_000002, ... password: $userpass\n";

} else if ($cmd === 'syncdesign') {
    // php tenants.php syncdesign [slug]: the main site's look and landing page on every tenant (or one).
    $slugs = isset($argv[2]) ? [$argv[2]] : tenants($tenantsroot);
    foreach ($slugs as $slug) {
        if (!preg_match('/^[a-z0-9]{1,30}$/', $slug) || !is_dir("$tenantsroot/$slug")) {
            fail("No tenant '$slug'.");
        }
    }
    if (!$slugs) {
        fail('There are no tenants.');
    }
    $failed = sync_design($slugs);
    if ($failed) {
        fail('Failed: ' . implode(', ', $failed));
    }
    echo "Done: " . implode(', ', $slugs) . " now have the main site's landing page, listing their own courses.\n";

} else if ($cmd === 'colortheme' && isset($argv[2])) {
    // php tenants.php colortheme <slug|main> [key]: set (or, without a key, list) a site's colour theme.
    $slug = $argv[2] === 'main' ? '' : $argv[2];
    if ($slug !== '' && (!preg_match('/^[a-z0-9]{1,30}$/', $slug) || !is_dir("$tenantsroot/$slug"))) {
        fail("No tenant '$slug'.");
    }
    $args = isset($argv[3]) ? [$argv[3]] : ['--list'];
    if (run_for($slug, [__DIR__ . '/sitecolours.php', ...$args]) !== 0) {
        fail('Could not set the colour theme.');
    }

} else if ($cmd === 'each' && isset($argv[2])) {
    $failed = [];
    foreach (['', ...tenants($tenantsroot)] as $slug) {
        echo "== " . ($slug ?: '(main site)') . "\n";
        $script = $argv[2][0] === '/' || preg_match('/^[a-z]:/i', $argv[2]) ? $argv[2] : __DIR__ . '/' . $argv[2];
        if (run_for($slug, [$script, ...array_slice($argv, 3)]) !== 0) {
            $failed[] = $slug ?: '(main site)';
        }
    }
    if ($failed) {
        fail('Failed: ' . implode(', ', $failed));
    }
    echo "Done: ran on every site without errors.\n";

} else {
    fail('Usage: php tenants.php create <slug> <adminpass> [full name] | delete <slug> | deactivate <slug> | ' .
        'activate <slug> | resetpassword <slug> <newpassword> [username] | seed <slug> [XS|S|M] [userpass] | ' .
        'syncdesign [slug] | colortheme <slug|main> [key] | list | each <cli script> [args...]');
}
