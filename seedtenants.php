<?php
// Demo data for three tenants, each with its own subjects, so their landing pages show different courses:
//
//   mindcare    MindCare Institute       PSY101, PSY210, PSY180   (psychology)
//   bizacademy  Business Skills Academy  XLS110, COM120, MKT130   (business)
//   techskills  TechSkills Academy       CS140,  ACC150, PM170    (technology and finance)
//
// For each tenant: creates it if it does not exist yet (tenants.php create), wipes its data and seeds it with
// seed.php --reset: 10 students, 10 faculty, 3 courses (2, 3 and 4 sections) with one of every activity and
// resource and content inside them (announcements, forum discussions, book chapters, glossary terms, quiz questions,
// assignment submissions and grades, calendar events), plus plans, subscribers and payments. Then it copies the
// main site's look and landing page to it (tenants.php syncdesign), so the landing page lists these courses.
//
//   php seedtenants.php --dbadmin=root                 XAMPP: root may create databases, Moodle's account may not
//   php seedtenants.php --only=mindcare                one of the three
//   php seedtenants.php --adminpass=Admin#Pass123 --password=Admin@123
//
// --adminpass: password of each NEW tenant's admin (existing tenants keep theirs). --password: the seeded accounts.
// Runs the existing seeding again on an existing tenant: its courses, users and payments are replaced.

if (PHP_SAPI !== 'cli') {
    exit("Command line only.\n");
}

const SEED_TENANTS = [
    'mindcare' => ['MindCare Institute', 'PSY101,PSY210,PSY180', 20261211],
    'bizacademy' => ['Business Skills Academy', 'XLS110,COM120,MKT130', 20261212],
    'techskills' => ['TechSkills Academy', 'CS140,ACC150,PM170', 20261213],
];

$opts = getopt('', ['dbadmin:', 'dbadminpass:', 'only:', 'adminpass:', 'password:', 'help']);
if (isset($opts['help'])) {
    echo "Creates and seeds three demo tenants (" . implode(', ', array_keys(SEED_TENANTS)) . ").\n" .
        "Usage: php seedtenants.php [--dbadmin=root] [--dbadminpass=<pw>] [--only=<slug>] " .
        "[--adminpass=<new tenant admin password>] [--password=<seeded users' password>]\n";
    exit(0);
}
$adminpass = $opts['adminpass'] ?? 'Admin#Pass123';
$userpass = $opts['password'] ?? 'Admin@123';
$dbargs = [];
if (isset($opts['dbadmin'])) {
    $dbargs[] = '--dbadmin=' . $opts['dbadmin'];
}
if (isset($opts['dbadminpass'])) {
    $dbargs[] = '--dbadminpass=' . $opts['dbadminpass'];
}

$tenants = SEED_TENANTS;
if (isset($opts['only'])) {
    if (!isset($tenants[$opts['only']])) {
        fwrite(STDERR, "Unknown tenant '{$opts['only']}'. Choose from: " . implode(', ', array_keys($tenants)) . "\n");
        exit(1);
    }
    $tenants = [$opts['only'] => $tenants[$opts['only']]];
}

/**
 * Runs a PHP script with TENANT set ('' = main site); returns its exit code.
 *
 * @param string $slug
 * @param array $args Script path, then its arguments.
 * @return int
 */
function seedtenants_run(string $slug, array $args): int {
    putenv("TENANT=$slug");
    passthru(implode(' ', array_map('escapeshellarg', [PHP_BINARY, ...$args])), $rc);
    putenv('TENANT=');
    return $rc;
}

// Where tenants live (config-local.php), to see which exist already.
$CFG = new stdClass();
require(__DIR__ . '/config-local.php');

$done = $failed = [];
foreach ($tenants as $slug => [$fullname, $courses, $seed]) {
    echo "\n==================== $slug ($fullname) ====================\n";

    if (!is_dir("$tenantsroot/$slug")) {
        echo "Creating tenant $slug\n";
        if (seedtenants_run('', [__DIR__ . '/tenants.php', 'create', $slug, $adminpass, $fullname, ...$dbargs]) !== 0) {
            $failed[] = "$slug (create)";
            continue;
        }
    } else {
        echo "Tenant $slug exists: its data will be replaced.\n";
    }

    echo "Seeding $slug: 10 students, 10 faculty, courses $courses\n";
    if (seedtenants_run($slug, [__DIR__ . '/seed.php', '--reset', "--courses=$courses", "--seed=$seed",
            "--password=$userpass"]) !== 0) {
        $failed[] = "$slug (seed)";
        continue;
    }

    // After seeding, so the courses picked in landing page sections are matched to this tenant's courses.
    if (seedtenants_run('', [__DIR__ . '/tenants.php', 'syncdesign', $slug]) !== 0) {
        $failed[] = "$slug (landing page)";
        continue;
    }
    $done[] = $slug;
}

echo "\n==================== Summary ====================\n";
foreach ($done as $slug) {
    printf("%-12s %s  courses %s\n", $slug, sprintf($urlpattern, "$slug.$basedomain"), SEED_TENANTS[$slug][1]);
}
if ($done) {
    echo "New tenants' admin: admin / $adminpass (existing tenants keep their admin password).\n" .
        "Seeded students and faculty: password $userpass (usernames are printed above).\n";
}
if ($failed) {
    fwrite(STDERR, 'Failed: ' . implode(', ', $failed) . "\n");
    exit(1);
}
