<?php
// Removes the demo data the seeding scripts added to one site, and nothing else: real courses, users, plans and
// payments stay. (cleanup.php is the other tool: it wipes ALL data of a site.)
//
//   php unseed.php --dry-run      lists what would be removed, removes nothing
//   php unseed.php                asks you to type the database name, then removes it
//   php unseed.php --yes          removes it without asking
//
// Picks the site like every CLI script: TENANT unset = main site, TENANT=<slug> = that tenant.
// Every site at once: php tenants.php each unseed.php --yes
//
// What counts as seeded:
//   seed.php       users whose email is <username>@example.com; courses whose short name is a catalogue code plus the
//                  month (PSY101-202612, PSY101-202612-2, ...); the subscription plans made for those courses and the
//                  "All Access Pass"; the seeded users' payments, orders, subscriptions, role requests, messages and
//                  notifications; the "<Month Year> batch" cohorts; the "Orientation for the ... batch" site events;
//                  the "Online payments" account when seed.php created it and nothing else uses it.
//   tenants.php seed (tool_generator)   users tool_generator_000001, ...; courses testcourse_1, ...
//   samples/       the courses PSY-SAMPLE-101 and PSY-SAMPLE-201; the six Level 2 activities (ID numbers L2-S1-PAGE ...)
//                  added to an existing course, which itself stays.
// Then the catalogue and sample categories (Psychology, Health and Wellness, Business and Technology, Languages,
// Psychiatry) are deleted when nothing is left in them. Logs of the removed courses and users go too.
//
// Not removed here:
//   - the course Feeds and its plan "Channel subscription" (seedfeedscourse.php, seedplans.php): real people may subscribe;
//   - the demo tenants of seedtenants.php: delete each with  php tenants.php delete <slug>  (tipps, bizacademy,
//     techskills) if you want them gone completely;
//   - the homepage of samples/install_psychiatry_homepage.php (site settings, not data): undo it with that script's
//     --restore option.
//
// This cannot be undone. Back up the database and dataroot first if you may need the data again.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/calendar/lib.php');

[$options, $unrecognised] = cli_get_params(['yes' => false, 'dry-run' => false, 'help' => false],
    ['y' => 'yes', 'n' => 'dry-run', 'h' => 'help']);
if ($unrecognised) {
    cli_error('Unknown option: ' . implode(', ', $unrecognised));
}
if ($options['help']) {
    echo "Removes the demo data of seed.php, tenants.php seed and samples/ from this site; real data stays.\n" .
        "Usage: php unseed.php [--dry-run] [--yes]   (TENANT=<slug> for a tenant)\n";
    exit(0);
}

/** @var string[] Course codes of seed.php's catalogue, seedpsychiatry.php, seedpsychology.php and seedplans.php. */
const UNSEED_CODES = ['PSY101', 'HLT201', 'XLS110', 'COM120', 'MKT130', 'CS140', 'PSY210', 'ACC150', 'HLT160', 'PM170',
    'PSY180', 'ENG190', 'PSYC310', 'PSYC320', 'PSYC330',
    'PSYD410', 'PSYD420', 'PSYD430', 'PSYDCH',
    'PLNA01', 'PLNA02', 'PLNC01', 'PLNC02'];
/** @var string[] Short names of the courses the samples/ scripts create. */
const UNSEED_SAMPLE_COURSES = ['PSY-SAMPLE-101', 'PSY-SAMPLE-201'];
/** @var string[] ID numbers of the activities create_level2_health_stress_content.php adds. */
const UNSEED_SAMPLE_ACTIVITIES = ['L2-S1-PAGE', 'L2-S1-ASSESS', 'L2-S1-QUIZ', 'L2-S2-PAGE', 'L2-S2-ASSESS', 'L2-S2-QUIZ'];
/** @var string[] Top-level categories the seeding creates; deleted only when empty. */
const UNSEED_CATEGORIES = ['Psychology', 'Health and Wellness', 'Business and Technology', 'Languages', 'Psychiatry'];

$site = getenv('TENANT') ?: '(main site)';
echo "Site: $site  {$CFG->wwwroot}\nDatabase: {$CFG->dbname}\n";

set_exception_handler(function (\Throwable $e) use ($site) {
    fwrite(STDERR, "Unseeding of $site FAILED: " . $e->getMessage() . "\n");
    exit(1);
});

\core\session\manager::set_user(get_admin());
core_php_time_limit::raise();
raise_memory_limit(MEMORY_HUGE);
$dbman = $DB->get_manager();

/**
 * Deletes the rows of a table whose field is one of the ids (in chunks), if the table exists.
 *
 * @param string $table
 * @param string $field
 * @param int[] $ids
 * @param string $extra Extra SQL condition.
 * @param array $extraparams
 * @return void
 */
function unseed_delete_in(string $table, string $field, array $ids, string $extra = '', array $extraparams = []): void {
    global $DB;
    if (!$ids || !$DB->get_manager()->table_exists($table)) {
        return;
    }
    foreach (array_chunk(array_values($ids), 1000) as $chunk) {
        [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'u');
        $DB->delete_records_select($table, "$field $in" . ($extra ? " AND $extra" : ''), $params + $extraparams);
    }
}

// ---------------------------------------------------------------------------------------------------------------
// Find the seeded data.
// ---------------------------------------------------------------------------------------------------------------

// Courses.
$codepattern = '/^(' . implode('|', UNSEED_CODES) . ')-\d{6}(-\d+)?$/';
$courses = [];
foreach ($DB->get_records_select('course', 'id <> ?', [SITEID], 'id', 'id, shortname, fullname') as $course) {
    if (preg_match($codepattern, $course->shortname) || preg_match('/^testcourse_\d+$/', $course->shortname)
            || in_array($course->shortname, UNSEED_SAMPLE_COURSES, true)) {
        $courses[(int) $course->id] = $course;
    }
}
$courseids = array_keys($courses);

// Users: never a site admin or guest, except the one seed.php --siteaccounts added (ID number seed-siteadmin).
$seedadmins = array_map('intval', $DB->get_fieldset_select('user', 'id', 'idnumber = ? AND deleted = 0', ['seed-siteadmin']));
$keep = array_values(array_diff(array_map('intval', explode(',', $CFG->siteadmins)), $seedadmins));
$keep[] = (int) $CFG->siteguest;
$users = [];
$rs = $DB->get_recordset_select('user', 'deleted = 0 AND (' . $DB->sql_like('email', ':email', false) . ' OR ' .
    $DB->sql_like('username', ':gen') . ')', ['email' => '%@example.com', 'gen' => 'tool\_generator\_%'], 'id',
    'id, username, email, firstname, lastname');
foreach ($rs as $user) {
    $seeded = core_text::strtolower($user->email) === core_text::strtolower($user->username) . '@example.com'
        || preg_match('/^tool_generator_\d{6}$/', $user->username);
    if ($seeded && !in_array((int) $user->id, $keep, true)) {
        $users[(int) $user->id] = $user;
    }
}
$rs->close();
$userids = array_keys($users);

// Sample activities added to a course that stays.
$cms = [];
[$in, $params] = $DB->get_in_or_equal(UNSEED_SAMPLE_ACTIVITIES);
foreach ($DB->get_records_select('course_modules', "idnumber $in AND deletioninprogress = 0", $params, 'id',
        'id, course, idnumber') as $cm) {
    if (!isset($courses[(int) $cm->course])) {
        $cms[(int) $cm->id] = $cm;
    }
}

// Subscription plans: the ones for seeded courses only, and the seeded All Access Pass when no real user has it.
$plans = [];
$keptplans = [];
if ($dbman->table_exists('local_lmssub_plan')) {
    foreach ($DB->get_records('local_lmssub_plan', null, 'id', 'id, name, type, description') as $plan) {
        $scopes = $DB->get_records('local_lmssub_scope', ['planid' => $plan->id], '', 'id, scopetype, targetid');
        $targets = array_map(fn($s) => (int) $s->targetid, array_filter($scopes, fn($s) => $s->scopetype === 'course'));
        $isseeded = ($scopes && count($targets) === count($scopes) && !array_diff($targets, $courseids))
            // seedpsychology.php's students' plan, sold without a course.
            || ($plan->name === 'Psychology Channel' && array_column($scopes, 'scopetype') === ['nocourse']
                && $plan->description === 'Short psychology lessons, study tips and updates for students, by monthly subscription.')
            || ($plan->type === 'allaccess' && $plan->name === 'All Access Pass' && !$scopes
                && $plan->description === 'Every course on the site, including new ones as they launch.');
        if (!$isseeded) {
            continue;
        }
        // Someone who is not a seeded user subscribed to it: it is in real use, keep it.
        $subscribers = array_map('intval', $DB->get_fieldset_select('local_lmssub_sub', 'DISTINCT userid', 'planid = ?',
            [$plan->id]));
        if (array_diff($subscribers, $userids)) {
            $keptplans[] = $plan->name;
            continue;
        }
        $plans[(int) $plan->id] = $plan;
    }
}
$planids = array_keys($plans);

// Cohorts "<Month Year> batch" that hold only seeded users.
$cohorts = [];
$select = $DB->sql_like('name', ':name') . ' AND ' . $DB->sql_like('description', ':desc') . " AND component = ''";
foreach ($DB->get_records_select('cohort', $select, ['name' => '% batch', 'desc' => 'Learners who joined in %'])
        as $cohort) {
    $members = array_map('intval', $DB->get_fieldset_select('cohort_members', 'userid', 'cohortid = ?', [$cohort->id]));
    if (!array_diff($members, $userids)) {
        $cohorts[(int) $cohort->id] = $cohort;
    }
}

// Site events "Orientation for the <Month Year> batch".
$events = $DB->get_records_select('event', "eventtype = 'site' AND " . $DB->sql_like('name', ':name') . ' AND ' .
    $DB->sql_like('description', ':desc'), ['name' => 'Orientation for the % batch',
        'desc' => '%Meet your faculty and get a tour of the platform.%'], 'id', 'id, name');

// The seed scripts' articles in the Featured Feed and notices in the site announcements (where older versions put the
// articles too), recognised by their titles.
require_once($CFG->dirroot . '/mod/forum/lib.php');
$sitenewsforum = $DB->get_record('forum', ['course' => SITEID, 'type' => 'news']);
[$in, $params] = $DB->get_in_or_equal(['New guidelines on adolescent sleep and mood', 'Burnout among residents: what helps',
    'CBT for insomnia: a short primer', 'Talking with families about first-episode psychosis',
    'Mindful breaks in a busy clinic',
    // seedfeed.php
    'WHO releases updated guidance on depression care in primary settings',
    'Early intervention in psychosis: what the latest trials show',
    'Ketamine and esketamine for treatment-resistant depression',
    'Mental Healthcare Act: advance directives in practice',
    'Suicide prevention: safety planning in the emergency department',
    'Child and adolescent psychiatry: screen time and sleep',
    'I had a black dog, his name was depression', 'WHO: facts and guidance on depression',
    'Case study: low mood after a change of shift pattern', 'Reading tip: start with the limits of a study',
    'Picture: five habits for better sleep', 'Picture: a breathing exercise for a busy day',
    'Picture: warning signs to take seriously', 'Living with a black dog: for family and carers',
    'NIMH: signs and treatment of schizophrenia', 'How a sleep diary helps in the clinic',
    'Videos and pictures now show in the Featured Feed', 'Keep an update for later with the star',
    'Home now has separate tabs', 'Planned maintenance: sample notice',
    // seedpsychology.php
    'Why testing yourself works better than reading again',
    'Thoughts, feelings and actions: the CBT triangle explained',
    'Listening well: five habits of good counsellors',
    'Reading a psychological test report: where to start',
    'Confidentiality and its limits in everyday practice',
    'Sleep, memory and exams: a short guide for students'], SQL_PARAMS_NAMED);
$sitenews = $sitenewsforum ? $DB->get_records_select('forum_discussions', "forum = :forum AND name $in",
    $params + ['forum' => $sitenewsforum->id]) : [];
$feedposts = $dbman->table_exists('local_editorial_post')
    ? $DB->get_fieldset_select('local_editorial_post', 'id', "title $in", $params) : [];

// What is in them, for the summary.
$count = function (string $table, string $field, array $ids) use ($DB, $dbman): int {
    if (!$ids || !$dbman->table_exists($table)) {
        return 0;
    }
    $n = 0;
    foreach (array_chunk($ids, 1000) as $chunk) {
        [$in, $params] = $DB->get_in_or_equal($chunk);
        $n += $DB->count_records_select($table, "$field $in", $params);
    }
    return $n;
};

cli_writeln('');
cli_writeln('Seeded data found:');
cli_writeln('  Courses:          ' . count($courses) . ($courses ? '  (' . implode(', ',
    array_slice(array_map(fn($c) => $c->shortname, $courses), 0, 12)) . (count($courses) > 12 ? ', ...' : '') . ')' : ''));
cli_writeln('  Users:            ' . count($users) . ($users ? '  (' . implode(', ',
    array_slice(array_map(fn($u) => $u->username, $users), 0, 8)) . (count($users) > 8 ? ', ...' : '') . ')' : ''));
cli_writeln('  Sample activities in other courses: ' . count($cms));
cli_writeln('  Plans:            ' . count($plans) . ($plans ? '  (' . implode('; ', array_map(fn($p) => $p->name, $plans)) . ')' : ''));
if ($keptplans) {
    cli_writeln('  Kept, real subscribers: ' . implode('; ', $keptplans));
}
cli_writeln('  Payments:         ' . $count('payments', 'userid', $userids));
cli_writeln('  Role requests:    ' . $count('local_rolerequest', 'userid', $userids));
cli_writeln('  Cohorts:          ' . count($cohorts));
cli_writeln('  Site events:      ' . count($events));
cli_writeln('  Site news:        ' . count($sitenews));
cli_writeln('  Feed posts:       ' . count($feedposts));

if (!$courses && !$users && !$cms && !$plans && !$cohorts && !$events && !$sitenews && !$feedposts) {
    cli_writeln("\nNothing seeded on $site.");
    exit(0);
}
if ($options['dry-run']) {
    cli_writeln("\nDry run: nothing was removed.");
    exit(0);
}
if (!$options['yes']) {
    echo "\nThis permanently deletes the data above. Type the database name to confirm: ";
    if (trim((string) fgets(STDIN)) !== $CFG->dbname) {
        cli_error('Aborted: the name did not match, nothing was deleted.');
    }
}

cli_writeln("\nUnseeding of $site started.");

// ---------------------------------------------------------------------------------------------------------------
// Remove it. Rows other code does not clean up first, while the ids are still known.
// ---------------------------------------------------------------------------------------------------------------

// Subscriptions, orders and payments of the seeded users and plans.
foreach (['local_lmssub_event', 'local_lmssub_order', 'local_lmssub_sub', 'local_lmssub_override',
        'local_lmssub_device'] as $table) {
    unseed_delete_in($table, 'userid', $userids);
}
foreach (['local_lmssub_order', 'local_lmssub_sub', 'local_lmssub_price', 'local_lmssub_scope'] as $table) {
    unseed_delete_in($table, 'planid', $planids);
}
unseed_delete_in('local_lmssub_override', 'courseid', $courseids);
unseed_delete_in('local_lmssub_plan', 'id', $planids);
foreach (['payments', 'paygw_lmspay_order', 'paygw_razorpay_order', 'paygw_razorpay_upi', 'local_rolerequest'] as $table) {
    unseed_delete_in($table, 'userid', $userids);
}
cli_writeln('  Plans, subscriptions, payments and role requests: removed');

// The payment account seed.php creates when a site has none, if nothing uses it now.
$account = $DB->get_record('payment_accounts', ['name' => 'Online payments', 'idnumber' => ''], '*', IGNORE_MULTIPLE);
if ($account && !$DB->record_exists('payments', ['accountid' => $account->id])
        && !$DB->record_exists('payment_gateways', ['accountid' => $account->id])
        && !($dbman->table_exists('local_lmssub_plan') && get_config('local_lmssub', 'paymentaccount') == $account->id
            && $DB->count_records('local_lmssub_plan') > 0)) {
    \core_payment\helper::delete_payment_account(new \core_payment\account($account->id));
    cli_writeln('  Payment account "Online payments": removed');
}

// Messages: conversations a seeded user takes part in (also the ones with the admin), contacts, notifications.
if ($userids) {
    $conversations = [];
    foreach (array_chunk($userids, 1000) as $chunk) {
        [$in, $params] = $DB->get_in_or_equal($chunk);
        $conversations += $DB->get_records_sql_menu(
            "SELECT DISTINCT c.id, c.type FROM {message_conversations} c
               JOIN {message_conversation_members} m ON m.conversationid = c.id
              WHERE m.userid $in AND c.type IN (?, ?)",
            array_merge($params, [\core_message\api::MESSAGE_CONVERSATION_TYPE_INDIVIDUAL,
                \core_message\api::MESSAGE_CONVERSATION_TYPE_SELF]));
    }
    foreach (array_keys($conversations) as $conversationid) {
        \core_message\api::delete_all_conversation_data((int) $conversationid);
    }
    foreach (['useridfrom', 'useridto'] as $field) {
        unseed_delete_in('notifications', $field, $userids);
    }
    foreach (['message_contacts' => ['userid', 'contactid'], 'message_contact_requests' => ['userid', 'requesteduserid'],
            'message_users_blocked' => ['userid', 'blockeduserid']] as $table => $fields) {
        foreach ($fields as $field) {
            unseed_delete_in($table, $field, $userids);
        }
    }
    // The admins' "new role request" notifications about seeded applicants.
    $DB->delete_records_select('notifications', "component = 'local_rolerequest' AND " .
        $DB->sql_like('fullmessage', ':email', false), ['email' => '%@example.com%']);
    cli_writeln('  Messages: ' . count($conversations) . ' conversations removed');
}

// Stars on the seeded courses (the admin's too) and the seeded users' own.
unseed_delete_in('favourite', 'itemid', $courseids, "component = 'core_course' AND itemtype = 'courses'");
unseed_delete_in('favourite', 'userid', $userids);

// Logs of the seeded courses and users.
unseed_delete_in('logstore_standard_log', 'courseid', $courseids);
unseed_delete_in('logstore_standard_log', 'userid', $userids);
unseed_delete_in('logstore_standard_log', 'relateduserid', $userids);
cli_writeln('  Logs of the seeded courses and users: removed');

// Courses (delete_course also removes their activities, enrolments, grades, completion, events, files and context).
$i = 0;
foreach ($courseids as $id) {
    delete_course($id, false);
    cli_writeln('  Courses: ' . (++$i) . '/' . count($courseids));
}
if ($courseids) {
    fix_course_sortorder();
}

// Their guidelines on the landing page (seedguidelines.php; theme_eadtraining\local\landing_cards).
$landingcards = json_decode((string) get_config('theme_eadtraining', 'landingcards'), true);
if ($courseids && is_array($landingcards['guides'] ?? null)) {
    $kept = array_values(array_filter($landingcards['guides'], fn($card) => !in_array((int) ($card['course'] ?? 0), $courseids, true)));
    if ($removed = count($landingcards['guides']) - count($kept)) {
        $landingcards['guides'] = $kept;
        set_config('landingcards', json_encode($landingcards, JSON_UNESCAPED_UNICODE), 'theme_eadtraining');
        cli_writeln("  Guidelines of the courses: $removed removed");
    }
}

foreach ($cms as $cm) {
    course_delete_module($cm->id);
    cli_writeln("  Activity $cm->idnumber removed from course $cm->course");
}

// Users (also their enrolments, role assignments, grades, cohort memberships, preferences and profile data).
// The seeded site admin stops being an admin first: Moodle never deletes an admin account.
if ($seedadmins) {
    set_config('siteadmins', implode(',', array_diff(array_map('intval', explode(',', $CFG->siteadmins)), $seedadmins)));
}
$i = 0;
foreach ($users as $user) {
    delete_user($DB->get_record('user', ['id' => $user->id]));
    if (++$i % 10 === 0 || $i === count($users)) {
        cli_writeln("  Users: $i/" . count($users));
    }
}

foreach ($cohorts as $cohort) {
    cohort_delete_cohort($cohort);
}
cli_writeln('  Cohorts: ' . count($cohorts) . ' removed');

foreach ($events as $event) {
    calendar_event::load($event->id)->delete();
}
cli_writeln('  Site events: ' . count($events) . ' removed');

if ($sitenews) {
    $sitecm = get_coursemodule_from_instance('forum', $sitenewsforum->id, SITEID, false, MUST_EXIST);
    foreach ($sitenews as $discussion) {
        forum_delete_discussion($discussion, true, get_site(), $sitecm, $sitenewsforum);
    }
}
cli_writeln('  Site news: ' . count($sitenews) . ' articles removed');
array_map([\local_editorial\post::class, 'delete'], $feedposts);
cli_writeln('  Feed posts: ' . count($feedposts) . ' removed');

// Seeding categories left empty; Moodle needs one top-level category, so the last one always stays.
$removed = [];
foreach (UNSEED_CATEGORIES as $name) {
    foreach ($DB->get_records('course_categories', ['name' => $name, 'parent' => 0]) as $record) {
        if ($DB->count_records('course_categories', ['parent' => 0]) <= 1) {
            break 2;
        }
        $category = core_course_category::get($record->id, MUST_EXIST, true);
        if (!$DB->record_exists('course', ['category' => $record->id])
                && !$DB->record_exists('course_categories', ['parent' => $record->id])) {
            $category->delete_full(false);
            $removed[] = $name;
        }
    }
}
cli_writeln('  Empty categories removed: ' . ($removed ? implode(', ', $removed) : 'none'));

// Files of the deleted courses and users, caches.
(new \core\task\file_trash_cleanup_task())->execute();
purge_all_caches();

cli_writeln("Unseeding of $site finished successfully.");
