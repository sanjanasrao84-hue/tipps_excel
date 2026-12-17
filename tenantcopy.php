<?php
// Copies a whole tenant (database, uploaded files, settings, users, courses: everything) to another machine, as one file.
//
// On the machine that has the tenant (e.g. XAMPP):
//   php tenantcopy.php export <slug> [--dir=<folder>]
//       writes <slug>_bundle_<date>.tar (to the Desktop, or --dir): the database made to load on MySQL, the data folder
//       without caches, and the tenant's name and address. It holds users' data and password hashes: send it privately,
//       never put it in git.
//
// On the server (after git pull, so the code is the same):
//   sudo php tenantcopy.php import <bundle.tar> [--dbadmin=<user> [--dbadminpass=<password>]] [--as=<slug>]
//       [--replace] [--owner=www-data] [--mysql=<path>] [--mysqldump=<path>]
//   - a tenant of that name already there: only with --replace, and it is backed up first (database dump and data
//     folder kept next to the tenants folder, in tenant-backups/);
//   - creates database tipps_<slug> (for Moodle's account), loads the dump, unpacks the data folder, gives it to the
//     web server's user (--owner, when run as root);
//   - links to the source's address point to this server's (tenants.php relink), upgrade, caches purged.
//   --as=<slug>: under another name than on the source.
//
// The site is then at its address (tenanthosts.php: its domain from the Tenant Manager, else <slug>.<basedomain>).

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('CLI_SCRIPT', true);
define('ABORT_AFTER_CONFIG', true); // Only the settings, no Moodle database connection.
putenv('TENANT=');
require(__DIR__ . '/config.php');

/**
 * Stops with a message.
 *
 * @param string $message
 * @return never
 */
function fail(string $message): never {
    fwrite(STDERR, "$message\n");
    exit(1);
}

/**
 * Runs a program (no shell), optionally with a file as its input.
 *
 * @param string[] $command
 * @param string|null $stdin file to read as input
 * @param array $env extra environment variables
 * @return int exit code
 */
function run(array $command, ?string $stdin = null, array $env = []): int {
    $descriptors = [1 => STDOUT, 2 => STDERR];
    if ($stdin !== null) {
        $descriptors[0] = ['file', $stdin, 'r'];
    }
    $process = proc_open($command, $descriptors, $pipes, null, $env ? $env + getenv() : null);
    return is_resource($process) ? proc_close($process) : 1;
}

/**
 * Runs a CLI script of this site for one tenant.
 *
 * @param string $slug
 * @param string[] $args
 * @return int
 */
function run_php(string $slug, array $args): int {
    return run([PHP_BINARY, ...$args], null, ['TENANT' => $slug]);
}

/**
 * A MySQL options file with an account, so the password never shows in the process list. Deleted at exit.
 *
 * @param string $user
 * @param string $pass
 * @return string path
 */
function options_file(string $user, string $pass): string {
    global $CFG;
    $quote = fn($value) => '"' . addcslashes((string) $value, "\\\"") . '"';
    $file = tempnam(sys_get_temp_dir(), 'tcp');
    register_shutdown_function(fn() => @unlink($file));
    file_put_contents($file, "[client]\n" .
        'host=' . $quote($CFG->dbhost) . "\n" .
        'port=' . (int) (($CFG->dboptions['dbport'] ?? 0) ?: 3306) . "\n" .
        'user=' . $quote($user) . "\n" .
        ($pass !== '' ? 'password=' . $quote($pass) . "\n" : '') .
        "default-character-set=utf8mb4\n");
    return $file;
}

/**
 * Removes a folder and everything in it.
 *
 * @param string $dir
 */
function rmtree(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f) : unlink($f);
    }
    rmdir($dir);
}

// Options: --name=value anywhere; the rest are the action and its arguments.
$opts = [];
$args = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z]+)(?:=(.*))?$/', $arg, $m)) {
        $opts[$m[1]] = $m[2] ?? true;
    } else {
        $args[] = $arg;
    }
}
$action = $args[0] ?? '';
$slugpattern = '/^[a-z0-9]{1,30}$/';

if ($action === 'export' && isset($args[1])) {
    $slug = $args[1];
    if (!preg_match($slugpattern, $slug) || !is_dir("$tenantsroot/$slug")) {
        fail("No tenant '$slug' here.");
    }
    $dir = rtrim(is_string($opts['dir'] ?? null) ? $opts['dir'] : (getenv('USERPROFILE') ?: getenv('HOME')) .
        DIRECTORY_SEPARATOR . 'Desktop', '\\/');
    if (!is_dir($dir)) {
        fail("Folder not found: $dir (use --dir=...)");
    }
    $work = $dir . DIRECTORY_SEPARATOR . "{$slug}_bundle_tmp_" . getmypid();
    mkdir($work);
    register_shutdown_function(fn() => rmtree($work));

    // 1. The database, made to load on MySQL (exportdb.php --formysql).
    echo "1/3 Database tipps_$slug ...\n";
    $dumpargs = [__DIR__ . '/exportdb.php', '--formysql', "--dir=$work"];
    if (is_string($opts['mysqldump'] ?? null)) {
        $dumpargs[] = "--mysqldump={$opts['mysqldump']}";
    }
    if (run_php($slug, $dumpargs) !== 0) {
        fail('The database export failed: nothing was written.');
    }
    $dumps = glob("$work/tipps_{$slug}_*.sql");
    if (count($dumps) !== 1) {
        fail('The database export left no file.');
    }
    rename($dumps[0], "$work/database.sql");

    // 2. The data folder, without what Moodle makes again by itself. ustar: plain headers any tar reads.
    echo "2/3 Data folder $tenantsroot" . DIRECTORY_SEPARATOR . "$slug ...\n";
    $excludes = array_map(fn($d) => "--exclude=$slug/$d", ['cache', 'localcache', 'sessions', 'temp', 'trashdir', 'lock']);
    run(['tar', '-czf', "$work/data.tgz", '--format=ustar', '-C', $tenantsroot, ...$excludes, $slug]);
    // Windows' tar can end with a warning code although the archive is fine: check what is in it instead.
    $list = [];
    exec('tar -tzf ' . escapeshellarg("$work/data.tgz") . ' 2>' . (DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null'), $list);
    if (!in_array("$slug/filedir/", $list, true) && !preg_grep('~^' . preg_quote($slug, '~') . '/filedir/~', $list)) {
        fail('Packing the data folder failed: nothing was written.');
    }

    // 3. What the server needs to know, then one file.
    file_put_contents("$work/meta.json", json_encode([
        'slug' => $slug,
        'wwwroot' => sprintf($urlpattern, tenant_host($slug)),
        'created' => date('c'),
        'files' => count(array_filter($list, fn($line) => !str_ends_with($line, '/'))),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    $bundle = $dir . DIRECTORY_SEPARATOR . "{$slug}_bundle_" . date('Y-m-d_His') . '.tar';
    echo "3/3 Bundle ...\n";
    if (run(['tar', '-cf', $bundle, '--format=ustar', '-C', $work, 'meta.json', 'database.sql', 'data.tgz']) !== 0
            && !is_file($bundle)) {
        fail('Could not write the bundle.');
    }
    printf("Saved %s (%.1f MB).\nIt holds users' data and password hashes: send it privately, never put it in git.\n" .
        "On the server, after git pull:  sudo php tenantcopy.php import %s --dbadmin=root\n",
        $bundle, filesize($bundle) / 1048576, basename($bundle));
    exit(0);
}

if ($action === 'import' && isset($args[1])) {
    $bundle = $args[1];
    if (!is_file($bundle)) {
        fail("Bundle not found: $bundle");
    }
    $dbadminuser = is_string($opts['dbadmin'] ?? null) ? $opts['dbadmin'] : ($dbadminuser ?? null);
    $dbadminpass = is_string($opts['dbadminpass'] ?? null) ? $opts['dbadminpass'] : ($dbadminpass ?? '');
    $mysql = is_string($opts['mysql'] ?? null) ? $opts['mysql'] : 'mysql';
    $mysqldump = is_string($opts['mysqldump'] ?? null) ? $opts['mysqldump'] : 'mysqldump';
    $owner = is_string($opts['owner'] ?? null) ? $opts['owner'] : 'www-data';

    // The bundle, unpacked next to the tenants (same disk, so the data folder is moved, not copied).
    $work = rtrim($tenantsroot, '/\\') . '.import_' . getmypid();
    mkdir($work, 0700);
    register_shutdown_function(fn() => rmtree($work));
    if (run(['tar', '-xf', $bundle, '-C', $work]) !== 0 || !is_file("$work/meta.json") || !is_file("$work/database.sql")
            || !is_file("$work/data.tgz")) {
        fail('This is not a bundle made by tenantcopy.php export.');
    }
    $meta = json_decode(file_get_contents("$work/meta.json"), true) ?: [];
    $from = (string) ($meta['slug'] ?? '');
    $slug = is_string($opts['as'] ?? null) ? $opts['as'] : $from;
    if (!preg_match($slugpattern, $from) || !preg_match($slugpattern, $slug)) {
        fail('Bad tenant name in the bundle (or --as).');
    }
    echo "Bundle of '$from' from {$meta['wwwroot']} ({$meta['created']}), to tenant '$slug' here.\n";

    try {
        $db = new mysqli($CFG->dbhost, $dbadminuser ?: $CFG->dbuser, $dbadminuser ? $dbadminpass : $CFG->dbpass, '',
            (int) (($CFG->dboptions['dbport'] ?? 0) ?: 3306));
    } catch (mysqli_sql_exception $e) {
        fail('Cannot connect to the database server' . ($dbadminuser ? " as '$dbadminuser'" : '') . ': ' . $e->getMessage());
    }
    $dbname = "tipps_$slug";
    $dbexists = (bool) $db->query("SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '$dbname'")->num_rows;
    $dir = "$tenantsroot/$slug";

    // 1. A tenant already there: kept aside, only with --replace.
    if (is_dir($dir) || $dbexists) {
        if (empty($opts['replace'])) {
            fail("Tenant '$slug' already exists here. Add --replace to replace it (it is backed up first).");
        }
        $backups = dirname(rtrim($tenantsroot, '/\\')) . '/tenant-backups';
        if (!is_dir($backups) && !mkdir($backups, 0700, true)) {
            fail("Cannot make $backups for the backup: nothing changed.");
        }
        $stamp = date('Y-m-d_His');
        echo "1/5 Backing up the existing '$slug' to $backups ...\n";
        if ($dbexists) {
            $file = "$backups/{$dbname}_$stamp.sql";
            $dbopts = options_file($dbadminuser ?: $CFG->dbuser, $dbadminuser ? $dbadminpass : $CFG->dbpass);
            if (run([$mysqldump, "--defaults-extra-file=$dbopts", '--single-transaction', '--quick', '--hex-blob',
                    "--result-file=$file", $dbname]) !== 0) {
                fail("Backup of $dbname failed: nothing changed.");
            }
            $db->query("DROP DATABASE `$dbname`");
        }
        if (is_dir($dir) && !rename($dir, "$backups/{$slug}_data_$stamp")) {
            fail("Could not move $dir aside" . ($dbexists ? " (its database is backed up in $backups and dropped)" : '') . '.');
        }
    } else {
        echo "1/5 No tenant '$slug' here yet.\n";
    }

    // 2. The database.
    echo "2/5 Database $dbname ...\n";
    try {
        $db->query("CREATE DATABASE `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        if ($dbadminuser && $dbadminuser !== $CFG->dbuser) {
            $app = new mysqli($CFG->dbhost, $CFG->dbuser, $CFG->dbpass, '', (int) (($CFG->dboptions['dbport'] ?? 0) ?: 3306));
            [$appuser, $apphost] = explode('@', $app->query('SELECT CURRENT_USER()')->fetch_row()[0], 2);
            $db->query("GRANT ALL PRIVILEGES ON `$dbname`.* TO '" . $db->real_escape_string($appuser) . "'@'" .
                $db->real_escape_string($apphost) . "'");
        }
    } catch (mysqli_sql_exception $e) {
        fail("Could not create $dbname: " . $e->getMessage() .
            ($dbadminuser ? '' : "\nIf Moodle's database account may not create databases, add --dbadmin=root."));
    }
    $dbopts = options_file($dbadminuser ?: $CFG->dbuser, $dbadminuser ? $dbadminpass : $CFG->dbpass);
    if (run([$mysql, "--defaults-extra-file=$dbopts", $dbname], "$work/database.sql") !== 0) {
        $db->query("DROP DATABASE `$dbname`");
        fail("Loading the database failed (see the error above); $dbname was removed again.");
    }

    // 3. The data folder.
    echo "3/5 Data folder $dir ...\n";
    if (!is_dir($tenantsroot) && !mkdir($tenantsroot, 0755, true)) {
        fail("Cannot make $tenantsroot.");
    }
    mkdir("$work/data");
    if (run(['tar', '-xzf', "$work/data.tgz", '-C', "$work/data"]) !== 0 || !is_dir("$work/data/$from")) {
        $db->query("DROP DATABASE `$dbname`");
        fail("Unpacking the data folder failed; $dbname was removed again.");
    }
    rename("$work/data/$from", $dir);
    foreach (['cache', 'localcache', 'sessions', 'temp', 'trashdir'] as $sub) {
        @mkdir("$dir/$sub", 02777, true);
    }
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
        run(['chown', '-R', "$owner:$owner", $dir]);
        echo "    Given to $owner.\n";
    } else if (DIRECTORY_SEPARATOR === '/') {
        echo "    Not run as root: make $dir writable by the web server (e.g. sudo chown -R www-data:www-data $dir).\n";
    }

    // 4. Links to the source's address, here.
    echo "4/5 Links from {$meta['wwwroot']} to this server ...\n";
    $relink = [__DIR__ . '/tenants.php', 'relink', $slug, (string) $meta['wwwroot']];
    if ($dbadminuser) {
        $relink[] = "--dbadmin=$dbadminuser";
        $relink[] = "--dbadminpass=$dbadminpass";
    }
    if (run_php('', $relink) !== 0) {
        echo "    Warning: run  php tenants.php relink $slug {$meta['wwwroot']}  again.\n";
    }

    // 5. The code here may be newer than the source's: upgrade, then caches.
    echo "5/5 Upgrade and caches ...\n";
    if (run_php($slug, [__DIR__ . '/admin/cli/upgrade.php', '--non-interactive']) !== 0) {
        echo "    Warning: the upgrade reported an error; run it again: TENANT=$slug php admin/cli/upgrade.php\n";
    }
    run_php($slug, [__DIR__ . '/admin/cli/purge_caches.php']);
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
        run(['chown', '-R', "$owner:$owner", $dir]); // The upgrade and purge wrote files as root.
    }
    echo "Done: tenant '$slug' is at " . sprintf($urlpattern, tenant_host($slug)) . "\n" .
        "Users log in with the same usernames and passwords as on the source.\n";
    exit(0);
}

fail("Usage:\n" .
    "  php tenantcopy.php export <slug> [--dir=<folder>]\n" .
    "  sudo php tenantcopy.php import <bundle.tar> [--dbadmin=<user> [--dbadminpass=<password>]] [--as=<slug>] [--replace]\n" .
    "      [--owner=www-data] [--mysql=<path>] [--mysqldump=<path>]");
