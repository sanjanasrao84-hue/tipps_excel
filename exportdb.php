<?php
// Exports a site's database to a .sql file on the Desktop. Only reads the database.
//
//   php exportdb.php                  main site
//   php exportdb.php --all            main site + every tenant, one file each
//   php exportdb.php --dir=D:\backup  save somewhere else
//   php exportdb.php --formysql        for a MySQL server (from XAMPP's MariaDB): drops MariaDB's first "sandbox" line,
//                                      which MySQL refuses, and its own collations (utf8mb4_uca1400_*)
//
// Set TENANT=<slug> for one tenant. The file holds user data and password hashes: keep it private.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function fail(string $message): void {
    fwrite(STDERR, "$message\n");
    exit(1);
}

/**
 * Makes a MariaDB dump load on MySQL: without the "sandbox" first line, with utf8mb4_unicode_ci (what Moodle uses) for
 * MariaDB-only collations. Line by line, so a big file needs little memory.
 */
function for_mysql(string $file): bool {
    $in = fopen($file, 'rb');
    $out = fopen("$file.tmp", 'wb');
    if (!$in || !$out) {
        return false;
    }
    $first = true;
    while (($line = fgets($in)) !== false) {
        if ($first && str_starts_with($line, '/*M!999999')) {
            $first = false;
            continue;
        }
        $first = false;
        if (str_contains($line, 'uca1400')) {
            $line = preg_replace('/utf8mb4_uca1400_[a-z_]+/', 'utf8mb4_unicode_ci', $line);
        }
        fwrite($out, $line);
    }
    fclose($in);
    fclose($out);
    return unlink($file) && rename("$file.tmp", $file);
}

$opts = getopt('', ['all', 'dir:', 'mysqldump:', 'formysql']);

// Only the settings are needed, so Moodle itself is not loaded.
$CFG = new stdClass();
require(__DIR__ . '/config-local.php');

$dir = $opts['dir'] ?? getenv('USERPROFILE') . '\\Desktop';
$mysqldump = $opts['mysqldump'] ?? 'C:\\xampp\\mysql\\bin\\mysqldump.exe';
if (!is_dir($dir)) {
    fail("Folder not found: $dir (use --dir=...)");
}
if (!is_file($mysqldump)) {
    fail("mysqldump not found: $mysqldump (use --mysqldump=...)");
}

$slug = (string)getenv('TENANT');
if (isset($opts['all'])) {
    $databases = [$maindbname];
    foreach (glob(str_replace('\\', '/', $tenantsroot) . '/*', GLOB_ONLYDIR) as $path) {
        if (preg_match('/^[a-z0-9]{1,30}$/', basename($path))) {
            $databases[] = 'tipps_' . basename($path);
        }
    }
} else if ($slug === '') {
    $databases = [$maindbname];
} else {
    if (!preg_match('/^[a-z0-9]{1,30}$/', $slug) || !is_dir("$tenantsroot/$slug")) {
        fail("Unknown tenant: $slug");
    }
    $databases = ["tipps_$slug"];
}

// The password goes in a temporary options file, so it does not show in the process list.
$quote = fn($value) => '"' . addcslashes((string)$value, "\\\"") . '"';
$optionsfile = tempnam(sys_get_temp_dir(), 'dbx');
register_shutdown_function(fn() => @unlink($optionsfile));
file_put_contents($optionsfile, "[client]\n"
    . 'host=' . $quote($CFG->dbhost) . "\n"
    . 'port=' . (int)($CFG->dboptions['dbport'] ?: 3306) . "\n"
    . 'user=' . $quote($CFG->dbuser) . "\n"
    . 'password=' . $quote($CFG->dbpass) . "\n");

$failed = false;
foreach ($databases as $database) {
    $file = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . $database . '_' . date('Y-m-d_His') . '.sql';
    echo "Exporting $database ...\n";
    $process = proc_open([
        $mysqldump,
        "--defaults-extra-file=$optionsfile",
        '--single-transaction',
        '--quick',
        '--hex-blob',
        '--default-character-set=utf8mb4',
        "--result-file=$file",
        $database,
    ], [1 => STDOUT, 2 => STDERR], $pipes);
    $code = is_resource($process) ? proc_close($process) : 1;
    if ($code !== 0) {
        // A partial dump must not be mistaken for a good one.
        @unlink($file);
        fwrite(STDERR, "FAILED: $database was not exported.\n");
        $failed = true;
        continue;
    }
    if (isset($opts['formysql']) && !for_mysql($file)) {
        @unlink($file);
        fwrite(STDERR, "FAILED: could not make $database's file fit MySQL.\n");
        $failed = true;
        continue;
    }
    printf("Saved %s (%.1f MB)\n", $file, filesize($file) / 1048576);
}
exit($failed ? 1 : 0);
