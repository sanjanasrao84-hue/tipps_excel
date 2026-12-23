<?php
// Psychology department demo for one site: people, 3 courses and 4 monthly subscription plans.
//
//   People (--people of each, default 5): Psychologists, Practitioners, PG students, and accounts with only the Student
//     role; one site administrator and one Manager.
//   Courses (category "Psychology"), each with 3 sections of pages, an assignment, a quiz and 2 announcements. Each role
//     is enrolled in two of the three:
//     PSYD410 Cognitive and Behavioural Psychology   Psychologists + Practitioners
//     PSYD420 Psychological Assessment and Testing   Practitioners + PG students
//     PSYD430 Counselling Psychology and Ethics      PG students + Psychologists
//   Plans, one month (30 days) each:
//     Psychology Channel   Rs 200, Student role only, without a course. The Student accounts are subscribed to it.
//     One plan per course  Rs 500, gives the two roles of that course (as in the list above).
//   Site news: 6 psychology articles in the site announcements. Home shows them to every logged-in user, enrolled or not.
//   The Student accounts are enrolled in no course. Their subscriptions are granted (source: admin), so no payment is made up
//   and the sales reports stay as they are.
//
// Usernames come from a fixed random seed. Emails are <username>@example.com and the course codes are in unseed.php, so
// `php unseed.php --dry-run` lists all of it and `php unseed.php --yes` removes it (with all other demo data).
//
//   php seedpsychology.php --password=<password for the new accounts> [--people=5]
//   TENANT=<slug> php seedpsychology.php --password=...      a tenant
//
// Run again in the same month, it adds no people, courses or plans: it adds the site news that is missing, lists them, sets the accounts' password to the one
// given, and takes the Student accounts out of every course. Until 23 December 2026 the channel was a course (PSYDCH) they
// were enrolled in: its plan becomes one without a course and that course is hidden.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');
require_once($CFG->dirroot . '/user/profile/lib.php');

[$options, $unrecognised] = cli_get_params(
    ['people' => 5, 'password' => '', 'seed' => 20261224, 'help' => false],
    ['h' => 'help']
);
if ($unrecognised) {
    cli_error('Unknown option: ' . implode(', ', $unrecognised));
}
if ($options['help']) {
    cli_writeln("Psychology department demo: people, 3 courses and 4 monthly plans.\n\n" .
        "php seedpsychology.php --password=<password> [--people=5]\n" .
        "--password: password of every new account, the site administrator's too (required).\n" .
        "--people: how many of each role (1-10). Remove it all with php unseed.php --yes.");
    exit(0);
}
$people = (int) $options['people'];
if ($people < 1 || $people > 10) {
    cli_error('--people must be between 1 and 10');
}
$site = getenv('TENANT') ?: '(main site)';

set_exception_handler(function (\Throwable $e) use ($site) {
    fwrite(STDERR, "Psychology seeding of $site FAILED: " . $e->getMessage() . "\n");
    exit(1);
});

\core\session\manager::set_user(get_admin());
core_php_time_limit::raise();
raise_memory_limit(MEMORY_HUGE);
mt_srand((int) $options['seed']);
$CFG->noemailever = true; // The example.com addresses are not real: this run sends no email.

$now = time();
$month = date('Ym', $now);
$system = context_system::instance();

cli_writeln("Psychology seeding of $site started ({$CFG->wwwroot})");

// ---------------------------------------------------------------------------------------------------------------
// What it creates.
// ---------------------------------------------------------------------------------------------------------------

const CHANNEL_PRICE = 200; // Rupees per month.
const COURSE_PRICE = 500;
const MONTH_DAYS = 30;     // "Monthly" on the plan form.

$catalogue = [
    'PSYD410' => [
        'name' => 'Cognitive and Behavioural Psychology',
        'roles' => ['psychologist', 'practitioner'],
        'tags' => ['Psychology', 'Cognition', 'Behaviour'],
        'summary' => 'How people learn, remember, think and change their behaviour, and how these findings are used in ' .
            'psychological practice.',
        'sections' => [
            ['Learning and behaviour', 'Classical and operant conditioning, observational learning, and how reinforcement ' .
                'shapes everyday behaviour.'],
            ['Memory and attention', 'Working memory, encoding and retrieval, selective attention, and why eyewitness ' .
                'memory can be unreliable.'],
            ['Thinking and decision making', 'Problem solving, common cognitive biases, and helping clients notice ' .
                'unhelpful patterns of thought.'],
        ],
        'assign' => 'Behaviour observation report',
        'quiz' => 'Learning and memory check',
        'posts' => [
            ['Welcome to Cognitive and Behavioural Psychology', 'Start with the reading in section 1 and bring one example ' .
                'of reinforcement from daily life to the first discussion.'],
            ['Observation report: topics open', 'Choose your setting for the behaviour observation report this week.'],
        ],
    ],
    'PSYD420' => [
        'name' => 'Psychological Assessment and Testing',
        'roles' => ['practitioner', 'pg'],
        'tags' => ['Psychology', 'Assessment', 'Psychometrics'],
        'summary' => 'Choosing, administering and interpreting psychological tests: reliability, validity, norms, and writing ' .
            'a clear assessment report.',
        'sections' => [
            ['Foundations of psychometrics', 'Reliability, validity, standardisation and norms, and what a test score can ' .
                'and cannot tell you.'],
            ['Intelligence and personality assessment', 'The main approaches to assessing ability and personality, and ' .
                'preparing a client for testing.'],
            ['Writing the assessment report', 'Bringing together interview, observation and test results in a report the ' .
                'client and the referrer can use.'],
        ],
        'assign' => 'Assessment report: a practice case',
        'quiz' => 'Psychometrics check',
        'posts' => [
            ['Assessment practice in pairs', 'Work in pairs this week and practise giving standard test instructions.'],
            ['Report outline added', 'Section 3 explains the parts of an assessment report. Use it for your assignment.'],
        ],
    ],
    'PSYD430' => [
        'name' => 'Counselling Psychology and Ethics',
        'roles' => ['pg', 'psychologist'],
        'tags' => ['Psychology', 'Counselling', 'Ethics'],
        'summary' => 'Core counselling skills, the therapeutic relationship and professional ethics: confidentiality, consent, ' .
            'boundaries and when to refer.',
        'sections' => [
            ['Core counselling skills', 'Active listening, open questions, reflection and summarising, practised in short ' .
                'role plays.'],
            ['The therapeutic relationship', 'Empathy, trust and collaboration, and repairing the relationship when ' .
                'something goes wrong.'],
            ['Ethics in practice', 'Confidentiality and its limits, informed consent, boundaries, supervision and referral.'],
        ],
        'assign' => 'Reflection on a role play',
        'quiz' => 'Ethics and boundaries check',
        'posts' => [
            ['Role play groups', 'Groups of three: counsellor, client and observer. Change roles after each session.'],
            ['Ethics discussion this week', 'Read section 3 and prepare one question about confidentiality.'],
        ],
    ],
];
// Role => label, department (also how a later run finds these accounts), "I am signing up as" choice.
$groups = [
    'psychologist' => ['Psychologists', 'Clinical Psychology', 'Psychologist'],
    'practitioner' => ['Practitioners', 'Psychology Practice', 'Practitioner'],
    'pg' => ['PG students', 'Psychology (PG)', 'Student'],
    'student' => ['Students', 'Psychology', 'Student'],
];
$channel = [
    'name' => 'Psychology Channel',
    'summary' => 'Short psychology lessons, study tips and updates for students, by monthly subscription.',
];
// Site news: title, topics, two paragraphs. The titles are in unseed.php too, which removes the articles by them.
$articles = [
    ['Why testing yourself works better than reading again', ['Psychology', 'Study skills'],
        'Recalling an answer from memory strengthens it more than reading the page a second time. Psychologists call this ' .
        'the testing effect.', 'Close the book after each section and write down three things you remember.'],
    ['Thoughts, feelings and actions: the CBT triangle explained', ['Psychology', 'CBT'],
        'Cognitive behavioural therapy looks at how what we think, feel and do affect each other.',
        'Changing one corner, often what we do, can shift the other two.'],
    ['Listening well: five habits of good counsellors', ['Psychology', 'Counselling'],
        'Open questions, reflecting feelings, short summaries, comfortable silence and no rush to give advice.',
        'Practise one habit at a time, first in everyday conversations.'],
    ['Reading a psychological test report: where to start', ['Psychology', 'Assessment'],
        'Begin with the reason for referral, then look at how reliable the scores are before what they seem to say.',
        'A score is one piece of evidence, read together with the interview and the history.'],
    ['Confidentiality and its limits in everyday practice', ['Psychology', 'Ethics'],
        'Clients need to know what stays private and when information has to be shared, before they start to talk.',
        'Explain it in plain words at the first meeting, and come back to it when needed.'],
    ['Sleep, memory and exams: a short guide for students', ['Psychology', 'Sleep'],
        'Sleep helps the brain keep what was learned during the day, so a night without it costs more than it gains.',
        'Plan the last revision for the early evening and keep the usual bedtime.'],
];

// ---------------------------------------------------------------------------------------------------------------
// Checks, before anything is created.
// ---------------------------------------------------------------------------------------------------------------

$password = (string) $options['password'];
$policyerror = '';
if ($password === '' || $password === '1') {
    cli_error('Give the password of the new accounts: --password=<password>. One of them is a site administrator.');
}
if (!check_password_policy($password, $policyerror)) {
    cli_error('--password is too weak for this site: ' . trim(html_to_text($policyerror, 0, false)));
}
if (!class_exists('\local_lmssub\plan_manager') || !$DB->get_manager()->table_exists('local_lmssub_plan')
        || !enrol_get_plugin('lmssub')) {
    cli_error('The subscription plugins (local_lmssub, enrol_lmssub) are not installed: run admin/cli/upgrade.php first.');
}
$pm = '\local_lmssub\plan_manager';
// The students' subscription: live, with no enrolment in any course.
$onlychannel = function (array $students, int $planid) use ($pm): void {
    global $DB;
    $subs = '\local_lmssub\subscription_manager';
    $engine = '\local_lmssub\access_engine';
    $prices = $pm::get_prices($planid);
    if (!$prices) {
        throw new \RuntimeException('the Psychology Channel plan has no active price');
    }
    $plan = $pm::get_plan($planid);
    foreach ($students as $user) {
        $current = $subs::find_current((int) $user->id, $planid);
        if (!$current || $engine::effective_end($current, $plan) <= time()) {
            $subs::grant((int) $user->id, $planid, MONTH_DAYS, 'Demo data', (int) reset($prices)->id);
        }
        // A course another subscription of theirs opens stays: it was bought or granted after the seeding.
        $bought = $engine::compute_user_access((int) $user->id);
        $enrolments = $DB->get_records_sql('SELECT ue.id AS ueid, e.* FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
            WHERE ue.userid = ?', [$user->id]);
        foreach ($enrolments as $instance) {
            if (!isset($bought[$instance->courseid]) && ($plugin = enrol_get_plugin($instance->enrol))) {
                $plugin->unenrol_user($instance, (int) $user->id);
            }
        }
        if ($bought) {
            cli_writeln("  NOTE  $user->username has another subscription, so keeps " . count($bought) . ' course(s)');
        } else if ($DB->record_exists('user_enrolments', ['userid' => $user->id])) {
            throw new \RuntimeException("$user->username is still enrolled in a course");
        }
    }
};
// Site news, for Home of every login. An article already there (same title) is left as it is.
$addnews = function (array $people) use ($articles, $now): void {
    global $CFG, $DB;
    $forumgen = \core\test\phpunit\phpunit_util::get_data_generator()->get_plugin_generator('mod_forum');
    $forum = forum_get_course_forum(SITEID, 'news');
    $cm = get_coursemodule_from_instance('forum', $forum->id, SITEID, false, MUST_EXIST);
    $context = context_module::instance($cm->id);
    $images = glob($CFG->dirroot . '/theme/eadtraining/_editor/model/psy-featured-courses/img/course-*.webp') ?: [];
    $added = 0;
    foreach ($articles as $i => [$title, $tags, $first, $second]) {
        if ($DB->record_exists('forum_discussions', ['forum' => $forum->id, 'name' => $title])) {
            continue;
        }
        $discussion = $forumgen->create_discussion(['course' => SITEID, 'forum' => $forum->id, 'userid' => get_admin()->id,
            'name' => $title, 'subject' => $title, 'message' => html_writer::tag('p', $first) . html_writer::tag('p', $second),
            'messageformat' => FORMAT_HTML, 'mailed' => 1, 'tags' => $tags]);
        $postid = (int) $DB->get_field('forum_posts', 'id', ['discussion' => $discussion->id, 'parent' => 0], MUST_EXIST);
        if ($images) {
            get_file_storage()->create_file_from_pathname(['contextid' => $context->id, 'component' => 'mod_forum',
                'filearea' => 'attachment', 'itemid' => $postid, 'filepath' => '/',
                'filename' => 'psychology-' . ($i + 1) . '.webp'], $images[$i % count($images)]);
        }
        // Newest first on Home: the first article 2 hours ago, each next one 9 hours earlier.
        $time = $now - (2 + 9 * $i) * HOURSECS;
        $DB->update_record('forum_posts', (object) ['id' => $postid, 'created' => $time, 'modified' => $time,
            'attachment' => $images ? 1 : 0]);
        $DB->set_field('forum_discussions', 'timemodified', $time, ['id' => $discussion->id]);
        $added++;
    }
    cli_writeln("  OK    Site news on Home: $added articles added, " . (count($articles) - $added) . ' there already');
    // Everyone reads it through the site's front page role, not through a course.
    $blocked = array_filter($people, fn($user) => !has_capability('mod/forum:viewdiscussion', $context, $user->id));
    if (!$cm->visible || $blocked) {
        cli_writeln('  NOTE  ' . ($cm->visible ? count($blocked) . ' of ' . count($people) . ' accounts' : 'Nobody but staff') .
            ' can read the site news, so their Home stays empty. ' . ($cm->visible ? 'In Site administration, search for ' .
            '"Default site home role" and choose "Authenticated user on site home".' :
            'Show the Site announcements forum on the site home.'));
    } else {
        cli_writeln('  OK    All ' . count($people) . ' accounts can read it');
    }
};
// This script's accounts: <username>@example.com, their department and, unlike seedpsychiatry.php's, no institution.
$accounts = fn(string $department): array => array_filter(
    $DB->get_records('user', ['department' => $department, 'institution' => '', 'deleted' => 0], 'id'),
    fn($user) => $user->email === "$user->username@example.com");
// Already there (this month): add nothing, list what there is and give its accounts the password of this run.
$existing = [];
foreach ([...array_keys($catalogue), 'PSYDCH'] as $code) {
    if ($course = $DB->get_record('course', ['shortname' => "$code-$month"], 'id, shortname, fullname')) {
        $existing[$course->id] = $course;
    }
}
if ($existing) {
    cli_writeln("\nThe psychology data is already on $site: no people, courses or plans were added.");
    // The channel as a course (earlier version of this script): its plan goes on without a course.
    $students = $accounts($groups['student'][1]);
    $oldchannel = current(array_filter($existing, fn($course) => $course->shortname === "PSYDCH-$month"));
    $channelplan = (int) $DB->get_field_sql("SELECT p.id FROM {local_lmssub_plan} p JOIN {local_lmssub_scope} s ON s.planid = p.id
        WHERE p.name = ? AND ((s.scopetype = 'course' AND s.targetid = ?) OR s.scopetype = 'nocourse') ORDER BY p.id DESC",
        [$channel['name'], $oldchannel ? $oldchannel->id : 0], IGNORE_MULTIPLE);
    if ($channelplan && !$pm::is_without_course($channelplan)) {
        $others = array_diff($DB->get_fieldset_select('local_lmssub_sub', 'DISTINCT userid', 'planid = ?', [$channelplan]),
            array_keys($students));
        if ($others) {
            cli_error('Other people subscribed to the Psychology Channel plan too (user ids ' . implode(', ', $others) .
                "), and they would lose its course.\nNothing was changed.");
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('local_lmssub_scope', ['planid' => $channelplan]);
        $DB->insert_record('local_lmssub_scope', (object) ['planid' => $channelplan, 'scopetype' => $pm::SCOPE_NOCOURSE,
            'targetid' => 0, 'includesub' => 0]);
        $transaction->allow_commit();
        $pm::reset_caches();
        course_change_visibility($oldchannel->id, false);
        cli_writeln("  OK    Psychology Channel plan: now without a course; the course $oldchannel->shortname is hidden");
    }
    if ($channelplan) {
        $onlychannel($students, $channelplan);
        cli_writeln('  OK    ' . count($students) . ' students: the Rs ' . CHANNEL_PRICE . ' subscription only');
    }
    $addnews(array_merge(...array_map($accounts, array_column(array_values($groups), 1)),
        ...array_map($accounts, ['Administration', 'Management'])));
    cli_writeln("\nCourses");
    foreach ($existing as $course) {
        cli_writeln("  $course->shortname  $course->fullname");
    }
    cli_writeln("\nPlans");
    $planids = $channelplan ? [$channelplan => 0] : [];
    foreach (array_keys($existing) as $courseid) {
        $planids += array_flip($DB->get_fieldset_select('local_lmssub_scope', 'planid', 'scopetype = ? AND targetid = ?',
            ['course', $courseid]));
    }
    foreach (array_keys($planids) as $planid) {
        $prices = array_map(fn($p) => 'Rs ' . ($p->amount / 100) . " for $p->durationdays days",
            \local_lmssub\plan_manager::get_prices((int) $planid));
        cli_writeln('  ' . \local_lmssub\plan_manager::get_plan((int) $planid)->name . ': ' . implode(', ', $prices));
    }
    cli_writeln("\nAccounts (password: the one you just gave)");
    $complete = $channelplan && count($planids) >= 4 && count($existing) - ($oldchannel ? 1 : 0) === count($catalogue);
    $wanted = array_map(fn($group) => [$group[0], $group[1]], $groups)
        + ['admin' => ['Site administrator', 'Administration'], 'manager' => ['Manager', 'Management']];
    foreach ($wanted as [$label, $department]) {
        $found = $accounts($department);
        foreach ($found as $user) {
            update_internal_user_password($user, $password);
        }
        $complete = $complete && $found;
        cli_writeln("  $label: " . (implode(', ', array_column($found, 'username')) ?: 'none'));
    }
    cli_writeln($complete ? "\nComplete." : "\nNOT COMPLETE: an earlier run stopped halfway. Remove the demo data (php unseed.php --dry-run " .
        'lists it, php unseed.php --yes removes it), then run this again.');
    exit($complete ? 0 : 1);
}
if (class_exists('\local_rolerequest\teacher_roles')) {
    \local_rolerequest\teacher_roles::ensure();
}
$roles = [];
foreach (['psychologist', 'practitioner', 'student', 'manager'] as $shortname) {
    $roles[$shortname] = (int) $DB->get_field('role', 'id', ['shortname' => $shortname]);
    if (!$roles[$shortname]) {
        cli_error("There is no role '$shortname' on this site: run admin/cli/upgrade.php first.");
    }
}

$gen = \core\test\phpunit\phpunit_util::get_data_generator();
$forumgen = $gen->get_plugin_generator('mod_forum');

// PG (Postgraduate): a learner role with Student's permissions, created as seed.php --studentroles=pg does.
$roles['pg'] = (int) $DB->get_field('role', 'id', ['shortname' => 'pg']);
if (!$roles['pg']) {
    $roles['pg'] = create_role('PG (Postgraduate)', 'pg', 'A learner role with the same permissions as Student.', 'student');
    reset_role_capabilities($roles['pg']);
    set_role_contextlevels($roles['pg'], get_default_contextlevels('student'));
    foreach (['manager', 'editingteacher', 'teacher'] as $archetype) {
        foreach ($DB->get_fieldset_select('role', 'id', 'archetype = ?', [$archetype]) as $fromid) {
            core_role_set_assign_allowed((int) $fromid, $roles['pg']);
            core_role_set_view_allowed((int) $fromid, $roles['pg']);
        }
    }
    cli_writeln('  OK    Role created: PG (Postgraduate), like Student');
}
$rolenames = role_get_names($system, ROLENAME_ALIAS, true);

// ---------------------------------------------------------------------------------------------------------------
// People.
// ---------------------------------------------------------------------------------------------------------------

$firstnames = ['Aditi', 'Akash', 'Amrita', 'Ashwin', 'Charu', 'Dev', 'Esha', 'Farhan', 'Gayatri', 'Gautam', 'Hema',
    'Imran', 'Ishaan', 'Jaya', 'Keerthi', 'Kunal', 'Leela', 'Madhav', 'Maya', 'Mohan', 'Nandini', 'Naveen', 'Pallavi',
    'Prakash', 'Radhika', 'Ravi', 'Rekha', 'Sahil', 'Sameer', 'Shalini', 'Tara', 'Tarun', 'Uma', 'Vidya', 'Vivek', 'Yash'];
$lastnames = ['Acharya', 'Arora', 'Bose', 'Chauhan', 'Dutta', 'Fernandes', 'Ghosh', 'Iyengar', 'Jain', 'Kamath', 'Khan',
    'Kumar', 'Malhotra', 'Mathew', 'Mukherjee', 'Murthy', 'Nambiar', 'Pai', 'Pandey', 'Prasad', 'Raman', 'Sethi', 'Shah',
    'Sinha', 'Thomas', 'Tiwari', 'Varghese', 'Yadav'];
$cities = ['Bengaluru', 'Mumbai', 'Chennai', 'Hyderabad', 'Pune', 'New Delhi', 'Kolkata', 'Mysuru', 'Kochi'];

// "I am signing up as" (local_rolerequest), so the site knows the role of each person.
$signupfield = class_exists('\local_rolerequest\manager') ? (int) \local_rolerequest\manager::ensure_profile_field() : 0;

$makeperson = function (string $department, string $signupas = '') use ($gen, $password, $firstnames, $lastnames, $cities,
        $signupfield): stdClass {
    global $DB, $CFG;
    for ($try = 0; $try < 200; $try++) {
        $first = $firstnames[array_rand($firstnames)];
        $last = $lastnames[array_rand($lastnames)];
        if (!$DB->record_exists('user', ['firstname' => $first, 'lastname' => $last, 'deleted' => 0])) {
            break;
        }
    }
    $base = core_text::strtolower(clean_param("$first.$last", PARAM_USERNAME));
    $username = $base;
    for ($n = 2; $DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]); $n++) {
        $username = $base . $n;
    }
    $user = $gen->create_user([
        'username' => $username, 'password' => $password, 'firstname' => $first, 'lastname' => $last,
        'email' => "$username@example.com", 'city' => $cities[array_rand($cities)], 'country' => 'IN',
        'department' => $department, 'auth' => 'manual',
    ]);
    if ($signupfield && $signupas !== '') {
        $DB->insert_record('user_info_data', (object) ['userid' => $user->id, 'fieldid' => $signupfield,
            'data' => $signupas, 'dataformat' => 0]);
    }
    return $user;
};

cli_writeln('People');
$users = [];
foreach ($groups as $key => [$label, $department, $signupas]) {
    for ($i = 0; $i < $people; $i++) {
        $users[$key][] = $makeperson($department, $signupas);
    }
    cli_writeln("  OK    $people $label");
}
// The site administrator is marked with the ID number seed-siteadmin, so cleanup.php and unseed.php remove it.
$siteadmin = $makeperson('Administration');
$DB->set_field('user', 'idnumber', 'seed-siteadmin', ['id' => $siteadmin->id]);
set_config('siteadmins', $CFG->siteadmins . ',' . $siteadmin->id);
$manager = $makeperson('Management');
role_assign($roles['manager'], $manager->id, $system->id);
cli_writeln('  OK    1 site administrator, 1 Manager');

// ---------------------------------------------------------------------------------------------------------------
// Courses and enrolments. The Student accounts are enrolled in none.
// ---------------------------------------------------------------------------------------------------------------

$category = $DB->get_record('course_categories', ['name' => 'Psychology', 'parent' => 0], '*', IGNORE_MULTIPLE);
$categoryid = $category ? $category->id : core_course_category::create(['name' => 'Psychology',
    'description' => 'Department of Psychology.'])->id;
$para = fn(string ...$texts) => implode('', array_map(fn($t) => html_writer::tag('p', $t), $texts));

/** A course with named sections, each with a page. */
$makecourse = function (string $code, array $c) use ($gen, $para, $month, $categoryid,
        $now): stdClass {
    global $DB;
    $course = $gen->create_course([
        'fullname' => $c['name'], 'shortname' => "$code-$month", 'category' => $categoryid,
        'summary' => $para($c['summary']), 'summaryformat' => FORMAT_HTML, 'format' => 'topics',
        'numsections' => count($c['sections']), 'startdate' => usergetmidnight($now - 7 * DAYSECS), 'enablecompletion' => 1,
    ]);
    core_tag_tag::set_item_tags('core', 'course', $course->id, context_course::instance($course->id), $c['tags']);
    foreach ($c['sections'] as $i => [$title, $text]) {
        $DB->set_field('course_sections', 'name', $title, ['course' => $course->id, 'section' => $i + 1]);
        $gen->create_module('page', ['course' => $course->id, 'section' => $i + 1, 'name' => 'Reading: ' . $title,
            'intro' => $para($text), 'content' => $para($text, 'Note one question to discuss with your group.'), 'contentformat' => FORMAT_HTML]);
    }
    rebuild_course_cache($course->id, true);
    return $course;
};
$announce = function (stdClass $course, array $posts, int $userid) use ($forumgen, $para, $now): void {
    $news = forum_get_course_forum($course->id, 'news');
    foreach ($posts as $i => [$subject, $message]) {
        $forumgen->create_discussion(['course' => $course->id, 'forum' => $news->id, 'userid' => $userid,
            'name' => $subject, 'subject' => $subject, 'message' => $para($message), 'messageformat' => FORMAT_HTML,
            'timemodified' => $now - (2 - $i) * DAYSECS, 'mailed' => 1]);
    }
};

cli_writeln('Courses');
$courses = [];
foreach ($catalogue as $code => $c) {
    $course = $courses[$code] = $makecourse($code, $c);
    $gen->create_module('assign', ['course' => $course->id, 'section' => 2, 'name' => $c['assign'],
        'intro' => $para('Submit a short write-up (500 to 800 words).'), 'duedate' => $now + 10 * DAYSECS,
        'assignsubmission_onlinetext_enabled' => 1]);
    // The quiz has no questions yet: the teachers add their own.
    $gen->create_module('quiz', ['course' => $course->id, 'section' => 3, 'name' => $c['quiz'],
        'intro' => $para('A short check on the topics of this course. Two attempts allowed.'), 'attempts' => 2]);

    $author = null;
    foreach ($c['roles'] as $key) {
        foreach ($users[$key] as $user) {
            $gen->enrol_user($user->id, $course->id, $roles[$key], 'manual');
            // Announcements are by a teacher of the course, never by a PG student.
            $author ??= $key !== 'pg' ? $user : null;
        }
    }
    $announce($course, $c['posts'], (int) ($author ?? $siteadmin)->id);
    cli_writeln("  OK    {$course->shortname} {$c['name']}: " .
        implode(' and ', array_map(fn($key) => count($users[$key]) . ' ' . $groups[$key][0], $c['roles'])));
}

// The new administrator and Manager in the courses (the site's own staff rule, when installed, for every course).
if (class_exists('\local_rolerequest\staff_enrolment')) {
    \local_rolerequest\staff_enrolment::sync_all();
} else {
    foreach ($courses as $course) {
        foreach ([$siteadmin, $manager] as $user) {
            $gen->enrol_user($user->id, $course->id, $roles['manager'], 'manual');
        }
    }
}
cli_writeln('  OK    Site administrator and Manager enrolled in all of them');

// ---------------------------------------------------------------------------------------------------------------
// Plans, and the students' channel subscriptions.
// ---------------------------------------------------------------------------------------------------------------

cli_writeln('Subscription plans');
$makeplan = fn(string $name, string $description, array $roleids, int $amount, int $courseid = 0): int => $pm::save_plan((object) [
    'name' => $name, 'description' => $description, 'type' => $pm::TYPE_COURSE, 'active' => 1, 'devicelimit' => 2,
    'gracedays' => 0, 'autorenew' => 0, 'roleids' => $roleids, 'courses' => [$courseid],
    'nocourse' => $courseid ? 0 : 1,
    'prices' => [['durationdays' => MONTH_DAYS, 'amount' => $amount]]]);

$channelplan = $makeplan($channel['name'], $channel['summary'], [$roles['student']], CHANNEL_PRICE);
cli_writeln("  OK    {$channel['name']}: Rs " . CHANNEL_PRICE . " per month, {$rolenames[$roles['student']]}, without a course");
foreach ($catalogue as $code => $c) {
    $roleids = array_map(fn($key) => $roles[$key], $c['roles']);
    $label = implode(' + ', array_map(fn($id) => $rolenames[$id], $roleids));
    $makeplan("{$c['name']} ($label)", $c['summary'], $roleids, COURSE_PRICE, (int) $courses[$code]->id);
    cli_writeln("  OK    {$c['name']}: Rs " . COURSE_PRICE . " per month, $label");
}

$onlychannel($users['student'], $channelplan);
cli_writeln('  OK    ' . count($users['student']) . ' students subscribed to the channel for one month, enrolled in no course');

cli_writeln('Site news');
$addnews(array_merge(...array_values($users), ...[[$siteadmin, $manager]]));

purge_caches(['courses' => true]);

// ---------------------------------------------------------------------------------------------------------------
// Summary.
// ---------------------------------------------------------------------------------------------------------------

if (!get_config('local_lmssub', 'enablecoursesubs')) {
    cli_writeln('  NOTE  Course subscriptions are switched off, so the plans are not on sale: Subscriptions > Settings.');
}
if (!$pm::get_payment_account_id()) {
    cli_writeln('  NOTE  No payment account is set, so nobody can pay for a plan yet: Subscriptions > Settings.');
}
cli_writeln("\nPsychology seeding of $site finished. Every new account has the password you gave.");
foreach ($groups as $key => [$label]) {
    cli_writeln("$label: " . implode(', ', array_map(fn($u) => $u->username, $users[$key])));
}
cli_writeln("Site administrator: $siteadmin->username\nManager: $manager->username");
