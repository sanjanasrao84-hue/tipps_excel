<?php
// Adds a new batch of realistic demo data to one site every time it runs:
//   - 10 students and 10 faculty with real-looking names, cities and departments,
//   - 3 courses (2, 3 and 4 sections) picked from a catalogue of real subjects, each holding one of every activity
//     and resource offered in "Add an activity or resource", named and filled for its topic,
//   - content inside them: announcements, forum discussions and replies, book chapters, glossary terms, quiz questions,
//     assignment submissions and grades, calendar events,
//   - every student in exactly two of the three courses (student n in courses n % 3 and (n + 1) % 3),
//   - subscription plans with different roles, subscribers who paid for them (core payments, lmspay orders,
//     lmssub orders), plus a pending and a failed payment attempt,
//   - faculty role requests (approved for the faculty, pending for two new applicants), a cohort, private messages
//     and starred courses.
// The data is the same on every machine: names, courses, prices and payment details come from a fixed random seed,
// so every developer who runs `php seed.php --reset` gets the same users (same usernames), courses and plans.
// Dates are relative to the day it runs (due dates in the coming weeks, payments in the past weeks).
// Without --reset each run adds a further batch next to the old one. Remove everything with cleanup.php.
// The admin joins the new courses (as teacher by default, --adminrole), gets them starred and receives two messages, so
// the admin login shows the demo data too. The admin account itself is never changed: the script checks it before and
// after, and reports any difference.
//
//   php seed.php --reset                  wipe the site with cleanup.php, then seed: the shared team data set
//   php seed.php                          main site (TENANT=<slug> for a tenant)
//   php seed.php --password=Secret#123    password of the new accounts (default Admin@123)
//   php seed.php --adminrole=student      admin joins the courses as student (teacher by default, none to skip)
//   php seed.php --teacherroles=practitioner,psychologist --category="Psychology"
//                                         role-based set: 10 students plus 10 people per role, each person in two
//                                         of the three courses (person n in courses n % 3 and (n + 1) % 3) with
//                                         their own role, the courses in one category, and three plans (one per
//                                         course), each giving
//                                         Student, Practitioner and Psychologist together
//   php seed.php --teacherroles=practitioner,psychiatrist --category="Clinical Psychiatry,Counselling" --plantypes
//                                         the same people, the first two courses in the first category and the third
//                                         in the second, and three plans of the three kinds instead: Single course
//                                         (the third course), Bundle (the first two) and All access (every course),
//                                         each giving a pair of roles (--planroles, default
//                                         student+practitioner,student+psychiatrist,practitioner+psychiatrist)
//   php seed.php --teacherroles=practitioner,psychologist --studentroles=pg --people=5 --siteaccounts
//                                         5 students, 5 Practitioners, 5 Psychologists and 5 PGs (a course role like
//                                         Student, created if missing), plus one more site admin and one Manager
//   php tenants.php each seed.php         every site

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/calendar/lib.php');
require_once($CFG->dirroot . '/message/lib.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');

[$options, $unrecognised] = cli_get_params(
    ['password' => 'Admin@123', 'reset' => false, 'seed' => 20261203, 'adminrole' => 'teacher', 'courses' => '',
        'teacherroles' => '', 'category' => '', 'plantypes' => false, 'planroles' => '', 'videodir' => '',
        'people' => 10, 'studentroles' => '', 'siteaccounts' => false, 'help' => false],
    ['h' => 'help']
);
if ($unrecognised) {
    cli_error('Unknown option: ' . implode(', ', $unrecognised));
}
if ($options['help']) {
    echo "Adds 10 students, 10 faculty, 3 courses with content, subscription plans, subscribers and payments.\n" .
        "Every student has access to two of the three courses: a subscription, plus direct enrolment for the course\n" .
        "  their plan does not cover.\n" .
        "Usage: php seed.php [--reset] [--password=<password>] [--seed=<number>] [--adminrole=teacher|student|none]\n" .
        "       (TENANT=<slug> for a tenant)\n" .
        "--reset wipes the site first (cleanup.php), so every developer ends up with the same data.\n" .
        "--courses=PSY101,PSY210,PSY180: the three catalogue courses to create, by code (default: the next three\n" .
        "  not on the site yet). Gives each tenant its own subjects (seedtenants.php).\n" .
        "--adminrole: how the admin joins the new courses (default teacher), so the admin login shows the data too.\n" .
        "--teacherroles=practitioner,psychologist: instead of 10 faculty, 10 people for each of these course roles;\n" .
        "  each student and staff member is in two of the three courses, and the three plans (one per course)\n" .
        "  each give Student plus these roles together.\n" .
        "--category=<name>: put the three courses in this one category (default: the catalogue's categories).\n" .
        "  Two names, comma separated: the first two courses in the first, the third in the second.\n" .
        "--plantypes (with --teacherroles): three plans of the three kinds instead of one per course: Single course\n" .
        "  (the third course), Bundle (the first two) and All access (every course).\n" .
        "--planroles=student+practitioner,student+psychiatrist,practitioner+psychiatrist: the roles each of those\n" .
        "  plans gives, in that order (Single, Bundle, All access); 'student' or roles of --teacherroles.\n" .
        "  Default: Student with the first role, Student with the second, and the two roles together.\n" .
        "--people=<3-10>: how many students, and how many people for each staff or learner role (default 10).\n" .
        "--studentroles=pg: learner course roles besides Student, with --people people each, enrolled like the\n" .
        "  students (person n in courses n % 3 and (n + 1) % 3). A missing role is created with Student's permissions\n" .
        "  (pg: \"PG (Postgraduate)\").\n" .
        "--siteaccounts: one more site administrator and one Manager (system role), with real-looking names.\n" .
        "  cleanup.php and unseed.php remove that administrator too (user ID number seed-siteadmin).\n" .
        "--videodir=<folder>: the lecture videos (.mp4, .webm, .m4v, .ogv) uploaded to every section, taken in turn\n" .
        "  (default samples/videos; without any, a short sample clip).\n";
    exit(0);
}

$adminrolename = (string) $options['adminrole'];
if (!in_array($adminrolename, ['teacher', 'student', 'none'], true)) {
    cli_error('--adminrole must be teacher, student or none');
}
$teacherroles = array_values(array_filter(array_map('trim', explode(',', strtolower((string) $options['teacherroles'])))));
// --studentroles: learner course roles besides Student (created like Student when missing), --people people each.
$studentroles = array_values(array_filter(array_map('trim', explode(',', strtolower((string) $options['studentroles'])))));
foreach ($studentroles as $shortname) {
    if (!preg_match('/^[a-z][a-z0-9_]*$/', $shortname) || $shortname === 'student' || in_array($shortname, $teacherroles, true)) {
        cli_error("--studentroles: '$shortname' is not a valid new learner role short name");
    }
}
// --people: students, and people per staff or learner role (the payment and course content steps need 3 to 10).
$people = (int) $options['people'];
if ($people < 3 || $people > 10) {
    cli_error('--people must be between 3 and 10');
}
// --category: one name for all three courses, or two: courses 1 and 2 in the first, course 3 in the second.
$categorynames = array_values(array_filter(array_map('trim', explode(',', (string) $options['category'])), 'strlen'));
if (count($categorynames) > 2) {
    cli_error('--category takes one or two category names');
}
// --plantypes: Single course, Bundle and All access plans, each giving a combination of roles (--planroles).
$plantypes = (bool) $options['plantypes'];
$planroles = [];
if ($plantypes) {
    if (count($teacherroles) < 2) {
        cli_error('--plantypes needs --teacherroles with two roles, e.g. --teacherroles=practitioner,psychiatrist');
    }
    $planroles = $options['planroles'] !== ''
        ? array_map(fn($combo) => array_values(array_filter(array_map('trim', explode('+', strtolower($combo))), 'strlen')),
            explode(',', (string) $options['planroles']))
        : [['student', $teacherroles[0]], ['student', $teacherroles[1]], [$teacherroles[0], $teacherroles[1]]];
    if (count($planroles) !== 3) {
        cli_error('--planroles needs three combinations (Single, Bundle, All access), comma separated');
    }
    foreach (array_merge(...$planroles) as $shortname) {
        if ($shortname !== 'student' && !in_array($shortname, $teacherroles, true)) {
            cli_error("--planroles: '$shortname' is neither student nor one of --teacherroles");
        }
    }
}

$site = getenv('TENANT') ?: '(main site)';

// Lecture videos: one per course section, taken in turn from --videodir (default samples/videos). Without any there,
// Moodle's short sample clip, so the players still work.
$videodir = $options['videodir'] !== '' ? (string) $options['videodir'] : __DIR__ . '/samples/videos';
$videofiles = is_dir($videodir) ? array_values(array_filter(glob($videodir . '/*') ?: [],
    fn($file) => is_file($file) && preg_match('/\.(mp4|webm|m4v|ogv)$/i', $file))) : [];
sort($videofiles);
$videosample = !$videofiles;
if ($videosample) {
    $videofiles = [$CFG->dirroot . '/lib/editor/tiny/tests/behat/fixtures/moodle-logo.mp4'];
}

// Start from an empty site, so the result is the same on every machine.
if ($options['reset']) {
    cli_writeln("Resetting $site with cleanup.php first");
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/cleanup.php') . ' --yes', $rc);
    if ($rc !== 0) {
        cli_error('Seeding stopped: cleanup.php failed, nothing was seeded.');
    }
}

// Fixed seed: array_rand, mt_rand, str_shuffle and the data generator all draw from it, so the data repeats exactly.
mt_srand((int) $options['seed']);

/** A payment reference such as K7Q2M9XWD, from the fixed seed. */
function seed_reference(): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $ref = '';
    for ($i = 0; $i < 9; $i++) {
        $ref .= $chars[mt_rand(0, strlen($chars) - 1)];
    }
    return $ref;
}

set_exception_handler(function (\Throwable $e) use ($site) {
    fwrite(STDERR, "Seeding of $site FAILED: " . $e->getMessage() . "\n");
    exit(1);
});

\core\session\manager::set_user(get_admin());
core_php_time_limit::raise();
raise_memory_limit(MEMORY_HUGE);

$password = $options['password'];
$gen = \core\test\phpunit\phpunit_util::get_data_generator();
$admin = get_admin();
// Snapshot of every site admin account, compared at the end: the seed must leave them exactly as they were.
$adminfields = 'id, username, password, email, firstname, lastname, auth, suspended, deleted, confirmed, city, country';
$adminsbefore = $DB->get_records_list('user', 'id', explode(',', $CFG->siteadmins), '', $adminfields);
$now = time();
$problems = [];

/** Runs one step; a failure is reported and the run goes on. */
$step = function (string $label, callable $fn) use (&$problems) {
    try {
        $result = $fn();
        cli_writeln("  OK    $label" . (is_string($result) && $result !== '' ? ": $result" : ''));
        return $result;
    } catch (\Throwable $e) {
        $problems[] = "$label: " . $e->getMessage();
        cli_writeln("  SKIP  $label: " . $e->getMessage());
        return null;
    }
};

cli_writeln("Seeding of $site started ({$CFG->wwwroot})");

// ---------------------------------------------------------------------------------------------------------------
// Data pools.
// ---------------------------------------------------------------------------------------------------------------

$firstnames = ['Aarav', 'Ananya', 'Vihaan', 'Diya', 'Arjun', 'Isha', 'Kabir', 'Meera', 'Rohan', 'Saanvi', 'Aditya',
    'Priya', 'Karthik', 'Nisha', 'Siddharth', 'Kavya', 'Rahul', 'Pooja', 'Vikram', 'Sneha', 'Aryan', 'Lakshmi',
    'Nikhil', 'Divya', 'Harsh', 'Shreya', 'Manish', 'Neha', 'Varun', 'Aishwarya', 'Rajesh', 'Swati', 'Deepak',
    'Anjali', 'Suresh', 'Tanvi', 'Amit', 'Riya', 'Pranav', 'Bhavna'];
$lastnames = ['Sharma', 'Iyer', 'Reddy', 'Patel', 'Nair', 'Gupta', 'Rao', 'Menon', 'Kulkarni', 'Singh', 'Das',
    'Mehta', 'Joshi', 'Pillai', 'Chatterjee', 'Bhat', 'Verma', 'Shetty', 'Desai', 'Kapoor', 'Naidu', 'Banerjee',
    'Hegde', 'Agarwal', 'Krishnan', 'Mishra', 'Saxena', 'Chopra', 'Shenoy', 'Gowda'];
$cities = ['Bengaluru', 'Mumbai', 'Chennai', 'Hyderabad', 'Pune', 'New Delhi', 'Kolkata', 'Mysuru', 'Kochi',
    'Ahmedabad', 'Jaipur', 'Mangaluru'];
$departments = ['Psychology', 'Health Sciences', 'Commerce', 'Computer Science', 'Management', 'English'];

// Course catalogue: [full name, code, category, summary, link, [section => [title, terms]]].
$catalogue = [
    ['Foundations of Clinical Psychology', 'PSY101', 'Psychology',
        'An introduction to how clinical psychologists understand, assess and treat mental health conditions.',
        'https://www.who.int/health-topics/mental-health',
        [['Introduction to Clinical Psychology', ['Psychopathology', 'Case formulation']],
         ['Psychological Assessment', ['Mental status examination', 'Psychometric test']],
         ['Common Mental Health Disorders', ['Generalised anxiety disorder', 'Major depressive disorder']],
         ['Evidence-Based Therapies', ['Cognitive behavioural therapy', 'Psychoeducation']]]],
    ['Stress Management for Healthcare Professionals', 'HLT201', 'Health and Wellness',
        'Practical tools for nurses, doctors and caregivers to recognise stress early and stay well at work.',
        'https://www.who.int/news-room/questions-and-answers/item/stress',
        [['Understanding Stress', ['Stressor', 'Fight-or-flight response']],
         ['Recognising Burnout', ['Burnout', 'Compassion fatigue']],
         ['Coping Techniques', ['Diaphragmatic breathing', 'Progressive muscle relaxation']],
         ['Building Resilience', ['Resilience', 'Self-care plan']]]],
    ['Data Analysis with Excel', 'XLS110', 'Business and Technology',
        'From clean data to clear dashboards: formulas, PivotTables and charts for everyday analysis.',
        'https://support.microsoft.com/excel',
        [['Excel Essentials', ['Workbook', 'Cell reference']],
         ['Formulas and Functions', ['XLOOKUP', 'Absolute reference']],
         ['PivotTables and Charts', ['PivotTable', 'Slicer']],
         ['Dashboards and Reporting', ['Dashboard', 'Conditional formatting']]]],
    ['Business Communication Skills', 'COM120', 'Business and Technology',
        'Write, present and negotiate with confidence in a professional setting.',
        'https://www.coursera.org/articles/communication-skills',
        [['Principles of Communication', ['Active listening', 'Non-verbal communication']],
         ['Writing Professional Emails', ['Subject line', 'Call to action']],
         ['Presenting with Impact', ['Storyboarding', 'Audience analysis']],
         ['Negotiation and Feedback', ['BATNA', 'Constructive feedback']]]],
    ['Digital Marketing Fundamentals', 'MKT130', 'Business and Technology',
        'Plan, run and measure campaigns across search, social media and email.',
        'https://developers.google.com/search/docs/fundamentals/seo-starter-guide',
        [['Marketing in a Digital World', ['Customer journey', 'Buyer persona']],
         ['Search Engine Optimisation', ['Keyword research', 'Backlink']],
         ['Social Media Marketing', ['Engagement rate', 'Content calendar']],
         ['Analytics and Campaigns', ['Conversion rate', 'A/B testing']]]],
    ['Introduction to Python Programming', 'CS140', 'Business and Technology',
        'Learn to write clear Python programs, from variables to working with real data files.',
        'https://docs.python.org/3/tutorial/',
        [['Getting Started with Python', ['Interpreter', 'Variable']],
         ['Control Flow', ['Loop', 'Conditional statement']],
         ['Functions and Modules', ['Function', 'Module']],
         ['Working with Data', ['List comprehension', 'CSV file']]]],
    ['Child and Adolescent Mental Health', 'PSY210', 'Psychology',
        'How mental health shows up in children and teenagers, and how families and schools can help.',
        'https://www.unicef.org/mental-health',
        [['Developmental Milestones', ['Attachment', 'Developmental delay']],
         ['Anxiety and Mood in Young People', ['Separation anxiety', 'Adolescent depression']],
         ['ADHD and Learning Difficulties', ['ADHD', 'Dyslexia']],
         ['Working with Families', ['Family therapy', 'Parent training']]]],
    ['Financial Accounting Basics', 'ACC150', 'Business and Technology',
        'Record transactions, prepare a trial balance and read financial statements.',
        'https://www.icai.org',
        [['Accounting Concepts', ['Accrual basis', 'Going concern']],
         ['Journal and Ledger', ['Double entry', 'Ledger account']],
         ['Trial Balance', ['Trial balance', 'Suspense account']],
         ['Financial Statements', ['Balance sheet', 'Profit and loss statement']]]],
    ['Nutrition and Wellness', 'HLT160', 'Health and Wellness',
        'The science of a balanced diet and the everyday habits that keep you healthy.',
        'https://www.who.int/news-room/fact-sheets/detail/healthy-diet',
        [['Macronutrients', ['Protein', 'Complex carbohydrate']],
         ['Micronutrients', ['Iron deficiency', 'Vitamin D']],
         ['Planning a Balanced Diet', ['Portion size', 'Glycaemic index']],
         ['Lifestyle and Wellness', ['Sleep hygiene', 'Physical activity']]]],
    ['Project Management Essentials', 'PM170', 'Business and Technology',
        'Plan, schedule and deliver projects on time, with the tools project managers use daily.',
        'https://www.pmi.org/about/learn-about-pmi/what-is-project-management',
        [['The Project Life Cycle', ['Project charter', 'Stakeholder']],
         ['Planning and Scheduling', ['Work breakdown structure', 'Gantt chart']],
         ['Risk and Quality', ['Risk register', 'Quality assurance']],
         ['Closing a Project', ['Lessons learned', 'Project handover']]]],
    ['Counselling Skills for Beginners', 'PSY180', 'Psychology',
        'The core skills of a helping conversation: listening, reflecting and keeping safe boundaries.',
        'https://www.bacp.co.uk/about-therapy/what-is-counselling/',
        [['Core Counselling Skills', ['Empathy', 'Unconditional positive regard']],
         ['Active Listening', ['Paraphrasing', 'Reflection of feeling']],
         ['The Counselling Process', ['Contracting', 'Therapeutic alliance']],
         ['Ethics and Boundaries', ['Confidentiality', 'Dual relationship']]]],
    ['Spoken English for Professionals', 'ENG190', 'Languages',
        'Speak clearly and confidently at work, in meetings and in interviews.',
        'https://learnenglish.britishcouncil.org',
        [['Pronunciation and Clarity', ['Word stress', 'Intonation']],
         ['Everyday Conversations', ['Small talk', 'Phrasal verb']],
         ['English in the Workplace', ['Meeting etiquette', 'Formal register']],
         ['Interviews and Group Discussions', ['STAR method', 'Group discussion']]]],
];

$methods = [
    ['upi', 'Google Pay'], ['upi', 'PhonePe'], ['upi', 'Paytm'], ['card', 'Visa ending 4417'],
    ['card', 'Mastercard ending 9021'], ['netbanking', 'HDFC Bank'], ['netbanking', 'State Bank of India'],
    ['wallet', 'Amazon Pay'],
];

// ---------------------------------------------------------------------------------------------------------------
// Helpers.
// ---------------------------------------------------------------------------------------------------------------

$roleid = function (string $archetype): int {
    global $DB;
    $id = $DB->get_field_sql('SELECT MIN(id) FROM {role} WHERE archetype = ?', [$archetype]);
    if (!$id) {
        throw new moodle_exception('generalexceptionmessage', 'error', '', "No role with archetype '$archetype'");
    }
    return (int) $id;
};
$studentrole = $roleid('student');
$teacherrole = $roleid('editingteacher');
$noneditingrole = $roleid('teacher');
$adminrole = $adminrolename === 'student' ? $studentrole : $teacherrole;

// --teacherroles: the course roles the staff get (short names), e.g. Practitioner and Psychologist of
// local_rolerequest, which are created here if this site does not have them yet.
$teacherroleids = [];
if ($teacherroles) {
    if (class_exists('\local_rolerequest\teacher_roles')) {
        \local_rolerequest\teacher_roles::ensure();
    }
    foreach ($teacherroles as $shortname) {
        $id = $DB->get_field('role', 'id', ['shortname' => $shortname]);
        if (!$id) {
            cli_error("Seeding stopped: there is no role '$shortname' (run admin/cli/upgrade.php first).");
        }
        $teacherroleids[$shortname] = (int) $id;
    }
}
// --studentroles: each learner role, created with Student's permissions, context levels and who may assign it
// when the site does not have it yet (kept by cleanup.php, like the other roles).
$studentroleids = [];
$learnerrolenames = ['pg' => 'PG (Postgraduate)'];
foreach ($studentroles as $shortname) {
    $id = (int) $DB->get_field('role', 'id', ['shortname' => $shortname]);
    if (!$id) {
        $id = create_role($learnerrolenames[$shortname] ?? ucfirst($shortname), $shortname,
            'A learner role with the same permissions as Student.', 'student');
        reset_role_capabilities($id);
        set_role_contextlevels($id, get_default_contextlevels('student'));
        foreach (['manager', 'editingteacher', 'teacher'] as $archetype) {
            foreach ($DB->get_fieldset_select('role', 'id', 'archetype = ?', [$archetype]) as $fromid) {
                core_role_set_assign_allowed((int) $fromid, $id);
                core_role_set_view_allowed((int) $fromid, $id);
            }
        }
        cli_writeln("Role created: " . ($learnerrolenames[$shortname] ?? ucfirst($shortname)) . " ($shortname), like Student");
    }
    $studentroleids[$shortname] = $id;
}
$rolenames = role_get_names(context_system::instance(), ROLENAME_ALIAS, true);

// Deadlines: with --teacherroles inside the coming week, so they show as deadlines under Latest updates.
$assigndue = $now + ($teacherroles ? 5 : 14) * DAYSECS;
$quizclose = $now + ($teacherroles ? 6 : 21) * DAYSECS;
// With --teacherroles the quizzes opened two days ago, so "Quiz opened" shows under Latest updates too.
$quizopen = $teacherroles ? $now - 2 * DAYSECS : 0;

/** A new person with a name not used yet on this site. */
$usednames = [];
$makeperson = function (string $department = '') use ($gen, $password, $firstnames, $lastnames, $cities, $departments,
        &$usednames) {
    global $DB, $CFG;
    for ($try = 0; $try < 200; $try++) {
        $first = $firstnames[array_rand($firstnames)];
        $last = $lastnames[array_rand($lastnames)];
        $key = "$first $last";
        if (!isset($usednames[$key]) && !$DB->record_exists('user', ['firstname' => $first, 'lastname' => $last,
                'deleted' => 0])) {
            break;
        }
    }
    $usednames[$key] = true;
    $base = core_text::strtolower(clean_param("$first.$last", PARAM_USERNAME));
    $username = $base;
    for ($n = 2; $DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]); $n++) {
        $username = $base . $n;
    }
    return $gen->create_user([
        'username' => $username,
        'password' => $password,
        'firstname' => $first,
        'lastname' => $last,
        'email' => "$username@example.com",
        'city' => $cities[array_rand($cities)],
        'country' => 'IN',
        'institution' => 'TIPPS Excel Academy',
        'department' => $department ?: $departments[array_rand($departments)],
        'phone2' => '9' . mt_rand(100000000, 999999999),
        'auth' => 'manual',
    ]);
};

$para = fn(string ...$texts) => implode('', array_map(fn($t) => html_writer::tag('p', $t), $texts));

/**
 * Logs a new forum discussion (when $post is null) or reply as its author, like posting it on the site does.
 * The forum generator stores posts without these events; the "Latest updates" block reads them from the log.
 */
$logforum = function (stdClass $forum, stdClass $discussion, int $userid, ?stdClass $post = null): void {
    $cm = get_coursemodule_from_instance('forum', $forum->id, $forum->course, false, MUST_EXIST);
    $data = ['context' => context_module::instance($cm->id), 'userid' => $userid,
        'other' => ['forumid' => $forum->id, 'forumtype' => $forum->type]];
    if ($post) {
        $data['other']['discussionid'] = $discussion->id;
        \mod_forum\event\post_created::create($data + ['objectid' => $post->id])->trigger();
    } else {
        \mod_forum\event\discussion_created::create($data + ['objectid' => $discussion->id])->trigger();
    }
};

// ---------------------------------------------------------------------------------------------------------------
// People.
// ---------------------------------------------------------------------------------------------------------------

cli_writeln('People');
$students = [];
for ($n = 1; $n <= $people; $n++) {
    $students[] = $makeperson();
}
cli_writeln("  OK    $people students: " . implode(', ', array_map(fn($u) => fullname($u) . " ($u->username)", $students)));

// Staff: 10 faculty, or with --teacherroles 10 people for each of those roles ($staff: role short name => people).
$faculty = [];
$staff = [];
foreach ($teacherroles ?: ['faculty'] as $rolekey) {
    $label = $teacherroles ? $rolenames[$teacherroleids[$rolekey]] : 'faculty';
    for ($n = 1; $n <= $people; $n++) {
        $staff[$rolekey][] = $faculty[] = $makeperson($teacherroles ? $label : '');
    }
    cli_writeln("  OK    $people $label: " . implode(', ',
        array_map(fn($u) => fullname($u) . " ($u->username)", $staff[$rolekey])));
}

// --studentroles: the learners of each of those roles (enrolled after the students, below).
$learners = [];
foreach ($studentroles as $shortname) {
    $label = $rolenames[$studentroleids[$shortname]];
    for ($n = 1; $n <= $people; $n++) {
        $learners[$shortname][] = $makeperson($label);
    }
    cli_writeln("  OK    $people $label: " . implode(', ',
        array_map(fn($u) => fullname($u) . " ($u->username)", $learners[$shortname])));
}

// --siteaccounts: one more site administrator (marked with the ID number seed-siteadmin, so cleanup.php and
// unseed.php remove it although it is an admin) and one Manager in the system context.
$siteaccounts = [];
if ($options['siteaccounts']) {
    $siteaccounts['admin'] = $makeperson('Administration');
    $DB->set_field('user', 'idnumber', 'seed-siteadmin', ['id' => $siteaccounts['admin']->id]);
    set_config('siteadmins', $CFG->siteadmins . ',' . $siteaccounts['admin']->id);
    $siteaccounts['manager'] = $makeperson('Management');
    role_assign($roleid('manager'), $siteaccounts['manager']->id, context_system::instance()->id);
    cli_writeln('  OK    Site administrator: ' . fullname($siteaccounts['admin']) . " ({$siteaccounts['admin']->username}), " .
        'Manager: ' . fullname($siteaccounts['manager']) . " ({$siteaccounts['manager']->username})");
}

// Faculty role: through the role request flow when local_rolerequest is installed, otherwise assigned directly.
// With --teacherroles the staff teach through their course roles instead.
if (!$teacherroles) {
$step('Faculty role requests approved', function () use ($faculty, $admin, $roleid) {
    $approved = 0;
    foreach ($faculty as $user) {
        if (class_exists('\local_rolerequest\manager')) {
            $requestid = \local_rolerequest\manager::create_request($user->id, 'faculty');
            try {
                \local_rolerequest\manager::approve($requestid, $admin->id);
                $approved++;
                continue;
            } catch (\moodle_exception $e) {
                // No role mapped to Faculty: fall back to Course creator below.
            }
        }
        role_assign($roleid('coursecreator'), $user->id, context_system::instance()->id);
    }
    return $approved ? "$approved via role requests" : 'assigned Course creator directly';
});

$step('Pending role requests from two new applicants', function () use ($makeperson) {
    if (!class_exists('\local_rolerequest\manager')) {
        throw new moodle_exception('generalexceptionmessage', 'error', '', 'local_rolerequest is not installed');
    }
    $a = $makeperson();
    $b = $makeperson('Management');
    \local_rolerequest\manager::create_request($a->id, 'faculty');
    \local_rolerequest\manager::create_request($b->id, 'admin');
    return fullname($a) . ' (Faculty), ' . fullname($b) . ' (Admin)';
});
}

// ---------------------------------------------------------------------------------------------------------------
// Courses.
// ---------------------------------------------------------------------------------------------------------------

cli_writeln('Courses');
// The next three catalogue courses not on the site yet; once all exist, new intakes of the least used ones.
$candidates = [];
foreach ($catalogue as $i => $entry) {
    $count = $DB->count_records_select('course', $DB->sql_like('fullname', ':name'),
        ['name' => $DB->sql_like_escape($entry[0]) . '%']);
    $candidates[] = [$count, $i];
}
sort($candidates);
$picked = array_map(fn($c) => $catalogue[$c[1]], array_slice($candidates, 0, 3));
// --courses: these three catalogue courses instead, by code.
if ($options['courses'] !== '') {
    $codes = array_values(array_filter(array_map('trim', explode(',', strtoupper((string) $options['courses'])))));
    $bycode = array_column($catalogue, null, 1);
    $unknown = array_diff($codes, array_keys($bycode));
    if (count($codes) !== 3 || $unknown) {
        cli_error('--courses needs exactly three catalogue codes, from: ' . implode(', ', array_keys($bycode)) .
            ($unknown ? ' (unknown: ' . implode(', ', $unknown) . ')' : ''));
    }
    $picked = array_map(fn($code) => $bycode[$code], $codes);
}

$intake = userdate($now, '%B %Y');
$courses = [];
foreach ([2, 3, 4] as $i => $numsections) {
    [$fullname, $code, $categoryname, $summary, $link, $sections] = $picked[$i];
    if ($categorynames) {
        $categoryname = $categorynames[min($i === 2 ? 1 : 0, count($categorynames) - 1)];
    }
    $category = $DB->get_record('course_categories', ['name' => $categoryname, 'parent' => 0]);
    if (!$category) {
        $category = $gen->create_category(['name' => $categoryname]);
    }
    if ($DB->record_exists('course', ['fullname' => $fullname])) {
        $fullname .= " ($intake intake)";
    }
    $shortname = $code . '-' . userdate($now, '%Y%m');
    for ($n = 2; $DB->record_exists('course', ['shortname' => $shortname]); $n++) {
        $shortname = $code . '-' . userdate($now, '%Y%m') . "-$n";
    }
    $course = $gen->create_course([
        'fullname' => $fullname,
        'shortname' => $shortname,
        'category' => $category->id,
        'format' => 'topics',
        'numsections' => $numsections,
        'summary' => $para($summary),
        'summaryformat' => FORMAT_HTML,
        'startdate' => usergetmidnight($now),
        'enddate' => usergetmidnight($now) + 120 * DAYSECS,
        'enablecompletion' => 1,
    ], ['createsections' => true]);
    foreach (array_slice($sections, 0, $numsections) as $s => [$title, $terms]) {
        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $s + 1]);
        course_update_section($course, $section, ['name' => $title,
            'summary' => $para("In this section we look at " . core_text::strtolower($title) .
                ". Work through the reading first, then try the activities.")]);
    }
    // Lead teacher (adds the activities and posts the announcements), and with --teacherroles a second staff member
    // of the next role who also answers in the forum.
    $lead = $teacherroles ? $staff[$teacherroles[0]][$i] : $faculty[[0, 4, 7][$i]];
    $second = isset($teacherroles[1]) ? $staff[$teacherroles[1]][$i] : null;
    $courses[] = (object) ['course' => $course, 'sections' => array_slice($sections, 0, $numsections),
        'link' => $link, 'summary' => $summary, 'cms' => [], 'teacher' => $lead, 'second' => $second];
    cli_writeln("  OK    $fullname ($shortname), $numsections sections, category $categoryname");
}

// Every module offered in the activity chooser: enabled and displayable on the course page.
$modules = [];
foreach ($DB->get_records('modules', ['visible' => 1], 'name') as $module) {
    if (plugin_supports('mod', $module->name, FEATURE_CAN_DISPLAY, true)
            && file_exists("$CFG->dirroot/mod/$module->name/lib.php")) {
        $modules[] = $module->name;
    }
}
// Left out: they show nothing without an outside service (an LTI tool provider, a BigBlueButton server, a Zoom
// account with API keys), so clicking them would open an empty or broken page.
$modules = array_values(array_diff($modules, ['lti', 'bigbluebuttonbn', 'zoom']));
cli_writeln('Activities (' . implode(', ', $modules) . ')');

/**
 * Files in a new draft area of the current user (for the activities that hold files), name => content.
 */
$draft = function (array $files): int {
    global $USER;
    $itemid = file_get_unused_draft_itemid();
    $context = context_user::instance($USER->id);
    foreach ($files as $name => $content) {
        get_file_storage()->create_file_from_string(['component' => 'user', 'filearea' => 'draft',
            'contextid' => $context->id, 'itemid' => $itemid, 'filepath' => '/', 'filename' => $name], $content);
    }
    return $itemid;
};
/** A small HTML document, for files. */
$htmldoc = fn(string $title, string $body) => "<!DOCTYPE html><html><head><meta charset=\"utf-8\"><title>" . s($title) .
    "</title><style>body{font-family:sans-serif;max-width:46rem;margin:2rem auto;line-height:1.6;color:#1e1b4b}" .
    "h1{color:#3730a3}</style></head><body><h1>" . s($title) . "</h1>$body</body></html>";

// Name and settings of each activity type, from the section it sits in.
$activity = function (string $modname, string $topic, stdClass $c) use ($para, $now, $assigndue, $quizclose, $quizopen, $draft,
        $htmldoc): array {
    $lc = core_text::strtolower($topic);
    $intro = fn(string $text) => ['intro' => $para($text), 'introformat' => FORMAT_HTML];
    return match ($modname) {
        'assign' => ['name' => "Assignment: $topic case study", 'duedate' => $assigndue,
            'allowsubmissionsfromdate' => $now, 'grade' => 100, 'assignsubmission_onlinetext_enabled' => 1]
            + $intro("Write 500 to 800 words applying what you learned about $lc to a real situation you have seen."),
        'quiz' => ['name' => "Quiz: $topic", 'timeopen' => $quizopen, 'timeclose' => $quizclose, 'grade' => 10]
            + $intro("Ten minutes, one attempt. Check your understanding of $lc."),
        'page' => ['name' => "Reading: $topic",
            'content' => $para("$topic is one of the building blocks of this course. Read this page before the live session.",
                "Make notes on the key ideas and bring one question to class. The glossary explains the terms in bold.")]
            + $intro("Core reading for $lc."),
        'url' => ['name' => "Further reading: $topic", 'externalurl' => $c->link] + $intro("A trusted external resource on $lc."),
        'forum' => ['name' => "Discussion: $topic", 'type' => 'general']
            + $intro("Share an example from your own experience of $lc and reply to at least two classmates."),
        'book' => ['name' => "Handbook: $topic"] + $intro("A short handbook on $lc, chapter by chapter."),
        'glossary' => ['name' => "Key terms: $topic"] + $intro("The vocabulary of $lc."),
        'label' => ['name' => "Note: $topic",
            'intro' => $para("<strong>Before you start:</strong> set aside about two hours for this section on $lc."),
            'introformat' => FORMAT_HTML],
        'choice' => ['name' => "Poll: How confident are you with $lc?",
            'option' => ['Very confident', 'Somewhat confident', 'Not yet confident']] + $intro('Answer honestly, it is anonymous to your classmates.'),
        'feedback' => ['name' => "Feedback: $topic session"] + $intro("Tell us how the $lc session went for you."),
        'lesson' => ['name' => "Lesson: $topic step by step"] + $intro("A guided lesson on $lc."),
        'wiki' => ['name' => "Class wiki: $topic", 'firstpagetitle' => $topic] + $intro("Build shared notes on $lc together."),
        'workshop' => ['name' => "Peer review: $topic",
            'instructauthorseditor' => ['format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid(),
                'text' => $para("Write 300 to 500 words on how you would apply $lc with a real client or colleague.",
                    'Describe the situation, what you would do, and what you would watch for.')],
            'instructreviewerseditor' => ['format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid(),
                'text' => $para('Read the piece carefully. Note one clear strength and one concrete suggestion.',
                    'Be specific and kind: the author should know exactly what to keep and what to change.')]]
            + $intro("Submit a short piece on $lc and review two classmates' work."),
        'data' => ['name' => "Resource bank: $topic"] + $intro("Add useful articles and videos on $lc."),
        'folder' => ['name' => "Slides and handouts: $topic",
            'files' => $draft([
                "01 Slides - $topic.html" => $htmldoc("Slides: $topic", $para("Slide 1: What $lc means in practice.",
                    "Slide 2: The three key ideas, with one example each.", "Slide 3: Common mistakes and how to avoid them.",
                    'Slide 4: A short case to discuss in pairs.', 'Slide 5: Summary and what to read next.')),
                "02 Handout - $topic.html" => $htmldoc("Handout: $topic", $para("Keep this handout next to you during the session on $lc.",
                    'Key points: define the term in your own words, give one example from your work, and list one question you still have.')),
                "03 Checklist - $topic.txt" => "Checklist: $topic\n\n[ ] Read the core reading\n[ ] Watch the live class or recording\n" .
                    "[ ] Post in the discussion forum\n[ ] Try the quiz\n[ ] Submit the assignment\n",
            ])] + $intro("Slides and handouts from the $lc session."),
        'resource' => ['name' => "Lecture notes: $topic",
            'files' => $draft(["Lecture notes - $topic.html" => $htmldoc("Lecture notes: $topic", $para(
                "These notes summarise the lecture on $lc. Read them before the live class and bring your questions.",
                "<strong>1. Key idea.</strong> $topic gives you a shared language to describe what you see and to plan what to do next.",
                '<strong>2. In practice.</strong> Start small, write down what you observe, and check your thinking with a colleague.',
                '<strong>3. Watch out for.</strong> Jumping to conclusions before you have gathered enough information.',
                '<strong>Summary.</strong> Observe, describe, plan, review. Use the glossary for the terms in bold.'))])]
            + $intro("Printable notes on $lc."),
        'h5pactivity' => ['name' => "Interactive exercise: $topic",
            'packagefilepath' => 'h5p/tests/fixtures/multiple-choice-2-6.h5p']
            + $intro("Practise $lc with an interactive exercise."),
        'scorm' => ['name' => "Interactive module: $topic"] + $intro("A self-paced interactive module on $lc."),
        'imscp' => ['name' => "Content package: $topic"] + $intro("Packaged learning content on $lc."),

        'lti' => ['name' => "External tool: $topic"] + $intro("Opens an external learning tool."),
        'customcert' => ['name' => "Certificate of completion"] + $intro("Download your certificate when you finish the course."),
        'scheduler' => ['name' => "Book a mentoring slot"] + $intro("Book a 15-minute one-to-one with your tutor."),
        'zoom' => ['name' => "Live class: $topic", 'start_time' => $now + 3 * DAYSECS, 'duration' => 3600]
            + $intro("Weekly live class on $lc."),
        'zoomlink' => ['name' => "Live class: $topic", 'joinurl' => 'https://zoom.us/j/' . mt_rand(1000000000, 9999999999),
            'starttime' => $now + 3 * DAYSECS + 10 * HOURSECS, 'duration' => 3600] + $intro("Weekly live class on $lc."),
        'subsection' => ['name' => "Extra practice: $topic"],
        'bigbluebuttonbn' => ['name' => "Virtual classroom: $topic"] + $intro("Online classroom for $lc."),
        default => ['name' => get_string('modulename', "mod_$modname") . ": $topic"] + $intro("Activity on $lc."),
    };
};

foreach ($courses as $c) {
    $added = 0;
    $skipped = [];
    $numsections = count($c->sections);
    foreach ($modules as $i => $modname) {
        $sectionnum = ($i % $numsections) + 1;
        $topic = $c->sections[$sectionnum - 1][0];
        $record = ['course' => $c->course->id, 'section' => $sectionnum, 'visible' => 1] + $activity($modname, $topic, $c);
        $create = function () use ($gen, $modname, $record) {
            global $CFG;
            if (file_exists("$CFG->dirroot/mod/$modname/tests/generator/lib.php")) {
                return $gen->create_module($modname, $record);
            }
            $instance = create_module((object) ($record + ['modulename' => $modname]));
            $instance->cmid = $instance->coursemodule;
            return $instance;
        };
        try {
            // Added by the lead teacher, so the log (and Latest updates) names them; as the admin if that fails.
            $asadmin = in_array($modname, ['resource', 'folder', 'h5pactivity', 'scorm', 'imscp'], true);
            \core\session\manager::set_user($asadmin ? $admin : $c->teacher);
            try {
                $instance = $create();
            } catch (\Throwable $e) {
                \core\session\manager::set_user($admin);
                $instance = $create();
            }
            $c->cms[$modname] = ['instance' => $instance, 'topic' => $topic];
            $added++;
        } catch (\Throwable $e) {
            $skipped[] = $modname;
            $problems[] = "$modname in {$c->course->shortname}: " . $e->getMessage();
        } finally {
            \core\session\manager::set_user($admin);
        }
    }
    cli_writeln("  OK    {$c->course->shortname}: $added activities" . ($skipped ? ', skipped ' . implode(', ', $skipped) : ''));
}

// ---------------------------------------------------------------------------------------------------------------
// Teachers, plans, subscribers and payments.
// ---------------------------------------------------------------------------------------------------------------

cli_writeln('Teaching');
// Course 1: four teachers, course 2: three, course 3: three; the first of each is the lead.
// With --teacherroles every staff member teaches in every course with their role (by subscription or directly),
// enrolled further down, after the plans.
$teaching = $teacherroles ? [[], [], []] : [[0, 1, 2, 3], [4, 5, 6], [7, 8, 9]];
foreach ($courses as $i => $c) {
    if ($teacherroles) {
        continue;
    }
    foreach ($teaching[$i] as $f) {
        $gen->enrol_user($faculty[$f]->id, $c->course->id, $teacherrole);
    }
    $c->teacher = $faculty[$teaching[$i][0]];
    cli_writeln("  OK    {$c->course->shortname}: " . implode(', ', array_map(fn($f) => fullname($faculty[$f]), $teaching[$i])));
}

cli_writeln('Subscription plans and subscribers');
$lmssub = class_exists('\local_lmssub\plan_manager') && class_exists('\local_lmssub\subscription_manager');
$plans = [];
if ($lmssub) {
    $pm = '\local_lmssub\plan_manager';
    $makeplan = function (string $name, string $type, array $roles, array $scope, array $prices, string $desc) use ($pm) {
        return $pm::save_plan((object) array_merge([
            'name' => $name, 'description' => $desc, 'type' => $type, 'active' => 1, 'devicelimit' => 2,
            'gracedays' => 5, 'autorenew' => 0, 'roleids' => $roles, 'prices' => $prices,
        ], $scope));
    };
    [$c1, $c2, $c3] = $courses;
    if ($plantypes) {
        // Three plans, one of each kind, each giving its combination of roles (--planroles). Subscribers get every
        // role of their plan in every course the plan covers.
        $roleidof = fn(string $shortname) => $shortname === 'student' ? $studentrole : $teacherroleids[$shortname];
        $kinds = [
            'single' => ['Single course', $pm::TYPE_COURSE, ['courses' => [$c3->course->id]], $c3->course->fullname,
                [['durationdays' => 30, 'amount' => 999], ['durationdays' => 365, 'amount' => 8999]]],
            'bundle' => ['Bundle', $pm::TYPE_BUNDLE, ['courses' => [$c1->course->id, $c2->course->id]],
                "{$c1->course->fullname} + {$c2->course->fullname}",
                [['durationdays' => 90, 'amount' => 1999], ['durationdays' => 180, 'amount' => 3499]]],
            'all' => ['All access', $pm::TYPE_ALLACCESS, [], 'every course, including new ones as they launch',
                [['durationdays' => 30, 'amount' => 2499], ['durationdays' => 365, 'amount' => 19999]]],
        ];
        $planrolesof = [];
        foreach (array_keys($kinds) as $k => $key) {
            [$kind, $type, $scope, $what, $prices] = $kinds[$key];
            $roles = array_values(array_unique(array_map($roleidof, $planroles[$k])));
            $planrolesof[$key] = $planroles[$k];
            $label = implode(' + ', array_map(fn($id) => $rolenames[$id], $roles));
            $name = "$kind: " . ($key === 'single' ? $c3->course->fullname : ($key === 'bundle' ? $what : 'All courses')) .
                " ($label)";
            $plans[$key] = $step("Plan \"$name\"", fn() => $makeplan($name, $type, $roles, $scope, $prices,
                "Access to $what as $label: live classes, content, assignments, quizzes and certificate."));
        }
    } else if ($teacherroles) {
        // Three plans, one per course, each granting the combination of roles: Student and every staff role
        // (Practitioner, Psychologist). Whoever buys a plan gets all of them in that course.
        $planroles = array_merge([$studentrole], array_values($teacherroleids));
        $planlabel = implode(', ', array_map(fn($id) => $rolenames[$id], $planroles));
        foreach ($courses as $i => $c) {
            $name = "{$c->course->fullname} ($planlabel)";
            $plans["c$i"] = $step("Plan \"$name\"", fn() => $makeplan(
                $name, $pm::TYPE_COURSE, $planroles, ['courses' => [$c->course->id]],
                [['durationdays' => 30, 'amount' => 999 + 500 * $i], ['durationdays' => 365, 'amount' => 8999 + 2000 * $i]],
                "Full access to {$c->course->fullname} as $planlabel: live classes, content, assignments, " .
                'quizzes, grading and certificate.'));
        }
    } else {
    $plans['course'] = $step("Plan \"{$c1->course->fullname}\" (Student)", fn() => $makeplan(
        $c1->course->fullname, $pm::TYPE_COURSE, [$studentrole], ['courses' => [$c1->course->id]],
        [['durationdays' => 30, 'amount' => 799], ['durationdays' => 365, 'amount' => 6999]],
        "Full access to {$c1->course->fullname}: live classes, assignments and certificate."));
    $plans['bundle'] = $step("Plan \"{$c2->course->fullname} + {$c3->course->fullname}\" (Student)", fn() => $makeplan(
        "{$c2->course->fullname} + {$c3->course->fullname}", $pm::TYPE_BUNDLE, [$studentrole],
        ['courses' => [$c2->course->id, $c3->course->id]],
        [['durationdays' => 90, 'amount' => 1999], ['durationdays' => 180, 'amount' => 3499]],
        'Two related courses at a bundle price.'));
    $plans['ta'] = $step("Plan \"Teaching Assistant: {$c2->course->fullname}\" (Non-editing teacher)", fn() => $makeplan(
        "Teaching Assistant: {$c2->course->fullname}", $pm::TYPE_COURSE, [$noneditingrole],
        ['courses' => [$c2->course->id]], [['durationdays' => 90, 'amount' => 1499]],
        'For graduates assisting the faculty: grade work and moderate discussions.'));
    // One site-wide pass, created on the first run and reused after that.
    $plans['all'] = $step('Plan "All Access Pass" (Student + Non-editing teacher)', function () use ($makeplan, $pm,
            $studentrole, $noneditingrole) {
        global $DB;
        $id = $DB->get_field('local_lmssub_plan', 'id', ['name' => 'All Access Pass', 'type' => $pm::TYPE_ALLACCESS]);
        return (int) ($id ?: $makeplan('All Access Pass', $pm::TYPE_ALLACCESS, [$studentrole, $noneditingrole], [],
            [['durationdays' => 30, 'amount' => 1499], ['durationdays' => 365, 'amount' => 11999]],
            'Every course on the site, including new ones as they launch.'));
    });
    }

    // Payment account: the one plans are paid into, or create one when the site has none.
    $accountid = $step('Payment account', function () use ($pm) {
        global $DB;
        if ($id = $pm::get_payment_account_id()) {
            return (string) $id;
        }
        if ($id = $DB->get_field_sql('SELECT MIN(id) FROM {payment_accounts} WHERE enabled = 1 AND archived = 0')) {
            return (string) $id;
        }
        $account = \core_payment\helper::save_payment_account((object) ['name' => 'Online payments',
            'idnumber' => '', 'enabled' => 1, 'contextid' => context_system::instance()->id]);
        return (string) $account->get('id');
    });

    // Who buys what: [user, plan, duration option index, days ago].
    // Every student has access to exactly two courses: student n to courses n % 3 and (n + 1) % 3 ($pairof). Each
    // student buys the Student plan that covers the most of their two courses and nothing else (a plan that would
    // open a third course is never bought by a student); the course it leaves out is enrolled directly below.
    $pairof = fn(int $n) => [$n % 3, ($n + 1) % 3];
    $studentdays = [2, 6, 11, 19, 3, 9, 1, 14, 5, 23];
    $studentpurchases = function (array $plancourses) use ($students, $pairof, $studentdays): array {
        $purchases = [];
        foreach ($students as $n => $user) {
            $best = null;
            foreach ($plancourses as $key => $indexes) {
                if (!array_diff($indexes, $pairof($n)) && ($best === null || count($indexes) > count($plancourses[$best]))) {
                    $best = $key;
                }
            }
            if ($best !== null) {
                $purchases[] = [$user, $best, $n % 2, $studentdays[$n]];
            }
        }
        return $purchases;
    };
    if ($plantypes) {
        // Every student buys a Student plan within their two courses (Bundle: courses 1 + 2, or Single course:
        // course 3); four of each staff role buy a plan that includes their role, taking turns over those plans.
        // The rest are enrolled directly below.
        $studentplans = array_filter(['single' => [2], 'bundle' => [0, 1], 'all' => [0, 1, 2]],
            fn($key) => in_array('student', $planrolesof[$key], true), ARRAY_FILTER_USE_KEY);
        $purchases = $studentpurchases($studentplans);
        $buyers = [];
        foreach ($teacherroles as $shortname) {
            $buyers[$shortname] = array_slice($staff[$shortname], 0, 4);
        }
        $r = 1;
        foreach ($buyers as $shortname => $people) {
            $choices = array_keys(array_filter($planrolesof, fn($roles) => in_array($shortname, $roles, true)));
            foreach ($people as $n => $user) {
                if ($choices) {
                    $purchases[] = [$user, $choices[$n % count($choices)], $n % 2, [2, 6, 11, 19, 3, 9, 1][$n] + $r];
                }
            }
            $r++;
        }
    } else if ($teacherroles) {
        // Every student and four of each staff role buy the plan of their own course (person n is in course
        // n % 3, the first of their two); their second course, and the other staff's, is enrolled directly below.
        $purchases = [];
        foreach ($students as $n => $user) {
            $purchases[] = [$user, 'c' . ($n % 3), $n % 2, $studentdays[$n]];
        }
        foreach ($teacherroles as $r => $shortname) {
            foreach ([0, 1, 2, 3] as $n) {
                $purchases[] = [$staff[$shortname][$n], 'c' . ($n % 3), $n % 2, [4, 8, 13, 21][$n] + $r];
            }
        }
    } else {
        // Main site plans: the first course (course 1) or the bundle of courses 2 + 3, whichever fits the student's
        // two courses. The All Access Pass and the Teaching Assistant plan open other courses or roles, so no
        // student buys them.
        $purchases = $studentpurchases(['course' => [0], 'bundle' => [1, 2]]);
    }
    $lmspay = $DB->get_manager()->table_exists('paygw_lmspay_order');
    $paid = 0;
    foreach ($purchases as [$user, $plankey, $priceindex, $daysago]) {
        if (empty($plans[$plankey]) || !$accountid) {
            continue;
        }
        $step(fullname($user) . " subscribed ($plankey)", function () use ($user, $plans, $plankey, $priceindex,
                $daysago, $accountid, $methods, $lmspay, $now, $pm, &$paid) {
            global $DB;
            $prices = array_values($pm::get_prices((int) $plans[$plankey]));
            $price = $prices[$priceindex] ?? $prices[0];
            $when = $now - $daysago * DAYSECS - mt_rand(0, 10 * HOURSECS);
            [$method, $detail] = $methods[array_rand($methods)];
            $paymentid = \core_payment\helper::save_payment((int) $accountid, 'local_lmssub', 'plan', (int) $price->id,
                (int) $user->id, $price->amount / 100, $price->currency, 'lmspay');
            if ($lmspay) {
                $DB->insert_record('paygw_lmspay_order', (object) [
                    'userid' => $user->id, 'component' => 'local_lmssub', 'paymentarea' => 'plan',
                    'itemid' => $price->id, 'amount' => $price->amount, 'currency' => $price->currency,
                    'reference' => 'TPX' . seed_reference(), 'status' => 'paid', 'method' => $method,
                    'methoddetail' => $detail, 'paymentid' => $paymentid, 'provider' => 'model',
                    'utr' => $method === 'upi' ? (string) mt_rand(100000000000, 999999999999) : null,
                    'timecreated' => $when - 120, 'timemodified' => $when,
                ]);
            }
            \local_lmssub\payment\service_provider::deliver_order('plan', (int) $price->id, $paymentid, (int) $user->id);
            // Date the payment, order and subscription to when it was bought.
            $DB->set_field('payments', 'timecreated', $when, ['id' => $paymentid]);
            $DB->set_field('payments', 'timemodified', $when, ['id' => $paymentid]);
            $order = $DB->get_record('local_lmssub_order', ['paymentid' => $paymentid]);
            if ($order) {
                $DB->update_record('local_lmssub_order', (object) ['id' => $order->id, 'timecreated' => $when,
                    'timemodified' => $when]);
                $sub = $DB->get_record('local_lmssub_sub', ['id' => $order->subid]);
                if ($sub && $sub->timecreated >= $now) {
                    $shift = $sub->timestart - $when;
                    $DB->update_record('local_lmssub_sub', (object) ['id' => $sub->id, 'timestart' => $when,
                        'timeend' => $sub->timeend - $shift, 'timecreated' => $when, 'timemodified' => $when]);
                }
            }
            \local_lmssub\access_engine::sync_user((int) $user->id);
            $paid++;
            return \local_lmssub\plan_manager::format_amount((int) $price->amount, $price->currency) . " by $detail";
        });
    }

    // Attempts that did not complete: one UPI transfer waiting for review, one card payment that failed.
    $attemptplan = $plantypes ? 'single' : ($teacherroles ? 'c0' : 'course');
    if ($lmspay && !empty($plans[$attemptplan])) {
        $step('Pending and failed payment attempts', function () use ($students, $plans, $pm, $now, $attemptplan) {
            global $DB;
            $price = array_values($pm::get_prices((int) $plans[$attemptplan]))[0];
            $last = count($students) - 1;
            foreach ([[$students[min(8, $last)], 'pending', 'upi', 'BHIM UPI'],
                    [$students[min(3, $last - 1)], 'rejected', 'card', 'RuPay ending 3388']]
                    as [$user, $status, $method, $detail]) {
                $DB->insert_record('paygw_lmspay_order', (object) [
                    'userid' => $user->id, 'component' => 'local_lmssub', 'paymentarea' => 'plan',
                    'itemid' => $price->id, 'amount' => $price->amount, 'currency' => $price->currency,
                    'reference' => 'TPX' . seed_reference(), 'status' => $status, 'method' => $method,
                    'methoddetail' => $detail, 'provider' => 'model',
                    'utr' => $method === 'upi' ? (string) mt_rand(100000000000, 999999999999) : null,
                    'timecreated' => $now - DAYSECS, 'timemodified' => $now - DAYSECS,
                ]);
            }
            return 'UPI transfer waiting for review, declined card payment';
        });
    }
} else {
    cli_writeln('  SKIP  local_lmssub is not installed: students are enrolled directly');
}

// Every student is in exactly two courses: student n in courses n % 3 and (n + 1) % 3 (subscriptions cover one or
// both; enrol directly where they do not).
$incourse = fn(int $n, int $i) => $n % 3 === $i || ($n + 1) % 3 === $i;
$enrolled = 0;
foreach ($courses as $i => $c) {
    $context = context_course::instance($c->course->id);
    $c->students = array_values(array_filter($students, fn($u, $n) => $incourse($n, $i), ARRAY_FILTER_USE_BOTH));
    foreach ($c->students as $user) {
        if (!is_enrolled($context, $user, '', true)) {
            $gen->enrol_user($user->id, $c->course->id, $studentrole);
            $enrolled++;
        }
    }
}
if ($enrolled) {
    cli_writeln("  OK    $enrolled direct enrolments for students without a subscription to the course");
}

// With --teacherroles: each staff member teaches in two courses with their role, person n in courses n % 3 and
// (n + 1) % 3
// (directly where no subscription gave them access). The admin is in all three (--adminrole, below).
if ($teacherroles) {
    cli_writeln('Teaching roles');
    foreach ($courses as $i => $c) {
        $context = context_course::instance($c->course->id);
        $direct = 0;
        $counts = [];
        foreach ($staff as $shortname => $people) {
            $counts[$shortname] = 0;
            foreach ($people as $n => $user) {
                if (!$incourse($n, $i)) {
                    continue;
                }
                $counts[$shortname]++;
                if (!is_enrolled($context, $user, '', true)) {
                    $gen->enrol_user($user->id, $c->course->id, $teacherroleids[$shortname]);
                    $direct++;
                }
            }
        }
        cli_writeln("  OK    {$c->course->shortname}: " . count($c->students) . ' students, ' . implode(', ',
            array_map(fn($r) => $counts[$r] . ' ' . $rolenames[$teacherroleids[$r]], $teacherroles)) .
            " ($direct staff enrolled directly, the rest by subscription)");
    }
}

// --studentroles: each learner in two courses with their role, person n in courses n % 3 and (n + 1) % 3.
if ($learners) {
    cli_writeln('Learner roles');
    foreach ($courses as $i => $c) {
        $counts = [];
        foreach ($learners as $shortname => $group) {
            $counts[$shortname] = 0;
            foreach ($group as $n => $user) {
                if ($incourse($n, $i)) {
                    $gen->enrol_user($user->id, $c->course->id, $studentroleids[$shortname]);
                    $counts[$shortname]++;
                }
            }
        }
        cli_writeln("  OK    {$c->course->shortname}: " . implode(', ',
            array_map(fn($r) => $counts[$r] . ' ' . $rolenames[$studentroleids[$r]], array_keys($learners))));
    }
}

// ---------------------------------------------------------------------------------------------------------------
// Course content.
// ---------------------------------------------------------------------------------------------------------------

$forumgen = $gen->get_plugin_generator('mod_forum');
$allstudents = $students;
foreach ($courses as $c) {
    $course = $c->course;
    $teacher = $c->teacher;
    // The course's own students (two thirds of them: each student is in two courses) write its posts and submissions.
    $students = $c->students;
    cli_writeln("Content in $course->shortname");

    // A lecture video in every section, added by the lead teacher (left out of Latest updates, see further down).
    $c->videos = [];
    $step('Lecture videos', function () use ($c, $course, $teacher, $gen, $admin, $draft, $para, $videofiles) {
        global $CFG;
        require_once($CFG->libdir . '/resourcelib.php');
        foreach ($c->sections as $s => [$title]) {
            $file = $videofiles[(count($c->videos) + (int) $course->id) % count($videofiles)];
            $make = fn() => $gen->create_module('resource', ['course' => $course->id, 'section' => $s + 1, 'visible' => 1,
                'name' => "Lecture video: $title",
                'intro' => $para("Recorded lecture on " . core_text::strtolower($title) .
                    '. Watch it before the live class; the slides and notes are in this section.'),
                'introformat' => FORMAT_HTML, 'printintro' => 1, 'display' => RESOURCELIB_DISPLAY_EMBED,
                'files' => $draft(["Lecture video - $title." . strtolower(pathinfo($file, PATHINFO_EXTENSION)) =>
                    file_get_contents($file)])]);
            \core\session\manager::set_user($teacher);
            try {
                $instance = $make();
            } catch (\Throwable $e) {
                \core\session\manager::set_user($admin);
                $instance = $make();
            } finally {
                \core\session\manager::set_user($admin);
            }
            $c->videos[] = (int) $instance->cmid;
            $c->videomod = 'resource';
        }
        return count($c->videos) . ' videos';
    });

    // Announcements: the course's conference season, with comments from the class on two of them.
    $step('Announcements', function () use ($course, $teacher, $c, $forumgen, $para, $now, $logforum, $students) {
        $news = forum_get_course_forum($course->id, 'news');
        $lc = core_text::strtolower($course->fullname);
        $day = fn(int $days) => userdate($now + $days * DAYSECS, '%d %B %Y');
        $video = $c->videos
            ? '<p><a href="' . (new moodle_url("/mod/{$c->videomod}/view.php", ['id' => $c->videos[0]]))->out(false) .
                '">&#9654; Watch the keynote recording</a></p>' : '';
        $sign = '<p>' . fullname($teacher) . '</p>';
        $posts = [
            ['Annual conference 2027: registrations open', $para(
                "Our annual conference on $lc takes place on " . $day(30) . ', online and in person.',
                'Two days of talks, case discussions and workshops with practitioners from across the country. ' .
                'Learners of this course get 50% off the ticket, and every attendee receives a CPD certificate.',
                'Early-bird registration closes on ' . $day(10) . '.') . $sign, []],
            ['Call for posters: share your case study', $para(
                'Present your own case study in the student poster session of the conference.',
                'Send a 300-word abstract by ' . $day(14) . '. The best three posters are presented on the main stage.')
                . $sign, []],
            ['Conference highlights: comments from the panel', $para(
                'Thank you to everyone who joined the opening panel yesterday. A few comments that stood out:',
                '<em>"Good practice starts with listening: write down what you see before you decide what it means."</em>',
                '<em>"Small, regular steps with a client beat one big plan."</em>',
                'Add your own comments below: what will you try in your next session?') . $sign,
                ['The point about listening first really stayed with me. I will try it in my placement this week.',
                 'Could we have the slides of the panel? The part on small steps was very useful.',
                 'Great session! Looking forward to the workshops on day two.']],
            ['Live Q&A with the speakers', $para(
                'Bring your questions: the keynote speakers join us for a live Q&A on ' . $day(3) . ' at 7:00 pm IST.',
                'The joining link is in the course calendar. Questions can also be posted in advance in the forum.')
                . $sign, []],
            ['Keynote recording now available', $para(
                "The keynote of this year's conference, \"$course->fullname in practice\", is now in the course.",
                'Watch it before the live Q&A, and note one question for the speakers.') . $video . $sign,
                ['Thank you for uploading it so quickly!',
                 'Watched it twice already. The case at minute 12 explained the topic better than any book.']],
        ];
        $comments = 0;
        foreach ($posts as $i => [$subject, $message, $replies]) {
            $discussion = $forumgen->create_discussion(['course' => $course->id, 'forum' => $news->id,
                'userid' => $teacher->id, 'name' => $subject, 'subject' => $subject, 'message' => $message,
                'messageformat' => FORMAT_HTML, 'timemodified' => $now - (count($posts) - $i) * DAYSECS]);
            $logforum($news, $discussion, (int) $teacher->id);
            foreach ($replies as $r => $text) {
                $by = $students[$r % count($students)];
                $post = $forumgen->create_post(['discussion' => $discussion->id, 'userid' => $by->id,
                    'parent' => $discussion->firstpost, 'subject' => "Re: $subject", 'message' => $para($text),
                    'messageformat' => FORMAT_HTML]);
                $logforum($news, $discussion, (int) $by->id, $post);
                $comments++;
            }
        }
        return count($posts) . ' posts by ' . fullname($teacher) . ", $comments comments";
    });

    if (isset($c->cms['forum'])) {
        $step('Forum discussions and replies', function () use ($course, $c, $students, $teacher, $forumgen, $para,
                $logforum) {
            $forum = $c->cms['forum']['instance'];
            $topic = core_text::strtolower($c->cms['forum']['topic']);
            $threads = [
                [$students[0], "Introducing myself", "Hello everyone, I am " . fullname($students[0]) . " from " .
                    $students[0]->city . ". I am taking this course to apply $topic in my work. Looking forward to learning with you all!"],
                [$students[1], "Question about $topic", "Could someone explain how $topic applies when there is very little time? I found the reading helpful but would like a practical example."],
                [$students[2], "Useful resource I found", "I came across a good article on $topic and added it to the resource bank. It explains the basics with clear examples."],
            ];
            $replies = 0;
            foreach ($threads as $t => [$author, $subject, $message]) {
                $discussion = $forumgen->create_discussion(['course' => $course->id, 'forum' => $forum->id,
                    'userid' => $author->id, 'name' => $subject, 'subject' => $subject, 'message' => $para($message),
                    'messageformat' => FORMAT_HTML]);
                $logforum($forum, $discussion, (int) $author->id);
                $answers = [[$students[($t + 3) % count($students)], "Thanks for sharing! I had the same thought while reading this week's material."],
                    [$teacher, "Good point. We will discuss this with examples in the next live class."]];
                if ($c->second) {
                    $answers[] = [$c->second, "Adding another angle from my own practice: try it on a small case first and note what changes."];
                }
                foreach ($answers as [$by, $text]) {
                    $post = $forumgen->create_post(['discussion' => $discussion->id, 'userid' => $by->id,
                        'parent' => $discussion->firstpost, 'subject' => "Re: $subject", 'message' => $para($text),
                        'messageformat' => FORMAT_HTML]);
                    $logforum($forum, $discussion, (int) $by->id, $post);
                    $replies++;
                }
            }
            return count($threads) . " discussions, $replies replies";
        });
    }

    if (isset($c->cms['book'])) {
        $step('Book chapters', function () use ($c, $gen, $para) {
            $book = $c->cms['book']['instance'];
            $topic = $c->cms['book']['topic'];
            $chapters = ['Overview', 'Key ideas', 'Worked example', 'Summary and next steps'];
            foreach ($chapters as $i => $title) {
                $gen->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id, 'pagenum' => $i + 1,
                    'title' => $title, 'content' => $para("$title for $topic. Read this chapter carefully and note anything you want to ask in class."),
                    'contentformat' => FORMAT_HTML]);
            }
            return count($chapters) . ' chapters';
        });
    }

    if (isset($c->cms['glossary'])) {
        $step('Glossary terms', function () use ($c, $gen, $teacher) {
            $glossary = $c->cms['glossary']['instance'];
            $terms = array_merge(...array_map(fn($s) => $s[1], $c->sections));
            foreach ($terms as $term) {
                $gen->get_plugin_generator('mod_glossary')->create_content($glossary, ['concept' => $term,
                    'definition' => "<p>$term: a key term in this course. See the reading for this section for a full explanation and examples.</p>",
                    'userid' => $teacher->id, 'approved' => 1]);
            }
            return count($terms) . ' terms';
        });
    }

    if (isset($c->cms['quiz'])) {
        $step('Quiz questions', function () use ($c, $course, $gen) {
            global $CFG;
            require_once($CFG->dirroot . '/mod/quiz/locallib.php');
            $quiz = $c->cms['quiz']['instance'];
            $topic = $c->cms['quiz']['topic'];
            $qbank = \core_question\local\bank\question_bank_helper::get_default_open_instance_system_type($course, true);
            $qgen = $gen->get_plugin_generator('core_question');
            $category = $qgen->create_question_category(['contextid' => context_module::instance($qbank->id)->id,
                'name' => "Quiz: $topic"]);
            $questions = [
                "$topic is covered in the first section of this course.",
                "The reading for this section should be completed before the live class.",
                "Glossary terms are explained in the course glossary.",
            ];
            foreach ($questions as $text) {
                $q = $qgen->create_question('truefalse', null, ['category' => $category->id, 'name' => $text,
                    'questiontext' => ['text' => $text, 'format' => FORMAT_HTML]]);
                quiz_add_quiz_question($q->id, $quiz);
            }
            return count($questions) . ' questions';
        });
    }

    if (isset($c->cms['assign'])) {
        $step('Assignment submissions and grades', function () use ($c, $students, $teacher, $gen, $para) {
            $assign = $c->cms['assign']['instance'];
            $topic = core_text::strtolower($c->cms['assign']['topic']);
            $assigngen = $gen->get_plugin_generator('mod_assign');
            $submitted = 0;
            $graded = 0;
            foreach (array_slice($students, 0, 6) as $i => $student) {
                $assigngen->create_submission(['userid' => $student->id, 'cmid' => $assign->cmid,
                    'onlinetext' => $para("In my workplace I have seen $topic in practice. " .
                        "This essay describes one situation, what went well and what I would do differently next time."),
                    'status' => 'submitted']);
                $submitted++;
                if ($i < 3) {
                    try {
                        $assigngen->create_mark(['cmid' => $assign->cmid, 'userid' => $student->id,
                            'mark' => [92, 78, 85][$i], 'markerid' => $teacher->id]);
                        $graded++;
                    } catch (\Throwable $e) {
                        // Grading is a bonus; the submission is what matters.
                    }
                }
            }
            return "$submitted submissions, $graded graded";
        });
    }

    // The activity generators leave these empty: give each something to open.
    $step('Content in the other activities', function () use ($c, $course, $gen, $teacher, $students, $para, $now) {
        global $CFG, $DB;
        $done = [];
        $fill = function (string $modname, callable $fn) use ($c, &$done) {
            if (!isset($c->cms[$modname])) {
                return;
            }
            try {
                $fn($c->cms[$modname]['instance'], core_text::strtolower($c->cms[$modname]['topic']));
                $done[] = $modname;
            } catch (\Throwable $e) {
                $done[] = "$modname (skipped: " . $e->getMessage() . ')';
            }
        };
        $editor = fn(string $html) => ['text' => $html, 'format' => FORMAT_HTML, 'itemid' => 0];

        $fill('feedback', function ($feedback, $topic) use ($gen) {
            $fg = $gen->get_plugin_generator('mod_feedback');
            $fg->create_item_multichoice($feedback, ['name' => 'How clear was this session?', 'label' => 'clarity',
                'values' => "Very clear\nMostly clear\nNot clear yet", 'required' => 1]);
            $fg->create_item_multichoicerated($feedback, ['name' => 'How useful is this for your work?',
                'label' => 'useful', 'values' => "1/Not useful\n2/A little useful\n3/Useful\n4/Very useful"]);
            $fg->create_item_textarea($feedback, ['name' => "What would you like to learn more about in $topic?",
                'label' => 'more']);
        });

        $fill('lesson', function ($lesson, $topic) use ($gen, $para, $editor) {
            global $CFG;
            require_once($CFG->dirroot . '/mod/lesson/locallib.php');
            $lg = $gen->get_plugin_generator('mod_lesson');
            $intro = $lg->create_content($lesson, ['title' => 'Introduction',
                'contents_editor' => $editor($para("This short lesson walks you through $topic in three steps.",
                    'Read each page, answer the question, and you will get feedback straight away.')),
                'answer_editor' => [$editor('Start the lesson')], 'jumpto' => [LESSON_NEXTPAGE]]);
            $tf = $lg->create_question_truefalse($lesson, ['pageid' => $intro->id, 'title' => 'Check your understanding',
                'contents_editor' => $editor($para("True or false: $topic is best applied after you have observed and " .
                    'described the situation carefully.')),
                'answer_editor' => [$editor('True'), $editor('False')], 'jumpto' => [LESSON_NEXTPAGE, LESSON_THISPAGE]]);
            $lg->create_question_multichoice($lesson, ['pageid' => $tf->id, 'title' => 'Apply it',
                'contents_editor' => $editor($para("A colleague asks you where to start with $topic. What do you suggest?")),
                'answer_editor' => [$editor('Observe and write down what you see first'),
                    $editor('Act straight away and review later'), $editor('Wait until someone else decides')],
                'jumpto' => [LESSON_NEXTPAGE, LESSON_THISPAGE, LESSON_THISPAGE]]);
        });

        $fill('wiki', function ($wiki, $topic) use ($gen, $para) {
            $wg = $gen->get_plugin_generator('mod_wiki');
            $wg->create_first_page($wiki, ['content' => $para("Our shared class notes on $topic. Everyone can add to " .
                'this page: write what you learned, an example, or a useful link.',
                '<strong>Key points so far</strong><br>1. Start by observing and describing.<br>2. Plan one small step.' .
                '<br>3. Review what happened and adjust.', 'See also: [[Questions and answers]]')]);
            $wg->create_page($wiki, ['title' => 'Questions and answers', 'content' => $para(
                "<strong>Q: How long does it take to get comfortable with $topic?</strong><br>A: Most people feel " .
                'confident after practising it on three or four real cases.',
                '<strong>Q: Where can I read more?</strong><br>A: Start with the lecture notes and the resource bank.')]);
        });

        $fill('data', function ($data, $topic) use ($gen, $students, $course) {
            global $DB;
            $dg = $gen->get_plugin_generator('mod_data');
            $data->course = $course->id;
            foreach ([['text', 'Title', 1], ['text', 'Link', 0], ['textarea', 'Why it is useful', 0]] as [$type, $name, $req]) {
                $dg->create_field((object) ['type' => $type, 'name' => $name, 'required' => $req,
                    'description' => $name], $data);
            }
            $ids = $DB->get_records_menu('data_fields', ['dataid' => $data->id], '', 'name, id');
            $entries = [
                ["Introductory article on $topic", 'https://www.who.int', "A clear overview of $topic with practical examples."],
                ["Short video: $topic in five minutes", 'https://www.youtube.com', 'Good for revising before the quiz.'],
                ["Case study using $topic", 'https://www.ncbi.nlm.nih.gov', 'Shows each step on a real case.'],
            ];
            foreach ($entries as $i => [$title, $link, $why]) {
                $author = $students[$i % count($students)];
                $dg->create_entry($data, [$ids['Title'] => $title, $ids['Link'] => $link, $ids['Why it is useful'] => $why],
                    0, [], null, (int) $author->id);
            }
        });

        $fill('workshop', function ($workshop, $topic) use ($gen, $students, $para) {
            global $DB;
            // Submission phase, with two pieces already submitted.
            $DB->set_field('workshop', 'phase', 20, ['id' => $workshop->id]);
            $wg = $gen->get_plugin_generator('mod_workshop');
            foreach (array_slice($students, 0, 2) as $student) {
                $wg->create_submission($workshop->id, $student->id, ['title' => "Applying $topic at work",
                    'content' => $para("In my last placement I used $topic with a client who was anxious about a change.",
                        'I started by listening and writing down what I observed, then agreed one small step with them.'),
                    'contentformat' => FORMAT_HTML]);
            }
        });

        $fill('scheduler', function ($scheduler, $topic) use ($gen, $c, $teacher, $students, $now) {
            $sg = $gen->get_plugin_generator('mod_scheduler');
            foreach ([1, 2, 3, 4] as $n) {
                $slot = ['schedulerid' => $c->cms['scheduler']['instance']->cmid, 'teacherid' => $teacher->id,
                    'starttime' => usergetmidnight($now + $n * DAYSECS) + (16 + $n % 2) * HOURSECS, 'duration' => 15,
                    'location' => 'Online: the link is sent with the booking'];
                if ($n === 1) {
                    $slot['studentid'] = $students[0]->id;
                }
                $sg->create_slot($slot);
            }
        });

        $fill('customcert', function ($cert, $topic) use ($course, $now) {
            global $DB;
            $pageid = $DB->insert_record('customcert_pages', (object) ['templateid' => $cert->templateid,
                'width' => 297, 'height' => 210, 'leftmargin' => 0, 'rightmargin' => 0, 'sequence' => 1,
                'timecreated' => $now, 'timemodified' => $now]);
            $style = fn(int $size) => ['font' => 'freesans', 'fontsize' => $size, 'colour' => '#1e1b4b', 'width' => 0];
            $elements = [
                ['text', 'Title', ['value' => 'Certificate of Completion'] + $style(30), 45],
                ['text', 'Presented to', ['value' => 'This certifies that'] + $style(14), 75],
                ['studentname', 'Learner name', $style(26), 90],
                ['text', 'Course', ['value' => 'has completed the course ' . format_string($course->fullname)] + $style(14), 115],
            ];
            foreach ($elements as $i => [$element, $name, $data, $posy]) {
                $DB->insert_record('customcert_elements', (object) ['pageid' => $pageid, 'name' => $name,
                    'element' => $element, 'data' => json_encode($data), 'posx' => 148, 'posy' => $posy, 'refpoint' => 1,
                    'alignment' => 'C', 'sequence' => $i + 1, 'timecreated' => $now, 'timemodified' => $now]);
            }
        });

        return implode(', ', $done) ?: 'none of them in this course';
    });

    // Updated content: the lead teacher revises the reading page, the lecture notes and the handbook, so Latest
    // updates shows "updated" items too.
    $step('Content updates', function () use ($c, $course, $teacher, $admin, $para) {
        global $DB;
        $updated = [];
        \core\session\manager::set_user($teacher);
        try {
            $modinfo = get_fast_modinfo($course);
            foreach (['page', 'resource', 'book'] as $modname) {
                if (!isset($c->cms[$modname])) {
                    continue;
                }
                $instance = $c->cms[$modname]['instance'];
                if ($modname === 'page') {
                    $content = $DB->get_field('page', 'content', ['id' => $instance->id]);
                    $DB->update_record('page', (object) ['id' => $instance->id, 'timemodified' => time(),
                        'content' => $content . $para('<strong>Updated:</strong> added a worked example and three ' .
                            'questions to check your understanding before the live class.')]);
                }
                $cm = $modinfo->get_cm((int) $instance->cmid);
                \core\event\course_module_updated::create_from_cm($cm)->trigger();
                $updated[] = $cm->get_formatted_name();
            }
        } finally {
            \core\session\manager::set_user($admin);
        }
        return $updated ? implode(', ', $updated) : 'nothing to update';
    });

    $step('Calendar events', function () use ($course, $c, $teacher, $now) {
        $events = [
            ["Live class: {$c->sections[0][0]}", 2, 19],
            ["Live class: " . end($c->sections)[0], 9, 19],
            ['Doubt-clearing session', 5, 18],
        ];
        foreach ($events as [$name, $days, $hour]) {
            calendar_event::create((object) ['name' => $name, 'description' => '<p>Join from the course page.</p>',
                'format' => FORMAT_HTML, 'courseid' => $course->id, 'groupid' => 0, 'userid' => $teacher->id,
                'modulename' => '', 'instance' => 0, 'eventtype' => 'course',
                'timestart' => usergetmidnight($now + $days * DAYSECS) + $hour * HOURSECS, 'timeduration' => HOURSECS,
                'visible' => 1], false);
        }
        return count($events) . ' events';
    });
}

// ---------------------------------------------------------------------------------------------------------------
// Site-wide: cohort, site event, messages, starred courses.
// ---------------------------------------------------------------------------------------------------------------

// Every student again: the course loop above used each course's own.
$students = $allstudents;
cli_writeln('Site');
$step("Cohort \"$intake batch\"", function () use ($students, $intake) {
    global $DB;
    $context = context_system::instance();
    $cohort = $DB->get_record('cohort', ['name' => "$intake batch", 'contextid' => $context->id]);
    $cohortid = $cohort ? $cohort->id : cohort_add_cohort((object) ['name' => "$intake batch", 'contextid' => $context->id,
        'idnumber' => '', 'description' => "Learners who joined in $intake.", 'descriptionformat' => FORMAT_HTML]);
    foreach ($students as $student) {
        cohort_add_member($cohortid, $student->id);
    }
    return count($students) . ' members';
});

$step('Site event', function () use ($now, $intake) {
    calendar_event::create((object) ['name' => "Orientation for the $intake batch",
        'description' => '<p>Meet your faculty and get a tour of the platform.</p>', 'format' => FORMAT_HTML,
        'courseid' => SITEID, 'groupid' => 0, 'userid' => get_admin()->id, 'modulename' => '', 'instance' => 0,
        'eventtype' => 'site', 'timestart' => usergetmidnight($now + DAYSECS) + 11 * HOURSECS,
        'timeduration' => HOURSECS, 'visible' => 1], false);
    return 'orientation tomorrow at 11:00';
});

// Site news: articles in the site announcements, with topics (tags) and a picture, for Home's news feed
// (theme_eadtraining\local\home_feed: News cards and the topic filters).
$step('Site news', function () use ($gen, $para, $now) {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/mod/forum/lib.php');
    $news = forum_get_course_forum(SITEID, 'news');
    if (!$news) {
        return 'no site announcements forum';
    }
    $cm = get_coursemodule_from_instance('forum', $news->id, SITEID, false, MUST_EXIST);
    $context = context_module::instance($cm->id);
    $images = glob($CFG->dirroot . '/theme/eadtraining/_editor/model/psy-featured-courses/img/course-*.webp');
    $articles = [
        ['New guidelines on adolescent sleep and mood', ['Psychiatry', 'Sleep'], $para(
            'Updated recommendations link short sleep in teenagers with low mood and anxiety more clearly than before.',
            'They ask clinicians to screen for sleep problems at every first visit and to start with behavioural steps ' .
            'before medication.')],
        ['Burnout among residents: what helps', ['Wellbeing'], $para(
            'Five approaches reduced burnout in training programmes: protected rest days, peer support groups, ' .
            'supervision that includes feedback on wellbeing, fewer night shifts in a row and access to counselling.',
            'Programmes that combined at least three of them saw the clearest change.')],
        ['CBT for insomnia: a short primer', ['Psychology', 'Sleep'], $para(
            'Cognitive behavioural therapy for insomnia (CBT-I) is the first-line treatment for chronic insomnia.',
            'Its core steps: a sleep diary, sleep restriction, stimulus control, and work on worries about sleep. ' .
            'Refer when insomnia comes with signs of another sleep disorder.')],
        ['Talking with families about first-episode psychosis', ['Psychiatry', 'Family care'], $para(
            'Families are often the first to notice changes. Clear, early conversations help them support treatment.',
            'Explain what is known, what happens next and where they can get help, and check what they understood.')],
        ['Mindful breaks in a busy clinic', ['Wellbeing', 'Psychology'], $para(
            'Two-minute breathing breaks between appointments lowered self-reported stress in a pilot with clinic staff.',
            'Try one before your next difficult conversation.')],
    ];
    $forumgen = $gen->get_plugin_generator('mod_forum');
    $fs = get_file_storage();
    $added = 0;
    foreach ($articles as $i => [$subject, $tags, $message]) {
        if ($DB->record_exists('forum_discussions', ['forum' => $news->id, 'name' => $subject])) {
            continue;
        }
        $discussion = $forumgen->create_discussion(['course' => SITEID, 'forum' => $news->id,
            'userid' => get_admin()->id, 'name' => $subject, 'subject' => $subject, 'message' => $message,
            'messageformat' => FORMAT_HTML, 'timemodified' => $now - ($i * 9 + 1) * HOURSECS, 'tags' => $tags,
            'mailed' => 1]);
        $image = $images[$i % max(1, count($images))] ?? null;
        if ($image) {
            $post = $DB->get_record('forum_posts', ['discussion' => $discussion->id, 'parent' => 0], '*', MUST_EXIST);
            $fs->create_file_from_pathname(['contextid' => $context->id, 'component' => 'mod_forum',
                'filearea' => 'attachment', 'itemid' => $post->id, 'filepath' => '/',
                'filename' => 'picture-' . ($i + 1) . '.webp'], $image);
            $DB->set_field('forum_posts', 'attachment', 1, ['id' => $post->id]);
        }
        $added++;
    }
    return "$added articles with topics and pictures";
});

$step('Private messages', function () use ($students, $courses) {
    $pairs = [
        [$students[0], $courses[0]->teacher, "Good evening, I missed today's live class. Will the recording be shared?"],
        [$courses[0]->teacher, $students[0], 'Yes, it will be on the course page by tomorrow morning.'],
        [$students[4], $courses[1]->teacher, 'Could I get an extension of two days for the assignment? I am travelling for work.'],
        [$students[2], $students[3], 'Shall we revise together before the quiz this weekend?'],
    ];
    foreach ($pairs as [$from, $to, $text]) {
        message_post_message($from, $to, $text, FORMAT_PLAIN);
    }
    return count($pairs) . ' messages';
});

$step('Starred courses', function () use ($students, $courses) {
    $starred = 0;
    foreach ($students as $i => $student) {
        $course = $courses[$i % 3]->course;
        $service = \core_favourites\service_factory::get_service_for_user_context(context_user::instance($student->id));
        if (!$service->favourite_exists('core_course', 'courses', $course->id, context_course::instance($course->id))) {
            $service->create_favourite('core_course', 'courses', $course->id, context_course::instance($course->id));
            $starred++;
        }
    }
    return "$starred stars";
});

// The admin's own view: enrolled in the new courses (role from --adminrole), the courses starred, and messages from a
// student and a faculty member, so the admin's Dashboard, My courses, Timeline and messages show the demo data too.
// Only enrolments, stars and messages are added: the admin account itself is not changed (checked below).
// No random numbers are drawn here, so the rest of the data set stays the same on every machine.
if ($adminrolename !== 'none') {
    $step("Admin enrolled as $adminrolename in the new courses", function () use ($admin, $courses, $gen, $adminrole) {
        $added = 0;
        foreach ($courses as $c) {
            $context = context_course::instance($c->course->id);
            if (!is_enrolled($context, $admin, '', true)) {
                $gen->enrol_user($admin->id, $c->course->id, $adminrole);
                $added++;
            }
        }
        return "$added courses";
    });
}

$step('Admin: starred courses', function () use ($admin, $courses) {
    $service = \core_favourites\service_factory::get_service_for_user_context(context_user::instance($admin->id));
    $starred = 0;
    foreach ($courses as $c) {
        $context = context_course::instance($c->course->id);
        if (!$service->favourite_exists('core_course', 'courses', $c->course->id, $context)) {
            $service->create_favourite('core_course', 'courses', $c->course->id, $context);
            $starred++;
        }
    }
    return "$starred stars";
});

$step('Admin: messages from a student and a faculty member', function () use ($admin, $students, $courses) {
    $pairs = [
        [$students[1], "Hello, I paid for the {$courses[0]->course->fullname} plan by UPI yesterday but the course " .
            'is still locked. Could you please check my payment?'],
        [$courses[1]->teacher, "Hi, I have uploaded the week 1 material for {$courses[1]->course->fullname}. " .
            'Could you review it before it opens to the students?'],
    ];
    foreach ($pairs as [$from, $text]) {
        message_post_message($from, $admin, $text, FORMAT_PLAIN);
    }
    return count($pairs) . ' messages';
});

// Everything above was logged "now". Spread it over the past week, in the order it would happen on a real site
// (activities first, then enrolments, posts, submissions and grades), so "Latest updates" reads like one.
$step('Activity log spread over the past week', function () use ($courses, $now) {
    global $DB;
    if (!$DB->get_manager()->table_exists('logstore_standard_log')) {
        return 'no standard log store';
    }
    // Event => [earliest, latest] hours ago.
    $window = [
        '\core\event\course_updated' => [150, 160],
        '\core\event\course_section_updated' => [140, 150],
        '\core\event\course_module_created' => [72, 140],
        '\core\event\user_enrolment_created' => [48, 110],
        '\mod_forum\event\discussion_created' => [20, 70],
        '\mod_forum\event\post_created' => [2, 40],
        '\mod_assign\event\assessable_submitted' => [3, 30],
        '\core\event\user_graded' => [1, 12],
    ];
    [$in, $params] = $DB->get_in_or_equal(array_map(fn($c) => $c->course->id, $courses), SQL_PARAMS_NAMED);
    [$evin, $evparams] = $DB->get_in_or_equal(array_keys($window), SQL_PARAMS_NAMED, 'ev');
    $rs = $DB->get_recordset_select('logstore_standard_log', "courseid $in AND eventname $evin AND timecreated >= :now",
        $params + $evparams + ['now' => $now - HOURSECS], 'id', 'id, eventname');
    $moved = 0;
    foreach ($rs as $log) {
        [$from, $to] = $window[$log->eventname];
        $DB->set_field('logstore_standard_log', 'timecreated', $now - mt_rand($from * 60, $to * 60) * 60, ['id' => $log->id]);
        $moved++;
    }
    $rs->close();
    return "$moved entries";
});

// The lecture videos and the content updates are the newest: the last two days (Latest updates shows them first).
// After the spread above, which moved every new activity into the past week: Latest updates shows course work, not
// the lecture videos. Their "added" entries are dropped from the log (the videos stay in the courses), and the
// newest entries are the reading page, the quiz and the assignment being added and the content updates.
$step('Latest updates: pages, quizzes and assignments first, no lecture videos', function () use ($courses, $now) {
    global $DB;
    if (!$DB->get_manager()->table_exists('logstore_standard_log')) {
        return 'no standard log store';
    }
    $dropped = $moved = 0;
    foreach ($courses as $c) {
        $params = ['courseid' => $c->course->id, 'level' => CONTEXT_MODULE,
            'created' => '\core\event\course_module_created', 'updated' => '\core\event\course_module_updated'];
        if (!empty($c->videos)) {
            [$in, $inparams] = $DB->get_in_or_equal(array_map('intval', $c->videos), SQL_PARAMS_NAMED, 'v');
            $dropped += $DB->count_records_select('logstore_standard_log',
                "courseid = :courseid AND contextlevel = :level AND contextinstanceid $in", $params + $inparams);
            $DB->delete_records_select('logstore_standard_log',
                "courseid = :courseid AND contextlevel = :level AND contextinstanceid $in", $params + $inparams);
        }
        // Newest first: the content updates (last day), then the page, quiz and assignment added (one to three days).
        $recent = array_values(array_filter(array_map(fn($mod) => (int) ($c->cms[$mod]['instance']->cmid ?? 0),
            ['page', 'quiz', 'assign'])));
        foreach ($DB->get_records('logstore_standard_log', ['courseid' => $c->course->id,
                'eventname' => '\core\event\course_module_updated'], 'id', 'id') as $log) {
            $DB->set_field('logstore_standard_log', 'timecreated', $now - mt_rand(20, 22 * 60) * 60, ['id' => $log->id]);
            $moved++;
        }
        if ($recent) {
            [$in, $inparams] = $DB->get_in_or_equal($recent, SQL_PARAMS_NAMED, 'r');
            foreach ($DB->get_records_select('logstore_standard_log', "courseid = :courseid AND eventname = :created " .
                    "AND contextlevel = :level AND contextinstanceid $in", $params + $inparams, 'id', 'id') as $log) {
                $DB->set_field('logstore_standard_log', 'timecreated', $now - mt_rand(26 * 60, 70 * 60) * 60,
                    ['id' => $log->id]);
                $moved++;
            }
        }
    }
    return "$moved entries dated in the last three days, $dropped lecture video entries left out";
});

// Every student has been working in both of their courses: in each, three of its activities opened over the past
// week (logged as "viewed", in Recently accessed items and the course's last access), the last one a few hours to a
// day and a half ago. So "Continue where you left off" (activity tracker) has something to resume in both courses,
// and the tracker's time this week, streaks and recently accessed list have data.
$step('Students: activities opened in both their courses (something to resume)', function () use ($courses, $now) {
    global $DB;
    $recentitems = $DB->get_manager()->table_exists('block_recentlyaccesseditems');
    $logstore = $DB->get_manager()->table_exists('logstore_standard_log');
    $views = 0;
    foreach ($courses as $i => $c) {
        $course = $c->course;
        $modinfo = get_fast_modinfo($course);
        // The course's activities a student opens: everything but the lecture videos, labels and subsections.
        $cms = [];
        foreach ($c->cms as $modname => $item) {
            $cmid = (int) ($item['instance']->cmid ?? 0);
            if ($cmid && !in_array($cmid, array_map('intval', $c->videos ?? []), true)
                    && !in_array($modname, ['label', 'subsection', 'qbank'], true)) {
                $cms[] = $cmid;
            }
        }
        if (!$cms) {
            continue;
        }
        foreach ($c->students as $n => $student) {
            // Three activities, the last one opened most recently: hours ago differ per student and course.
            $last = mt_rand(2, 36) * HOURSECS + mt_rand(0, 50) * MINSECS;
            $times = [$now - mt_rand(5, 6) * DAYSECS, $now - mt_rand(2, 4) * DAYSECS, $now - $last];
            foreach ($times as $k => $when) {
                $cmid = $cms[($n + 2 * $i + $k) % count($cms)];
                $cm = $modinfo->get_cm($cmid);
                if ($logstore) {
                    // The course page, then the activity a minute later, as core logs them (written directly with
                    // their time: the log store buffers events, so they could not be dated after triggering).
                    $coursecontext = context_course::instance($course->id);
                    $context = context_module::instance($cmid);
                    $base = ['crud' => 'r', 'edulevel' => \core\event\base::LEVEL_PARTICIPATING,
                        'userid' => $student->id, 'courseid' => $course->id, 'relateduserid' => null, 'anonymous' => 0,
                        'other' => 'N;', 'origin' => 'web', 'ip' => '127.0.0.1', 'realuserid' => null];
                    $DB->insert_record('logstore_standard_log', (object) ($base + [
                        'eventname' => '\core\event\course_viewed', 'component' => 'core', 'action' => 'viewed',
                        'target' => 'course', 'objecttable' => null, 'objectid' => null,
                        'contextid' => $coursecontext->id, 'contextlevel' => CONTEXT_COURSE,
                        'contextinstanceid' => $course->id, 'timecreated' => $when - MINSECS]));
                    $DB->insert_record('logstore_standard_log', (object) ($base + [
                        'eventname' => "\\mod_{$cm->modname}\\event\\course_module_viewed",
                        'component' => "mod_{$cm->modname}", 'action' => 'viewed', 'target' => 'course_module',
                        'objecttable' => $cm->modname, 'objectid' => $cm->instance,
                        'contextid' => $context->id, 'contextlevel' => CONTEXT_MODULE,
                        'contextinstanceid' => $cmid, 'timecreated' => $when]));
                }
                if ($recentitems) {
                    $item = ['userid' => $student->id, 'courseid' => $course->id, 'cmid' => $cmid];
                    if ($id = $DB->get_field('block_recentlyaccesseditems', 'id', $item)) {
                        $DB->set_field('block_recentlyaccesseditems', 'timeaccess', $when, ['id' => $id]);
                    } else {
                        $DB->insert_record('block_recentlyaccesseditems', (object) ($item + ['timeaccess' => $when]));
                    }
                }
                $views++;
            }
            $access = ['userid' => $student->id, 'courseid' => $course->id];
            if ($id = $DB->get_field('user_lastaccess', 'id', $access)) {
                $DB->set_field('user_lastaccess', 'timeaccess', $now - $last, ['id' => $id]);
            } else {
                $DB->insert_record('user_lastaccess', (object) ($access + ['timeaccess' => $now - $last]));
            }
            $DB->set_field_select('user', 'lastaccess', $now - $last, 'id = :id AND lastaccess < :t',
                ['id' => $student->id, 't' => $now - $last]);
        }
    }
    return "$views activities opened, in both courses of every student";
});

// Latest updates lists course work: new pages and resources, new quizzes and assignments, updated content, deadlines,
// quizzes opening and grades. Announcements and forum posts have the Announcements section of the Dashboard.
if (core_component::get_component_directory('block_courseupdates')) {
    set_config('types', 'newactivity,newresource,contentupdated,courseupdate,deadline,quizopened,gradeposted', 'block_courseupdates');
    cli_writeln('  OK    Latest updates shows new pages, quizzes, assignments and resources, updates and deadlines');
}

purge_caches(['courses' => true]);
if (core_component::get_component_directory('block_courseupdates')) {
    try {
        \cache::make('block_courseupdates', 'feed')->purge();
    } catch (\Throwable $e) {
        // Not installed yet on this site: nothing cached.
    }
}

// The admin accounts must be untouched.
$adminsafter = $DB->get_records_list('user', 'id', array_keys($adminsbefore), '', $adminfields);
foreach ($adminsbefore as $id => $before) {
    if ($before != ($adminsafter[$id] ?? null)) {
        $problems[] = "Admin account $before->username changed during seeding, check it";
    }
}
cli_writeln('Admin accounts: ' . ($adminsbefore == $adminsafter ? 'unchanged' : 'CHANGED, see below'));

cli_writeln('');
if ($problems) {
    cli_writeln('Some items were skipped:');
    foreach ($problems as $problem) {
        cli_writeln("  - $problem");
    }
}
cli_writeln("Seeding of $site finished successfully.");
cli_writeln("All new accounts use the password: $password");
foreach ($staff as $rolekey => $people) {
    $label = $teacherroles ? $rolenames[$teacherroleids[$rolekey]] : 'Faculty';
    cli_writeln("$label: " . implode(', ', array_map(fn($u) => $u->username, $people)));
}
cli_writeln('Students: ' . implode(', ', array_map(fn($u) => $u->username, $allstudents)));
foreach ($learners as $shortname => $group) {
    cli_writeln($rolenames[$studentroleids[$shortname]] . ': ' . implode(', ', array_map(fn($u) => $u->username, $group)));
}
foreach ($siteaccounts as $kind => $user) {
    cli_writeln(($kind === 'admin' ? 'Site administrator' : 'Manager') . ": $user->username");
}
cli_writeln('Lecture videos: ' . ($videosample ? 'a short sample clip (put .mp4 files in samples/videos for ' .
    'real lectures)' : count($videofiles) . " file(s) from $videodir"));
cli_writeln('Courses: ' . implode(', ', array_map(fn($c) => "{$c->course->fullname} ({$c->course->shortname})", $courses)));
