<?php
// Demo data for three tenants, each with its own subjects, so their landing pages show different courses:
//
//   mindcare    MindCare Institute       PSY101, PSY210 in Clinical Psychiatry, PSY180 in Counselling and Wellbeing
//   bizacademy  Business Skills Academy  XLS110, COM120, MKT130   category Business Skills
//   techskills  TechSkills Academy       CS140,  ACC150, PM170    category Technology and Finance
//
// For each tenant: creates it if it does not exist yet (tenants.php create), cleans it up completely (cleanup.php:
// every course, user except the admins, payment, plan and log of that tenant goes) and seeds it with
// seed.php --reset --teacherroles=practitioner,psychologist --category=<category>:
//   - 10 students, 10 practitioners and 10 psychologists, each enrolled in two of the three courses (person n
//     in courses n % 3 and (n + 1) % 3) with their own role, so their
//     announcements and Latest updates come from both; the tenant's admin is enrolled in all three as teacher
//     (and as site admin can open everything);
//   - 3 courses (2, 3 and 4 sections) in the tenant's one category, each with one of every activity and resource and
//     content inside them: announcements, forum discussions and replies, book chapters, glossary terms, quiz
//     questions, assignment submissions and grades, calendar events (deadlines in the coming week);
//   - the activity log behind "Latest updates" (new activities, announcements, posts, submissions, grades,
//     enrolments), by the people who did them and spread over the past week;
//   - exactly three subscription plans, one per course, each giving the combination of roles Student, Practitioner
//     and Psychologist (whoever buys one gets all three in that course); subscribers who paid for them, and a
//     pending and a failed payment.
// mindcare differs (seed.php --teacherroles=practitioner,psychiatrist --plantypes): 10 students, 10 practitioners and
// 10 psychiatrists; two categories (two courses in one, one in the other); and three plans of the three kinds, each
// giving a pair of roles:
//   Single course  Counselling Skills for Beginners       Student + Practitioner
//   Bundle         the two Clinical Psychiatry courses    Student + Psychiatrist
//   All access     every course                           Practitioner + Psychiatrist
// The tenant's admin is a site administrator: full access to everything, and enrolled in every course as teacher.
// Then it copies the main site's look and landing page to it (tenants.php syncdesign), so the landing page lists
// these courses. The Practitioner and Psychologist roles come from local_rolerequest: run the upgrade first.
//
//   php seedtenants.php --dbadmin=root                 XAMPP: root may create databases, Moodle's account may not
//   php seedtenants.php --only=mindcare --dbadmin=root one of the three
//   php seedtenants.php --adminpass=Admin#Pass123 --password=Admin@123
//
// --adminpass: password of each NEW tenant's admin (existing tenants keep theirs). --password: the seeded accounts.
// Runs again on an existing tenant: ALL its courses, users (except admins), plans and payments are replaced.

if (PHP_SAPI !== 'cli') {
    exit("Command line only.\n");
}

// slug => [name, course codes, random seed, category (two, comma separated: courses 1-2 and course 3),
//          staff roles besides Student, further seed.php options].
const SEED_TENANTS = [
    'mindcare' => ['MindCare Institute', 'PSY101,PSY210,PSY180', 20261211, 'Clinical Psychiatry,Counselling and Wellbeing',
        'practitioner,psychiatrist', ['--plantypes', '--planroles=student+practitioner,student+psychiatrist,practitioner+psychiatrist']],
    'bizacademy' => ['Business Skills Academy', 'XLS110,COM120,MKT130', 20261212, 'Business Skills',
        'practitioner,psychologist', []],
    'techskills' => ['TechSkills Academy', 'CS140,ACC150,PM170', 20261213, 'Technology and Finance',
        'practitioner,psychologist', []],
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
foreach ($tenants as $slug => [$fullname, $courses, $seed, $category, $teacherroles, $extra]) {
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

    echo "Cleaning up $slug, then seeding: 10 students, 10 of each of $teacherroles, courses $courses in " .
        "\"$category\"\n";
    if (seedtenants_run($slug, [__DIR__ . '/seed.php', '--reset', "--courses=$courses", "--seed=$seed",
            "--password=$userpass", "--teacherroles=$teacherroles", "--category=$category", ...$extra]) !== 0) {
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
        "Seeded students and staff: password $userpass (usernames are printed above).\n";
}
if ($failed) {
    fwrite(STDERR, 'Failed: ' . implode(', ', $failed) . "\n");
    exit(1);
}
