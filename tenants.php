<?php
// Tenant management for the multi-tenant setup in config.php.
//
//   php tenants.php create <slug> <adminpass> [site full name]
//       --videofile=<json file>                      its video provider and keys (moved to the tenant; see setvideo)
//   php tenants.php setvideo <slug> <json file>      set a tenant's video provider and keys, as tenantmanager.php does
//   php tenants.php prepare                          makes the blank tenant that create copies; the first create does this
//                                                    by itself (once; `each admin/cli/upgrade.php` keeps it current)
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

// A hidden, deactivated tenant without courses or users that new tenants are copied from. Usable once it has a .ready file.
define('BLANK_TENANT', 'blanktenant');

define('CLI_SCRIPT', true);
define('ABORT_AFTER_CONFIG', true);  // Only need the settings, not a DB connection.
putenv('TENANT=');
require(__DIR__ . '/config.php');

function tenants(string $root): array {
    return array_values(array_diff(array_map('basename', glob("$root/*", GLOB_ONLYDIR) ?: []), [BLANK_TENANT]));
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

/**
 * Sets a tenant's video provider and keys: moves the file to its dataroot, where config.php reads it, and switches the
 * video filters on.
 *
 * @param string $slug
 * @param string $file {"provider": "vdocipher"|"gumlet"|"", "csk": "", "gumlet": {"apikey": "", "workspaceid": "", ...}}
 * @return bool
 */
function set_video(string $slug, string $file): bool {
    global $tenantsroot;
    if (!is_array(json_decode((string)@file_get_contents($file), true))) {
        fwrite(STDERR, "Not a readable JSON file: $file\n");
        return false;
    }
    @chmod($file, 0640);
    return rename($file, "$tenantsroot/$slug/.video.json") && run_for($slug, [__DIR__ . '/videofilters.php']) === 0;
}

/**
 * Fills a new tenant's empty database and data folder from the blank tenant, then makes it a site of its own.
 *
 * @param mysqli $db
 * @param string $slug
 * @param string $adminpass
 * @param string $fullname
 * @return bool false: it did not work, and the database and folder may be half filled
 */
function copy_blank_tenant(mysqli $db, string $slug, string $adminpass, string $fullname): bool {
    global $CFG, $tenantsroot;
    [$from, $to] = ['tipps_' . BLANK_TENANT, "tipps_$slug"];
    // Who did what on the blank tenant, and anything that gives access to it, is not copied.
    $structureonly = array_map(fn($table) => $CFG->prefix . $table, ['sessions', 'logstore_standard_log', 'task_log',
        'config_log', 'external_tokens', 'user_private_key', 'oauth2_access_token']);
    echo "Copying the blank tenant\n";
    try {
        $db->query("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO', foreign_key_checks = 0, unique_checks = 0");
        $tables = array_column($db->query("SHOW FULL TABLES FROM `$from` WHERE Table_type = 'BASE TABLE'")->fetch_all(), 0);
        foreach ($tables as $table) {
            $db->query("CREATE TABLE `$to`.`$table` LIKE `$from`.`$table`");
        }
        $db->begin_transaction();
        foreach (array_diff($tables, $structureonly) as $table) {
            $db->query("INSERT INTO `$to`.`$table` SELECT * FROM `$from`.`$table`");
        }
        $db->commit();
    } catch (mysqli_sql_exception $e) {
        echo 'Could not copy the database: ' . $e->getMessage() . "\n";
        return false;
    }
    if (!$tables) {
        return false;
    }
    // The stored files. Caches are made again, and secret/ holds the encryption key: every tenant has its own.
    foreach (['filedir', 'lang'] as $folder) {
        $source = "$tenantsroot/" . BLANK_TENANT . "/$folder";
        if (!is_dir($source)) {
            continue;
        }
        $target = "$tenantsroot/$slug/$folder";
        mkdir($target, 0777, true);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST);
        foreach ($files as $file) {
            $path = $target . '/' . $files->getSubPathname();
            if (!($file->isDir() ? mkdir($path) : copy($file->getPathname(), $path))) {
                return false;
            }
        }
    }
    // Brings the copy up to date when the blank tenant is older than the code; does nothing otherwise.
    return run_for($slug, [__DIR__ . '/admin/cli/upgrade.php', '--non-interactive']) === 0
        && run_for($slug, [__DIR__ . '/newtenant.php', $adminpass, $fullname]) === 0;
}

// A database account allowed to CREATE / DROP DATABASE, for when Moodle's own account ($CFG->dbuser) is not:
// --dbadmin=<user> [--dbadminpass=<password>], or $dbadminuser / $dbadminpass in config-local.php.
// The new tenant's database is then granted to Moodle's account.
$dbadminuser = $dbadminuser ?? null;
$dbadminpass = $dbadminpass ?? '';
$videofile = null;
foreach ($argv as $i => $arg) {
    if (preg_match('/^--dbadmin=(.*)$/', $arg, $m)) {
        $dbadminuser = $m[1];
        unset($argv[$i]);
    } else if (preg_match('/^--dbadminpass=(.*)$/', $arg, $m)) {
        $dbadminpass = $m[1];
        unset($argv[$i]);
    } else if (preg_match('/^--videofile=(.+)$/', $arg, $m)) {
        $videofile = $m[1];
        unset($argv[$i]);
        // It holds keys: do not leave it behind when creating the tenant fails.
        register_shutdown_function(fn() => is_file($videofile) && unlink($videofile));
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

// The blank tenant is made like any other, the slow way.
$preparing = $cmd === 'prepare';
if ($preparing) {
    // Two tenants created at the same time: the second waits here, then finds the blank tenant ready.
    $lock = fopen("$tenantsroot/." . BLANK_TENANT . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        fail('Could not lock the blank tenant.');
    }
    $dir = "$tenantsroot/" . BLANK_TENANT;
    if (is_file("$dir/.ready")) {
        echo "Already prepared: new tenants are copied from the blank tenant.\n";
        exit(0);
    }
    if (is_dir($dir)) { // Left by an attempt that was interrupted.
        db_admin()->query('DROP DATABASE IF EXISTS `tipps_' . BLANK_TENANT . '`');
        rmtree($dir);
    }
    $cmd = 'create';
    $argv = [$argv[0], 'create', BLANK_TENANT, bin2hex(random_bytes(16)) . 'aA1!', 'Blank tenant'];
}

if ($cmd === 'list') {
    echo implode("\n", tenants($tenantsroot)), "\n";

} else if ($cmd === 'create' && isset($argv[3])) {
    [, , $slug, $adminpass] = $argv;
    $fullname = $argv[4] ?? $slug;
    if (!preg_match('/^[a-z0-9]{1,30}$/', $slug)) {
        fail('Slug must be 1-30 lowercase letters/digits.');
    }
    if ($slug === BLANK_TENANT && !$preparing) {
        fail("The slug '$slug' is reserved. Choose another one.");
    }
    $dir = "$tenantsroot/$slug";
    if (is_dir($dir)) {
        fail("Tenant '$slug' already exists.");
    }

    $db = db_admin();
    if (!$preparing && !is_file("$tenantsroot/" . BLANK_TENANT . '/.ready')) {
        echo "First tenant: making a blank one that this and all later tenants are copied from\n";
        $account = $dbadminuser ? ["--dbadmin=$dbadminuser", "--dbadminpass=$dbadminpass"] : [];
        if (run_for('', [__FILE__, 'prepare', ...$account]) !== 0) {
            echo "That did not work; doing the full installation of '$slug' instead.\n";
        }
    }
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
    if ($preparing) {
        file_put_contents("$dir/.disabled", date('c')); // Never a website.
    }

    $copied = !$preparing && is_file("$tenantsroot/" . BLANK_TENANT . '/.ready');
    if ($copied && !copy_blank_tenant($db, $slug, $adminpass, $fullname)) {
        echo "Copying the blank tenant did not work; doing the full installation instead (this takes longer).\n";
        $copied = false;
        // Permissions given on the database stay when it is dropped.
        $db->query("DROP DATABASE `tipps_$slug`");
        $db->query("CREATE DATABASE `tipps_$slug` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        rmtree($dir);
        mkdir($dir, 0777, true);
    }
    $rc = $copied ? 0 : run_for($slug, [__DIR__ . '/admin/cli/install_database.php', '--agree-license',
        "--adminpass=$adminpass", "--fullname=$fullname", "--shortname=$slug"]);
    if ($rc !== 0) {
        // Roll back so the slug can be retried.
        $db->query("DROP DATABASE `tipps_$slug`");
        rmtree($dir);
        fail("Install failed for '$slug', rolled back.");
    }
    // Moodle's installer always defaults to Boost; give new tenants this project's own theme instead.
    run_for($slug, [__DIR__ . '/admin/cli/cfg.php', '--name=theme', '--set=' . DEFAULT_TENANT_THEME]);
    if ($videofile !== null && !set_video($slug, $videofile)) {
        echo "Warning: the video provider is not set up; set it again in the tenant manager.\n";
    }
    // The main site's look and landing page, listing the tenant's own courses (its database holds only its own).
    if (sync_design([$slug])) {
        echo "Warning: could not copy the main site's landing page; run: php tenants.php syncdesign $slug\n";
    }
    if ($preparing) {
        file_put_contents("$dir/.ready", date('c'));
        echo "Prepared: new tenants are now copied from the blank tenant.\n";
    } else {
        echo "Created tenant '$slug': " . sprintf($urlpattern, "$slug.$basedomain") . "\n";
    }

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

} else if ($cmd === 'setvideo' && isset($argv[3])) {
    [, , $slug, $file] = $argv;
    if (!preg_match('/^[a-z0-9]{1,30}$/', $slug) || !is_dir("$tenantsroot/$slug")) {
        fail("No tenant '$slug'.");
    }
    if (!set_video($slug, $file)) {
        fail("Could not finish setting the video provider of '$slug'.");
    }
    echo "Video provider of '$slug' saved.\n";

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
    if ($slug === BLANK_TENANT) {
        fail('The blank tenant is only copied from; it cannot be activated.');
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
    $sites = ['', ...tenants($tenantsroot)];
    // The blank tenant is kept current, but gets nothing else: seed.php, say, would put its users in every new tenant.
    if (in_array(basename($argv[2]), ['upgrade.php', 'purge_caches.php'], true)
            && is_file("$tenantsroot/" . BLANK_TENANT . '/.ready')) {
        $sites[] = BLANK_TENANT;
    }
    foreach ($sites as $slug) {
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
    fail('Usage: php tenants.php create <slug> <adminpass> [full name] | prepare | delete <slug> | deactivate <slug> | ' .
        'activate <slug> | setvideo <slug> <json file> | resetpassword <slug> <newpassword> [username] | seed <slug> [XS|S|M] [userpass] | ' .
        'syncdesign [slug] | colortheme <slug|main> [key] | list | each <cli script> [args...]');
}
