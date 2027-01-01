<?php
// Demo data for what each subscription plan shows on Home, and a check of it. Three plans: the channel subscription, Plan A
// with 2 courses and Plan C with 2 other courses. Test users: a PG student, a Practitioner and a Psychologist for every
// combination of them; Students with the channel only; and, without a plan,
// a site administrator and a Manager; and a Feed editor with the channel, who writes in the Featured Feed.
//
//   Active plans                Featured Feed   Course updates     System updates
//   Channel                     YES             NO                 NO
//   Plan A (or Plan C)          NO              its 2 courses      YES
//   Channel + Plan A (or C)     YES             its 2 courses      YES
//   Plan A + Plan C             NO              all 4 courses      YES
//   Channel + Plan A + Plan C   YES             all 4 courses      YES
//   Administrator               YES             every course       YES
//   Manager                     NO              every course       YES
//   Feed editor with Channel    YES             NO                 NO, and writes in the feed
//
//   php seedplans.php                            shows what it would do, changes nothing
//   php seedplans.php --yes --password=<password>   does it, then runs the check
//   php seedplans.php --existing                 the plans for the site's existing users instead of test users: shows who would
//                                                get which, changes nothing; with --yes does it
//   php seedplans.php --undo                     shows the subscriptions --existing gave; with --yes ends them
//   php seedplans.php --removeusers              shows this script's test users; with --yes deletes them, the plans stay
//   php seedplans.php --check                    only the check: PASS or FAIL for every cell; changes nothing
//   TENANT=<slug> php seedplans.php              a tenant   (PowerShell: $env:TENANT="<slug>")
//
// The channel is the plan that sells the course Feeds (seedfeedscourse.php), with "Includes the Featured Feed" ticked by this script:
// FROM THEN ON ONLY subscribers of such a plan, administrators and the feed's writers read the feed, visitors no longer. When the
// site has no such plan, the course Feeds and the plan "Channel subscription" are made here, and seedfeedscourse.php fills that course.
// Feed posts and system updates are those of seedfeed.php, which this script runs.
// Plan A and Plan C are for PG students, Practitioners and Psychologists: everyone joins with their own role, and can buy both.
// --existing spreads the combinations evenly over the users of each role; Students get the channel only. Someone who is already in
// a course gets course and system updates from it, so they never get the channel alone: that could not show feeds only. Left as they are: administrators, feed editors, staff and teachers with
// another role, people who already have a plan with courses, and those it gave plans before. Whoever has the channel keeps it.
// The subscriptions are for 30 days, marked as demo data, and --undo ends only them, never one bought or changed since.
// Run again it adds only what is missing, and renews the test users' ended subscriptions. No email is sent and no payment made up.
// `php unseed.php` removes the courses, Plan A, Plan C and the test users. After --existing it keeps the two plans, as real users
// have had them: switch them off on the Plans page.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');

use local_editorial\editor_role;
use local_editorial\post;
use local_editorial\system_updates;
use local_lmssub\access_engine;
use local_lmssub\account_role;
use local_lmssub\plan_manager;
use local_lmssub\subscription_manager;
use theme_eadtraining\local\home_feed;

const PLANS_DEPARTMENT = 'Plans demo'; // Marks the test users as this script's.
const PLANS_DAYS = 30;
const PLANS_ROLES = ['student' => 'Student', 'pg' => 'PG student', 'practitioner' => 'Practitioner', 'psychologist' => 'Psychologist',
    'admin' => 'Administrator', 'manager' => 'Manager', 'feededitor' => 'Feed editor'];
const PLANS_STAFF = ['admin', 'manager']; // No plan: they are in every course.
const CHANNEL_NAME = 'Channel subscription';
const EXISTING_REASON = 'Demo data (seedplans.php --existing)'; // In the history of the subscriptions: --undo knows them by it.

[$options, $unknown] = cli_get_params(['yes' => false, 'check' => false, 'password' => '', 'existing' => false,
    'undo' => false, 'removeusers' => false]);
if ($unknown) {
    cli_error('Unknown option: ' . implode(' ', $unknown));
}
$site = getenv('TENANT') ?: '(main site)';
cli_writeln("\nSite: $site  {$CFG->wwwroot}");
set_exception_handler(function (\Throwable $e) use ($site) {
    fwrite(STDERR, "Plans on $site FAILED: " . $e->getMessage() . "\nIt can be run again: it goes on where it stopped.\n");
    exit(1);
});
if (!class_exists(plan_manager::class) || !get_config('local_lmssub', 'version') || !enrol_get_plugin('lmssub')
        || !class_exists(post::class) || !post::available()) {
    cli_error('The subscription plugins or the Featured Feed are not installed: run admin/cli/upgrade.php first.');
}
if (!class_exists(home_feed::class)) {
    cli_error('The theme theme_eadtraining is not there.');
}

// Plan => price, description and its courses: short name => name, topic, two course updates, an announcement.
$catalogue = [
    'Plan A' => ['price' => 500, 'description' => 'Two courses on mood and sleep, with their updates.', 'courses' => [
        'PLNA01-202701' => ['Mood Disorders in Practice', 'Recognising and treating depression and bipolar disorder.',
            [['Mood chart added', 'A printable mood chart is now in section 1. Fill it in for one week.'],
                ['New reading on relapse prevention', 'Section 2 has a new reading on early warning signs.']],
            ['Live session on Friday', 'We discuss two invented cases of low mood on Friday at 5:00 pm.']],
        'PLNA02-202701' => ['Sleep and Mental Health', 'How sleep and mental health affect each other, and what helps.',
            [['Sleep diary template added', 'Use the sleep diary in section 1 before the next lesson.'],
                ['Lesson on shift work updated', 'Section 2 now covers rotating shifts.']],
            ['Question hour this week', 'Bring your questions on sleep hygiene on Wednesday.']],
    ]],
    'Plan C' => ['price' => 500, 'description' => 'Two courses on therapy skills and assessment, with their updates.', 'courses' => [
        'PLNC01-202701' => ['Foundations of Talking Therapies', 'Listening, formulation and the structure of a session.',
            [['Role play instructions added', 'Section 1 explains the three roles. Change after each round.'],
                ['Session plan template', 'Section 2 has a one-page template for planning a session.']],
            ['Practice groups are open', 'Choose your practice group before Monday.']],
        'PLNC02-202701' => ['Psychological Assessment Basics', 'Choosing tests, giving them fairly and explaining the results.',
            [['Checklist for test conditions', 'Go through the checklist in section 1 before you give a test.'],
                ['Sample report added', 'Section 2 has an invented report with comments.']],
            ['Assessment workshop on Saturday', 'We practise standard instructions in pairs.']],
    ]],
];
// Username => first name, last name, plans, role (PLANS_ROLES), username in an earlier version of this script: renamed.
$people = [
    'asha.kaul' => ['Asha', 'Kaul', ['Channel'], 'practitioner', 'plan.channel'],
    'nitin.grover' => ['Nitin', 'Grover', ['Plan A'], 'practitioner', 'plan.a'],
    'sunita.pathak' => ['Sunita', 'Pathak', ['Plan C'], 'practitioner', 'plan.c'],
    'rakesh.trivedi' => ['Rakesh', 'Trivedi', ['Channel', 'Plan A'], 'practitioner', 'plan.channel.a'],
    'lata.gokhale' => ['Lata', 'Gokhale', ['Channel', 'Plan C'], 'practitioner', 'plan.channel.c'],
    'vinod.rawat' => ['Vinod', 'Rawat', ['Plan A', 'Plan C'], 'practitioner', 'plan.a.c'],
    'geeta.sengupta' => ['Geeta', 'Sengupta', ['Channel', 'Plan A', 'Plan C'], 'practitioner', 'plan.channel.a.c'],
    'rohit.chawla' => ['Rohit', 'Chawla', ['Channel'], 'student', 'plan.student.channel'],
    'simran.luthra' => ['Simran', 'Luthra', ['Channel'], 'student', 'plan.student.a'],
    'tejas.salvi' => ['Tejas', 'Salvi', ['Channel'], 'student', 'plan.student.c'],
    'megha.dixit' => ['Megha', 'Dixit', ['Channel'], 'pg', 'plan.pg.channel'],
    'anand.kurian' => ['Anand', 'Kurian', ['Plan A'], 'pg', 'plan.pg.a'],
    'ritu.mahajan' => ['Ritu', 'Mahajan', ['Plan C'], 'pg', 'plan.pg.c'],
    'gaurav.bedi' => ['Gaurav', 'Bedi', ['Channel', 'Plan A'], 'pg', ''],
    'ishita.talwar' => ['Ishita', 'Talwar', ['Channel', 'Plan C'], 'pg', ''],
    'mohit.solanki' => ['Mohit', 'Solanki', ['Plan A', 'Plan C'], 'pg', ''],
    'payal.barua' => ['Payal', 'Barua', ['Channel', 'Plan A', 'Plan C'], 'pg', ''],
    'sanjay.vaidya' => ['Sanjay', 'Vaidya', ['Channel'], 'psychologist', 'plan.psychologist.channel'],
    'preeti.ahuja' => ['Preeti', 'Ahuja', ['Plan A'], 'psychologist', 'plan.psychologist.a'],
    'kiran.nanda' => ['Kiran', 'Nanda', ['Plan C'], 'psychologist', 'plan.psychologist.c'],
    'vivek.phadke' => ['Vivek', 'Phadke', ['Channel', 'Plan A'], 'psychologist', ''],
    'alka.wagle' => ['Alka', 'Wagle', ['Channel', 'Plan C'], 'psychologist', ''],
    'naresh.kohli' => ['Naresh', 'Kohli', ['Plan A', 'Plan C'], 'psychologist', ''],
    'seema.lamba' => ['Seema', 'Lamba', ['Channel', 'Plan A', 'Plan C'], 'psychologist', ''],
    'mahesh.bisht' => ['Mahesh', 'Bisht', [], 'admin', 'plan.admin'],
    'sudha.sood' => ['Sudha', 'Sood', [], 'manager', 'plan.manager'],
    'neeta.kelkar' => ['Neeta', 'Kelkar', ['Channel'], 'feededitor', ''],
];
const PLANS_ENDS_USER = 'rakesh.trivedi'; // Channel + Plan A: the check ends one of the two.
$label = fn(array $plans, string $role): string => PLANS_ROLES[$role] . ($plans ? ': ' . implode(' + ', $plans) : '');

// ---------------------------------------------------------------------------------------------------------------
// What is there already.
// ---------------------------------------------------------------------------------------------------------------

/** The channel plan: the one that sells Feeds only. */
$findchannel = function () use ($DB): int {
    $feeds = system_updates::feeds_id();
    foreach ($DB->get_records('local_lmssub_plan', ['active' => 1], 'sortorder, id') as $plan) {
        if ($feeds && array_map('intval', array_values(plan_manager::courses_for_plan((int) $plan->id))) === [$feeds]) {
            return (int) $plan->id;
        }
    }
    return 0;
};
/** Plan A or Plan C of this script: by its name and its first course. */
$findplan = function (string $name) use ($DB, $catalogue): int {
    return (int) $DB->get_field_sql(
        "SELECT p.id
           FROM {local_lmssub_plan} p
           JOIN {local_lmssub_scope} s ON s.planid = p.id AND s.scopetype = ?
           JOIN {course} c ON c.id = s.targetid
          WHERE p.name = ? AND c.shortname = ?
       ORDER BY p.id", [plan_manager::SCOPE_COURSE, $name, array_key_first($catalogue[$name]['courses'])], IGNORE_MULTIPLE);
};
/** A test user by username, or still under the username of an earlier version. */
$finduser = function (string $username) use ($DB, $CFG, $people): ?stdClass {
    $local = ['mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0];
    $user = $DB->get_record('user', ['username' => $username] + $local)
        ?: ($people[$username][4] !== '' ? $DB->get_record('user', ['username' => $people[$username][4]] + $local) : null);
    if ($user && $user->department !== PLANS_DEPARTMENT) {
        cli_error("There is another user $user->username, not made by this script.");
    }
    return $user ?: null;
};
/** The live subscriptions --existing gave, whose last change is still that one. */
$given = function () use ($DB): array {
    return $DB->get_records_sql(
        "SELECT s.*, u.username, p.name AS planname
           FROM {local_lmssub_sub} s
           JOIN {user} u ON u.id = s.userid
           JOIN {local_lmssub_plan} p ON p.id = s.planid
           JOIN {local_lmssub_event} e ON e.subid = s.id
          WHERE s.status = :active AND " . $DB->sql_compare_text('e.reason', 255) . " = :reason
                AND NOT EXISTS (SELECT 1 FROM {local_lmssub_event} later WHERE later.subid = s.id AND later.id > e.id)
       ORDER BY u.username, s.id", ['active' => subscription_manager::STATUS_ACTIVE, 'reason' => EXISTING_REASON]);
};
$planids = ['Channel' => $findchannel(), 'Plan A' => $findplan('Plan A'), 'Plan C' => $findplan('Plan C')];

// ---------------------------------------------------------------------------------------------------------------
// The check: what Home gives each test user.
// ---------------------------------------------------------------------------------------------------------------

if ($options['check']) {
    $PAGE->set_context(context_system::instance());
    $PAGE->set_url('/');
    \core\session\manager::set_user(get_admin()); // The feed gives nothing to those who may not read it.
    $post = post::published(1);
    if (in_array(0, $planids, true) || !$post) {
        cli_error('The demo data is not there: run php seedplans.php --yes --password=<password> first.');
    }
    $postid = (int) reset($post)->id;
    $courses = [];
    foreach ($catalogue as $name => $plan) {
        foreach (array_keys($plan['courses']) as $shortname) {
            $courses[$name][(int) $DB->get_field('course', 'id', ['shortname' => $shortname], MUST_EXIST)] = $shortname;
        }
    }
    $labels = array_replace([], ...array_values($courses));
    $failed = $cells = 0;

    /** Whether an account has the role it is for, and joined the courses of its plans with that role only. */
    $hasrole = function (stdClass $user, string $role, array $courseids) use ($DB): bool {
        if ($role === 'admin') {
            return is_siteadmin($user->id);
        }
        if ($role === 'manager') {
            return user_has_role_assignment($user->id, (int) $DB->get_field('role', 'id', ['shortname' => 'manager']),
                context_system::instance()->id);
        }
        if ($role === 'feededitor') {
            return editor_role::has((int) $user->id) && post::can_edit_all() && !post::can_manage();
        }
        foreach ($courseids as $courseid) {
            $held = $DB->get_fieldset_sql('SELECT DISTINCT r.shortname FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
                WHERE ra.userid = ? AND ra.contextid = ?', [$user->id, context_course::instance($courseid)->id]);
            if ($held !== [$role]) {
                return false;
            }
        }
        return (account_role::of_user((int) $user->id)['groups'][0][0] ?? '') === $role;
    };

    /** One line of the matrix: a user, as if only these plans were active. */
    $line = function (string $title, string $username, array $plans, string $role) use ($hasrole, $DB, $courses, $labels,
            $postid, $finduser, &$failed, &$cells): void {
        if (class_exists('\block_courseupdates\local\feed') && get_config('block_courseupdates', 'version')) {
            \cache::make('block_courseupdates', 'feed')->purge();
        }
        $user = $finduser($username) ?? cli_error("No user $username: run with --yes first.");
        \core\session\manager::set_user($user);
        $home = home_feed::export();
        $tabs = array_column($home['tabs'], 'key');
        $items = ['feed' => 0, 'course' => 0, 'system' => 0];
        $got = [];
        foreach ($home['items'] as $item) {
            $items[$item['section']]++;
            if ($item['section'] === 'course') {
                $got[(int) $item['courseid']] = true;
            }
        }
        $own = [];
        foreach (array_diff($plans, ['Channel']) as $plan) {
            $own += $courses[$plan];
        }
        $staff = in_array($role, PLANS_STAFF, true);
        $want = ['feed' => $role === 'admin' || $role === 'feededitor' || in_array('Channel', $plans, true), 'course' => $staff || $own, 'system' => $staff || $own];
        $ok = $hasrole($user, $role, array_keys($own));
        $cells++;
        $failed += $ok ? 0 : 1;
        $text = '  ' . str_pad($username, 18) . str_pad($title, 44) . str_pad($ok ? 'PASS' : 'FAIL', 6);
        foreach ($want as $section => $expected) {
            $shown = in_array($section, $tabs, true);
            // A tab that is shown has something in it, one that is hidden gives nothing away.
            $ok = $shown === $expected && ($items[$section] > 0) === $expected;
            $detail = '';
            if ($section === 'feed') {
                // The feed's own pages and links follow the same rule.
                $ok = $ok && post::can_read() === $expected && (post::get($postid) !== null) === $expected;
            } else if ($section === 'course') {
                // Staff: updates of any course of the site, the newest only.
                $ok = $ok && ($staff || (!array_diff_key($got, $own) && !array_diff_key($own, $got)));
                $names = array_map(fn($id) => strtok($labels[$id] ?? "course $id", '-'), array_keys($got));
                sort($names);
                $detail = $names ? ' ' . ($staff ? '(site staff)' : implode(',', $names)) : '';
            }
            $cells++;
            $failed += $ok ? 0 : 1;
            $text .= str_pad(($ok ? 'PASS ' : 'FAIL ') . ($shown ? 'YES' : 'NO') . $detail, $section === 'course' ? 40 : 15);
        }
        cli_writeln(rtrim($text));
    };
    $heading = fn(string $title) => cli_writeln("\n  " . str_pad('Username', 18) . str_pad($title, 44) . str_pad('Role', 6) . str_pad('Featured Feed', 15)
        . str_pad('Course updates', 40) . 'System updates');

    $heading('Role and active plans');
    foreach ($people as $username => [, , $plans, $role]) {
        $line($label($plans, $role), $username, $plans, $role);
    }

    // A plan that ends, in a transaction that is always undone.
    $heading('After a plan ends');
    foreach (['Channel' => ['Plan A'], 'Plan A' => ['Channel']] as $ends => $left) {
        $user = $finduser(PLANS_ENDS_USER) ?? cli_error('No user ' . PLANS_ENDS_USER . ': run with --yes first.');
        $sub = subscription_manager::find_current((int) $user->id, $planids[$ends]);
        $transaction = $DB->start_delegated_transaction();
        try {
            subscription_manager::expire($sub, 'seedplans.php --check');
            $line("Channel + Plan A, $ends ends", PLANS_ENDS_USER, $left, 'practitioner');
        } finally {
            $DB->force_transaction_rollback();
        }
    }
    if (class_exists('\block_courseupdates\local\feed') && get_config('block_courseupdates', 'version')) {
        \cache::make('block_courseupdates', 'feed')->purge();
    }
    cli_writeln("\n" . ($failed ? "FAIL: $failed of $cells cells are wrong." : "PASS: all $cells cells are right."));
    exit($failed ? 1 : 0);
}

if ($options['undo']) {
    $subs = $given();
    foreach ($subs as $sub) {
        cli_writeln("  $sub->username: $sub->planname");
    }
    if (!$options['yes'] || !$subs) {
        cli_writeln("\n" . count($subs) . ' subscription(s) given by --existing. Nothing was changed.' . ($subs ? ' To end them: add --yes' : ''));
        exit(0);
    }
    $CFG->noemailever = true; // This run only.
    \core\session\manager::set_user(get_admin());
    foreach ($subs as $sub) {
        subscription_manager::expire(subscription_manager::get((int) $sub->id), 'seedplans.php --undo');
    }
    cli_writeln("\n" . count($subs) . ' subscription(s) ended.');
    exit(0);
}

if ($options['removeusers']) {
    require_once($CFG->dirroot . '/user/lib.php');
    $tests = array_filter($DB->get_records('user', ['department' => PLANS_DEPARTMENT, 'deleted' => 0], 'username'),
        fn($user) => $user->email === "$user->username@example.com"
            && (isset($people[$user->username]) || in_array($user->username, array_column($people, 4), true)));
    foreach ($tests as $user) {
        cli_writeln("  $user->username");
    }
    if (!$options['yes'] || !$tests) {
        cli_writeln("\n" . count($tests) . ' test user(s). Nothing was changed.' . ($tests ? ' To delete them: add --yes' : ''));
        exit(0);
    }
    $CFG->noemailever = true; // This run only.
    // Another administrator than the test one, which is deleted too.
    $admins = array_values(array_diff(array_map('intval', explode(',', $CFG->siteadmins)), array_map('intval', array_keys($tests))));
    if (!$admins) {
        cli_error('The site would have no administrator left: nothing was changed.');
    }
    set_config('siteadmins', implode(',', $admins));
    \core\session\manager::set_user($DB->get_record('user', ['id' => $admins[0]], '*', MUST_EXIST));
    foreach ($tests as $user) {
        foreach (['event', 'order', 'sub', 'override', 'device'] as $table) {
            if ($DB->get_manager()->table_exists("local_lmssub_$table")) {
                $DB->delete_records("local_lmssub_$table", ['userid' => $user->id]);
            }
        }
        delete_user($DB->get_record('user', ['id' => $user->id], '*', MUST_EXIST));
    }
    cli_writeln("\n" . count($tests) . ' test user(s) deleted. The plans and courses stay.');
    exit(0);
}

// Existing users => the plans each of them gets.
$assign = [];
if ($options['existing']) {
    // The seven combinations.
    $people = array_values(array_filter($people, fn($person) => $person[3] === 'practitioner'));
    $counts = []; // Role => combination => how many got it.
    $done = array_flip(array_map(fn($sub) => (int) $sub->userid, $given()));
    $left = ['administrator' => 0, 'feed editor' => 0, 'other role' => 0, 'has a course plan' => 0, 'student with the channel' => 0,
        'done before' => 0];
    foreach ($DB->get_records_select('user', 'deleted = 0 AND suspended = 0 AND confirmed = 1 AND id <> :guest AND department <> :demo',
            ['guest' => $CFG->siteguest, 'demo' => PLANS_DEPARTMENT], 'username') as $user) {
        $id = (int) $user->id;
        if (is_siteadmin($id)) {
            $left['administrator']++;
            continue;
        }
        if (editor_role::has($id)) { // They always see the feed.
            $left['feed editor']++;
            continue;
        }
        if (isset($done[$id])) {
            $left['done before']++;
            continue;
        }
        // Each of their roles must be one that Plan A and Plan C give: anyone else would get all the roles of the plan.
        $groups = account_role::of_user($id)['groups'];
        if (!$groups || array_filter($groups, fn($group) => !array_intersect($group, ['student', 'pg', 'practitioner', 'psychologist']))) {
            $left['other role']++;
            continue;
        }
        $live = access_engine::live_planids($id);
        $haschannel = $planids['Channel'] && in_array($planids['Channel'], $live, true);
        if (array_filter(array_diff($live, [$planids['Channel']]), fn($planid) => plan_manager::courses_for_plan($planid))) {
            $left['has a course plan']++;
            continue;
        }
        $isstudent = !array_diff(array_column($groups, 0), ['student']);
        if ($isstudent && $haschannel) {
            $left['student with the channel']++;
            continue;
        }
        // The combination given least so far that fits what they have; a Student: the channel.
        $inacourse = (bool) array_diff(array_map('intval', array_keys(enrol_get_all_users_courses($id, true, 'id'))),
            [system_updates::feeds_id()]);
        $role = implode(',', array_unique(array_column($groups, 0)));
        $counts[$role] ??= array_fill(0, count($people), 0);
        $fits = array_filter($counts[$role], fn($i) => $isstudent ? $people[$i][2] === ['Channel']
            : (!$haschannel || in_array('Channel', $people[$i][2], true)) && (!$inacourse || $people[$i][2] !== ['Channel']),
            ARRAY_FILTER_USE_KEY);
        // Each role starts at another combination, so that together they have all of them.
        $start = 2 * array_search($role, array_keys($counts), true);
        $order = array_keys($fits);
        usort($order, fn($a, $b) => [$fits[$a], ($a - $start + 70) % 7] <=> [$fits[$b], ($b - $start + 70) % 7]);
        $pick = $order[0];
        $counts[$role][$pick]++;
        $assign[$id] = [$user->username, $people[$pick][2], $haschannel];
    }
    $people = []; // No test users.
}

// ---------------------------------------------------------------------------------------------------------------
// What it would do.
// ---------------------------------------------------------------------------------------------------------------

$there = fn(string $what, bool $exists) => cli_writeln('  ' . str_pad($what, 64) . ($exists ? 'there already' : 'new'));
$there('Channel' . ($planids['Channel'] ? ': "' . plan_manager::get_plan($planids['Channel'])->name . '"' : ' (course Feeds and its plan)'),
    (bool) $planids['Channel']);
foreach ($catalogue as $name => $plan) {
    $there("$name, Rs {$plan['price']} per month", (bool) $planids[$name]);
    foreach ($plan['courses'] as $shortname => [$fullname]) {
        $there("  $fullname ($shortname)", $DB->record_exists('course', ['shortname' => $shortname]));
    }
}
$missing = 0;
foreach ($people as $username => [, , $plans, $role]) {
    $exists = (bool) $finduser($username);
    $missing += $exists ? 0 : 1;
    $there("User $username, " . $label($plans, $role), $exists);
}
if ($options['existing']) {
    cli_writeln("\nExisting users who get plans: " . count($assign));
    foreach ($assign as [$username, $plans, $haschannel]) {
        cli_writeln('  ' . str_pad($username, 32) . implode(' + ', $plans) . ($haschannel ? '  (has the channel already)' : ''));
    }
    cli_writeln('Left as they are: ' . implode(', ', array_map(fn($why, $n) => "$why $n", array_keys($left), $left)));
}
cli_writeln("\nThe channel plan includes the Featured Feed: visitors and people without that plan do not read the feed then.");
if (!$options['yes']) {
    cli_writeln("\nNothing was changed. To do this: add --yes" . ($missing ? ' --password=<password for the test users>' : ''));
    exit(0);
}
if ((int) get_config('local_lmssub', 'version') < access_engine::FEED_VERSION) {
    cli_error('The site must be upgraded first: run admin/cli/upgrade.php.');
}
$password = (string) $options['password'];
if ($missing) {
    $policyerror = '';
    if ($password === '' || $password === '1') {
        cli_error('Give the password of the test users: --password=<password>');
    }
    if (!check_password_policy($password, $policyerror)) {
        cli_error('--password is too weak for this site: ' . trim(html_to_text($policyerror, 0, false)));
    }
    // One of the test users is a site administrator: a password everybody knows only on a local copy.
    if ($password === 'Admin@123' && !preg_match('~^https?://([\w-]+\.)*(localhost|127\.0\.0\.1)(:\d+)?(/|$)~', $CFG->wwwroot)) {
        cli_error('This is not a local copy, and one of the test users is a site administrator: give a password of your own.');
    }
}

// ---------------------------------------------------------------------------------------------------------------
// Courses with their updates.
// ---------------------------------------------------------------------------------------------------------------

$admin = get_admin();
\core\session\manager::set_user($admin);
core_php_time_limit::raise();
$CFG->noemailever = true; // This run only.
$gen = \core\test\phpunit\phpunit_util::get_data_generator();
$forumgen = $gen->get_plugin_generator('mod_forum');
$para = fn(string ...$texts) => implode('', array_map(fn($t) => html_writer::tag('p', $t), $texts));
$now = time();
cli_writeln('');

/** A new discussion, once (by its title), logged as posting it on the site does: the course updates are read from the log. */
$discuss = function (stdClass $forum, string $subject, string $message, string $type) use ($DB, $forumgen, $para, $admin, $now): void {
    if ($DB->record_exists('forum_discussions', ['forum' => $forum->id, 'name' => $subject])) {
        return;
    }
    $discussion = $forumgen->create_discussion(['course' => $forum->course, 'forum' => $forum->id, 'userid' => $admin->id,
        'name' => $subject, 'subject' => $subject, 'message' => $para($message), 'messageformat' => FORMAT_HTML, 'mailed' => 1,
        'timemodified' => $now]);
    $cm = get_coursemodule_from_instance('forum', $forum->id, $forum->course, false, MUST_EXIST);
    \mod_forum\event\discussion_created::create(['context' => context_module::instance($cm->id), 'userid' => $admin->id,
        'objectid' => $discussion->id, 'other' => ['forumid' => $forum->id, 'forumtype' => $forum->type]])->trigger();
    if (class_exists('\block_courseupdates\local\display') && \block_courseupdates\local\display::is_ready()) {
        \block_courseupdates\local\display::save((int) $discussion->id, \block_courseupdates\local\display::DEFAULTS[$type]);
    }
};

$category = $DB->get_field('course_categories', 'id', ['name' => 'Psychology', 'parent' => 0], IGNORE_MULTIPLE)
    ?: core_course_category::create(['name' => 'Psychology', 'description' => 'Department of Psychology.'])->id;
$courseids = [];
foreach ($catalogue as $name => $plan) {
    foreach ($plan['courses'] as $shortname => [$fullname, $summary, $updates, $announcement]) {
        $course = $DB->get_record('course', ['shortname' => $shortname]) ?: $gen->create_course(['fullname' => $fullname,
            'shortname' => $shortname, 'category' => $category, 'summary' => $para($summary), 'summaryformat' => FORMAT_HTML,
            'format' => 'topics', 'numsections' => 2, 'startdate' => usergetmidnight($now)]);
        $courseids[$name][] = (int) $course->id;
        foreach ([1 => 'Introduction', 2 => 'In practice'] as $section => $title) {
            if (!$DB->record_exists('page', ['course' => $course->id, 'name' => $title])) {
                $gen->create_module('page', ['course' => $course->id, 'section' => $section, 'name' => $title,
                    'intro' => $para($summary), 'content' => $para($summary, 'Note one question for the next session.'),
                    'contentformat' => FORMAT_HTML]);
            }
        }
        if (class_exists('\block_courseupdates\local\poster') && get_config('block_courseupdates', 'version')) {
            $poster = '\block_courseupdates\local\poster';
            $forum = $DB->get_record('forum', ['id' => $poster::forum_id($poster::UPDATE, $course)], '*', MUST_EXIST);
            foreach ($updates as [$subject, $message]) {
                $discuss($forum, $subject, $message, $poster::UPDATE);
            }
        }
        $discuss(forum_get_course_forum($course->id, 'news'), $announcement[0], $announcement[1], 'announcement');
        rebuild_course_cache($course->id, true);
        cli_writeln("  OK    Course $shortname with its updates");
    }
}
get_log_manager()->dispose(); // Writes the buffered log entries now.

// ---------------------------------------------------------------------------------------------------------------
// Plans.
// ---------------------------------------------------------------------------------------------------------------

$student = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
if (class_exists('\local_rolerequest\teacher_roles')) {
    \local_rolerequest\teacher_roles::ensure(); // Practitioner and Psychologist, when the site lacks them.
}
if (!$DB->record_exists('role', ['shortname' => 'pg'])) {
    // PG (Postgraduate): a learner role with Student's permissions, as seedpsychology.php makes it.
    $pg = create_role('PG (Postgraduate)', 'pg', 'A learner role with the same permissions as Student.', 'student');
    reset_role_capabilities($pg);
    set_role_contextlevels($pg, get_default_contextlevels('student'));
    foreach (['manager', 'editingteacher', 'teacher'] as $archetype) {
        foreach ($DB->get_fieldset_select('role', 'id', 'archetype = ?', [$archetype]) as $fromid) {
            core_role_set_assign_allowed((int) $fromid, $pg);
            core_role_set_view_allowed((int) $fromid, $pg);
        }
    }
    cli_writeln('  OK    Role created: PG (Postgraduate), like Student');
}
$others = array_map('intval', $DB->get_fieldset_select('role', 'id', "shortname IN ('pg', 'practitioner', 'psychologist')"));
$makeplan = fn(string $name, string $description, string $type, array $roleids, array $ids, int $price): int =>
    plan_manager::save_plan((object) ['name' => $name, 'description' => $description, 'type' => $type, 'active' => 1,
        'devicelimit' => 2, 'gracedays' => 0, 'autorenew' => 0, 'roleids' => $roleids, 'courses' => $ids,
        'prices' => [['durationdays' => PLANS_DAYS, 'amount' => $price]]]);

if (!$planids['Channel']) {
    // As seedfeedscourse.php makes it, which adds the feeds of the course.
    $feeds = $DB->get_record('course', ['idnumber' => system_updates::FEEDS_IDNUMBER], '*', IGNORE_MULTIPLE)
        ?: create_course((object) ['fullname' => 'Feeds', 'shortname' => 'FEEDS', 'idnumber' => system_updates::FEEDS_IDNUMBER,
            'category' => $category, 'summary' => $para('Trends in psychiatry: blogs, videos, links, case studies and short updates.'),
            'summaryformat' => FORMAT_HTML, 'format' => 'topics', 'numsections' => 5, 'newsitems' => 0, 'visible' => 1,
            'startdate' => usergetmidnight($now)]);
    foreach (get_all_roles() as $role) {
        foreach (['moodle/course:manageactivities', 'moodle/course:update'] as $capability) {
            assign_capability($capability, CAP_PREVENT, $role->id, context_course::instance($feeds->id)->id, true);
        }
    }
    $planids['Channel'] = $makeplan(CHANNEL_NAME, 'The Featured Feed: blogs, videos, links, case studies and short updates, ' .
        'by monthly subscription.', plan_manager::TYPE_COURSE, [$student], [(int) $feeds->id], 200);
}
// The tick box "Includes the Featured Feed" (local_editorial\post::can_read()).
$DB->set_field('local_lmssub_plan', 'feed', 1, ['id' => $planids['Channel']]);
plan_manager::reset_caches();
foreach ($catalogue as $name => $plan) {
    if ($planids[$name]) {
        // Made by an earlier version of this script, for other roles: no longer for Students.
        $has = plan_manager::roleids_from_text($DB->get_field('local_lmssub_plan', 'roleids', ['id' => $planids[$name]]));
        $roleids = array_merge(array_diff($has, [$student]), $others);
        if (array_diff($roleids, $has) || in_array($student, $has, true)) {
            $DB->set_field('local_lmssub_plan', 'roleids', plan_manager::roleids_to_text($roleids),
                ['id' => $planids[$name]]);
        }
    }
    $planids[$name] = $planids[$name] ?: $makeplan($name, $plan['description'], plan_manager::TYPE_BUNDLE,
        $others, $courseids[$name], $plan['price']);
}
cli_writeln('  OK    Plans: ' . plan_manager::get_plan($planids['Channel'])->name . ', Plan A, Plan C');

// ---------------------------------------------------------------------------------------------------------------
// Test users and their subscriptions, which enrol them.
// ---------------------------------------------------------------------------------------------------------------

$signupfield = class_exists('\local_rolerequest\manager') ? (int) \local_rolerequest\manager::ensure_profile_field() : 0;
// What each signed up as, which is the role they join with: profile field and choice (local_lmssub\account_role).
$signups = ['student' => [$signupfield, 'Student'], 'practitioner' => [$signupfield, 'Practitioner'],
    'psychologist' => [$signupfield, 'Psychologist'],
    'pg' => [\theme_eadtraining\local\trial_signup::ensure_field(), \theme_eadtraining\local\trial_signup::PROFESSIONS[0]]];
foreach ($people as $username => [$first, $last, $plans, $role]) {
    $user = $finduser($username);
    if (!$user) {
        $user = $gen->create_user(['username' => $username, 'password' => $password, 'firstname' => $first, 'lastname' => $last,
            'email' => "$username@example.com", 'department' => PLANS_DEPARTMENT, 'country' => 'IN', 'auth' => 'manual']);
        [$fieldid, $choice] = $signups[$role] ?? [0, ''];
        if ($fieldid) {
            $DB->insert_record('user_info_data', (object) ['userid' => $user->id, 'fieldid' => $fieldid, 'data' => $choice,
                'dataformat' => 0]);
        }
    }
    if ($role === 'admin' && !is_siteadmin($user->id)) {
        // The ID number marks them for cleanup.php and unseed.php, as seedpsychology.php's.
        $DB->set_field('user', 'idnumber', 'seed-siteadmin', ['id' => $user->id]);
        set_config('siteadmins', $CFG->siteadmins . ',' . $user->id);
    } else if ($role === 'manager') {
        role_assign((int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST), $user->id,
            context_system::instance()->id);
    } else if ($role === 'feededitor') {
        role_assign(editor_role::ensure(), $user->id, context_system::instance()->id);
    }
    if (in_array($role, PLANS_STAFF, true) && class_exists('\local_rolerequest\staff_enrolment')) {
        // The site's own rule: its staff are in every course.
        foreach ($DB->get_fieldset_select('course', 'id', 'id <> ?', [SITEID]) as $courseid) {
            \local_rolerequest\staff_enrolment::enrol((int) $courseid, [(int) $user->id]);
        }
    }
    if ($user->username !== $username) {
        // Made by an earlier version: a real name now. The password, plans and courses stay.
        $DB->update_record('user', (object) ['id' => $user->id, 'username' => $username, 'firstname' => $first,
            'lastname' => $last, 'email' => "$username@example.com", 'timemodified' => time()]);
        \core\event\user_updated::create_from_userid($user->id)->trigger();
    }
    $live = access_engine::live_planids((int) $user->id);
    // A plan an earlier version gave this test user and this one does not.
    foreach (array_diff(array_keys($planids), $plans) as $name) {
        if (in_array($planids[$name], $live, true)) {
            subscription_manager::expire(subscription_manager::find_current((int) $user->id, $planids[$name]), 'seedplans.php');
        }
    }
    foreach ($plans as $name) {
        if (!in_array($planids[$name], $live, true)) {
            $prices = plan_manager::get_prices($planids[$name]);
            subscription_manager::grant((int) $user->id, $planids[$name], PLANS_DAYS, 'Demo data (seedplans.php)',
                $prices ? (int) reset($prices)->id : null);
        }
    }
    cli_writeln("  OK    User $username, " . $label($plans, $role));
}
foreach ($assign as $userid => [$username, $plans, $haschannel]) {
    // All of a user's plans or none, so that a run that stops can go on.
    $transaction = $DB->start_delegated_transaction();
    foreach ($haschannel ? array_diff($plans, ['Channel']) : $plans as $name) {
        $prices = plan_manager::get_prices($planids[$name]);
        subscription_manager::grant($userid, $planids[$name], PLANS_DAYS, EXISTING_REASON,
            $prices ? (int) reset($prices)->id : null);
    }
    $transaction->allow_commit();
}
if ($options['existing']) {
    cli_writeln('  OK    Plans given to ' . count($assign) . ' existing users');
}
purge_caches(['courses' => true]);

// ---------------------------------------------------------------------------------------------------------------
// Feed posts and system updates, then the check: each in a process of its own, for the same site (TENANT).
// ---------------------------------------------------------------------------------------------------------------

$run = function (string $script, string ...$arguments): int {
    passthru(implode(' ', array_map('escapeshellarg', [PHP_BINARY, __DIR__ . "/$script", ...$arguments])), $code);
    return $code;
};
cli_writeln('');
if ($run('seedfeed.php') !== 0) {
    cli_error('seedfeed.php failed, see above.');
}
// Existing users: each with their plans and what they see. Test users: the matrix.
exit($options['existing'] ? $run('planusers.php') : $run('seedplans.php', '--check'));
