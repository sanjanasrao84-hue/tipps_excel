<?php
// Psychiatry department demo for one site: 3 courses with content, Practitioners, Psychologists and PG students, a
// site administrator and a Manager, course levels and one subscription plan per course, so My courses shows each
// role its own recommendations (theme_eadtraining\local\home_feed::for_role()).
//
//   Courses (category "Psychiatry"), each with 3 sections of pages, an assignment, a quiz, a link and 2 announcements:
//     PSYC310 Foundations of Clinical Psychiatry      level 1 (PG Resident / Exam Aspirant)
//     PSYC320 Psychopharmacology in Practice           level 2 (Practicing Psychiatrist)
//     PSYC330 Psychotherapy Skills: CBT, DBT and ACT   level 3 (Psychologist / Therapist)
//   Enrolments (the roles are the Teacher roles under these names, local_rolerequest\teacher_roles):
//     PSYC310: Practitioners and Psychologists, PSYC320: Practitioners, PSYC330: Psychologists.
//     PG students: in no course (signed up as Student, so My courses recommends the level 1 course to them).
//   Plans (single course, two roles each): PSYC310 PG + Psychologist, PSYC320 Practitioner + Psychologist,
//     PSYC330 Psychologist + Practitioner.
//   Site administrator and Manager: enrolled in every course of the site (local_rolerequest\staff_enrolment).
// So on My courses: PG students get PSYC310, Practitioners PSYC330, Psychologists PSYC320.
//
// Names come from a fixed random seed (same usernames on every machine). Emails are <username>@example.com and the
// course codes are listed in unseed.php, so `php unseed.php --yes` removes all of it (cleanup.php too).
//
//   php seedpsychiatry.php [--people=5] [--password=Admin@123]
//   php tenants.php each seedpsychiatry.php          every site

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');
require_once($CFG->dirroot . '/user/profile/lib.php');

[$options, $unrecognised] = cli_get_params(
    ['people' => 5, 'password' => 'Admin@123', 'seed' => 20261222, 'help' => false],
    ['h' => 'help']
);
if ($options['help']) {
    cli_writeln("Psychiatry department demo: 3 courses, Practitioners, Psychologists, PG students, an admin and a Manager.\n\n" .
        "php seedpsychiatry.php [--people=5] [--password=Admin@123]\n" .
        "--people: how many of each role (1-10). Remove it all with php unseed.php --yes.");
    exit(0);
}
$people = max(1, min(10, (int) $options['people']));
$password = (string) $options['password'];
$site = getenv('TENANT') ?: '(main site)';

set_exception_handler(function (\Throwable $e) use ($site) {
    fwrite(STDERR, "Psychiatry seeding of $site FAILED: " . $e->getMessage() . "\n");
    exit(1);
});

\core\session\manager::set_user(get_admin());
core_php_time_limit::raise();
raise_memory_limit(MEMORY_HUGE);
mt_srand((int) $options['seed']);

$gen = \core\test\phpunit\phpunit_util::get_data_generator();
$now = time();
$month = date('Ym', $now);
$system = context_system::instance();

cli_writeln("Psychiatry seeding of $site started ({$CFG->wwwroot})");

// ---------------------------------------------------------------------------------------------------------------
// The courses.
// ---------------------------------------------------------------------------------------------------------------

$catalogue = [
    'PSYC310' => [
        'name' => 'Foundations of Clinical Psychiatry',
        'level' => 1,
        'tags' => ['Psychiatry', 'Assessment', 'Exam preparation'],
        'summary' => 'History taking, mental state examination, diagnosis with ICD-11 and DSM-5-TR, and risk assessment: ' .
            'the core of clinical psychiatry for postgraduate residents and exam aspirants (MD, DNB, DPM).',
        'sections' => [
            ['Psychiatric interview and mental state examination', 'Structure of the psychiatric interview, building ' .
                'rapport, and recording appearance, behaviour, speech, mood, thought, perception, cognition and insight.'],
            ['Classification and diagnosis', 'How ICD-11 and DSM-5-TR organise mental disorders, differential diagnosis ' .
                'and the common pitfalls in examinations.'],
            ['Risk assessment and emergencies', 'Assessing suicide and violence risk, the agitated patient, and the legal ' .
                'framework of the Mental Healthcare Act 2017.'],
        ],
        'assign' => 'Case write-up: mental state examination',
        'quiz' => 'Viva practice: core concepts',
        'url' => ['ICD-11 for Mortality and Morbidity Statistics', 'https://icd.who.int/browse/2024-01/mms/en'],
        'posts' => [
            ['OSCE practice sessions this month', 'Weekly OSCE practice starts this Saturday. Bring your stethoscope and a ' .
                'case you saw this week.'],
            ['Mock viva schedule published', 'The mock viva slots for the coming exam are in the course calendar. Book ' .
                'yours before Friday.'],
        ],
        'plan' => ['pg', 'psychologist'],
        'prices' => [['durationdays' => 90, 'amount' => 1499], ['durationdays' => 365, 'amount' => 4999]],
    ],
    'PSYC320' => [
        'name' => 'Psychopharmacology in Practice',
        'level' => 2,
        'tags' => ['Psychiatry', 'Psychopharmacology', 'CME'],
        'summary' => 'Point-of-care prescribing for practising psychiatrists: antidepressants, antipsychotics, mood ' .
            'stabilisers, side effects and monitoring, special populations, and newer treatments such as ketamine and rTMS.',
        'sections' => [
            ['Antidepressants and anxiolytics', 'Choosing and switching antidepressants, managing side effects, and when ' .
                'to use benzodiazepines safely.'],
            ['Antipsychotics and mood stabilisers', 'Typical and atypical antipsychotics, metabolic monitoring, lithium ' .
                'and valproate levels, and clozapine safety.'],
            ['Special populations and new treatments', 'Prescribing in pregnancy, older adults and children, and the ' .
                'evidence for ketamine, esketamine and rTMS.'],
        ],
        'assign' => 'Prescription review: a complex case',
        'quiz' => 'Drug interactions self-test',
        'url' => ['NICE guidance on depression in adults', 'https://www.nice.org.uk/guidance/ng222'],
        'posts' => [
            ['Live CME: managing treatment-resistant depression', 'Join the live CME session on treatment-resistant ' .
                'depression next Wednesday at 7:00 pm IST. CME points are given for attendance.'],
            ['Updated lithium monitoring chart', 'The lithium monitoring chart in section 2 has been updated with the ' .
                'latest recommendations.'],
        ],
        'plan' => ['practitioner', 'psychologist'],
        'prices' => [['durationdays' => 90, 'amount' => 1999], ['durationdays' => 365, 'amount' => 6999]],
    ],
    'PSYC330' => [
        'name' => 'Psychotherapy Skills: CBT, DBT and ACT',
        'level' => 3,
        'tags' => ['Psychology', 'Psychotherapy', 'CBT'],
        'summary' => 'Applied psychotherapy for psychologists and therapists: case formulation, cognitive behavioural ' .
            'therapy, dialectical behaviour therapy and acceptance and commitment therapy, with role-play videos and ' .
            'client worksheets.',
        'sections' => [
            ['Case formulation', 'The five Ps of formulation, sharing a formulation with the client, and setting goals ' .
                'together.'],
            ['Cognitive behavioural therapy', 'Thought records, behavioural experiments and activity scheduling for ' .
                'depression and anxiety.'],
            ['DBT and ACT skills', 'Distress tolerance and emotion regulation skills, values work and defusion ' .
                'exercises.'],
        ],
        'assign' => 'Formulation of a practice case',
        'quiz' => 'Therapy techniques check',
        'url' => ['Beck Institute resources', 'https://beckinstitute.org/'],
        'posts' => [
            ['Role-play videos added', 'Three new role-play videos on thought records are now in section 2.'],
            ['Peer supervision group', 'A fortnightly peer supervision group starts next week. Sign up in the forum.'],
        ],
        'plan' => ['psychologist', 'practitioner'],
        'prices' => [['durationdays' => 90, 'amount' => 1799], ['durationdays' => 365, 'amount' => 5999]],
    ],
];

foreach (array_keys($catalogue) as $code) {
    if ($DB->record_exists('course', ['shortname' => "$code-$month"])) {
        cli_error("$code-$month already exists on $site: remove the demo first with php unseed.php --yes.");
    }
}

// ---------------------------------------------------------------------------------------------------------------
// Roles.
// ---------------------------------------------------------------------------------------------------------------

if (class_exists('\local_rolerequest\teacher_roles')) {
    \local_rolerequest\teacher_roles::ensure();
}
$roleid = function (string $shortname) use ($DB): int {
    $id = (int) $DB->get_field('role', 'id', ['shortname' => $shortname]);
    if (!$id) {
        cli_error("There is no role '$shortname' on this site: run admin/cli/upgrade.php first.");
    }
    return $id;
};
// PG (Postgraduate): a learner role with Student's permissions, created as seed.php --studentroles=pg does.
if (!$DB->record_exists('role', ['shortname' => 'pg'])) {
    $pgid = create_role('PG (Postgraduate)', 'pg', 'A learner role with the same permissions as Student.', 'student');
    reset_role_capabilities($pgid);
    set_role_contextlevels($pgid, get_default_contextlevels('student'));
    foreach (['manager', 'editingteacher', 'teacher'] as $archetype) {
        foreach ($DB->get_fieldset_select('role', 'id', 'archetype = ?', [$archetype]) as $fromid) {
            core_role_set_assign_allowed((int) $fromid, $pgid);
            core_role_set_view_allowed((int) $fromid, $pgid);
        }
    }
    cli_writeln('  OK    Role created: PG (Postgraduate), like Student');
}
$roles = [
    'practitioner' => $roleid('practitioner'),
    'psychologist' => $roleid('psychologist'),
    'pg' => $roleid('pg'),
    'manager' => $roleid('manager'),
];

// ---------------------------------------------------------------------------------------------------------------
// People.
// ---------------------------------------------------------------------------------------------------------------

$firstnames = ['Aarav', 'Ananya', 'Vihaan', 'Diya', 'Arjun', 'Isha', 'Kabir', 'Meera', 'Rohan', 'Saanvi', 'Aditya',
    'Priya', 'Karthik', 'Nisha', 'Siddharth', 'Kavya', 'Rahul', 'Pooja', 'Vikram', 'Sneha', 'Aryan', 'Lakshmi',
    'Nikhil', 'Divya', 'Harsh', 'Shreya', 'Manish', 'Neha', 'Varun', 'Aishwarya', 'Rajesh', 'Swati', 'Deepak',
    'Anjali', 'Suresh', 'Tanvi', 'Amit', 'Riya', 'Pranav', 'Bhavna'];
$lastnames = ['Sharma', 'Iyer', 'Reddy', 'Patel', 'Nair', 'Gupta', 'Rao', 'Menon', 'Kulkarni', 'Singh', 'Das',
    'Mehta', 'Joshi', 'Pillai', 'Chatterjee', 'Bhat', 'Verma', 'Shetty', 'Desai', 'Kapoor', 'Naidu', 'Banerjee',
    'Hegde', 'Agarwal', 'Krishnan', 'Mishra', 'Saxena', 'Chopra', 'Shenoy', 'Gowda'];
$cities = ['Bengaluru', 'Mumbai', 'Chennai', 'Hyderabad', 'Pune', 'New Delhi', 'Kolkata', 'Mysuru', 'Kochi'];

// "I am signing up as" (local_rolerequest): how My courses knows the role of someone who is in no course yet.
$signupfield = class_exists('\local_rolerequest\manager') ? \local_rolerequest\manager::ensure_profile_field() : 0;

$usednames = [];
$makeperson = function (string $department, string $signupas = '') use ($gen, $password, $firstnames, $lastnames, $cities,
        &$usednames, $signupfield) {
    global $DB, $CFG;
    for ($try = 0; $try < 200; $try++) {
        $first = $firstnames[array_rand($firstnames)];
        $last = $lastnames[array_rand($lastnames)];
        if (!isset($usednames["$first $last"]) && !$DB->record_exists('user', ['firstname' => $first, 'lastname' => $last,
                'deleted' => 0])) {
            break;
        }
    }
    $usednames["$first $last"] = true;
    $base = core_text::strtolower(clean_param("$first.$last", PARAM_USERNAME));
    $username = $base;
    for ($n = 2; $DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]); $n++) {
        $username = $base . $n;
    }
    $user = $gen->create_user([
        'username' => $username, 'password' => $password, 'firstname' => $first, 'lastname' => $last,
        'email' => "$username@example.com", 'city' => $cities[array_rand($cities)], 'country' => 'IN',
        'institution' => 'TIPPS Excel Academy', 'department' => $department, 'auth' => 'manual',
    ]);
    if ($signupfield && $signupas !== '') {
        $DB->insert_record('user_info_data', (object) ['userid' => $user->id, 'fieldid' => $signupfield,
            'data' => $signupas, 'dataformat' => 0]);
    }
    return $user;
};

cli_writeln('People');
$groups = [
    'practitioner' => ['Practitioners', 'Psychiatry', 'Practitioner'],
    'psychologist' => ['Psychologists', 'Clinical Psychology', 'Psychologist'],
    'pg' => ['PG students', 'Psychiatry (PG)', 'Student'],
];
$users = [];
foreach ($groups as $key => [$label, $department, $signupas]) {
    for ($i = 0; $i < $people; $i++) {
        $users[$key][] = $makeperson($department, $signupas);
    }
    cli_writeln("  OK    $people $label: " . implode(', ', array_map(fn($u) => $u->username, $users[$key])));
}
// The site administrator is marked with the ID number seed-siteadmin, so cleanup.php and unseed.php remove it.
$siteadmin = $makeperson('Administration');
$DB->set_field('user', 'idnumber', 'seed-siteadmin', ['id' => $siteadmin->id]);
set_config('siteadmins', $CFG->siteadmins . ',' . $siteadmin->id);
$manager = $makeperson('Management');
role_assign($roles['manager'], $manager->id, $system->id);
cli_writeln("  OK    Site administrator: $siteadmin->username, Manager: $manager->username");

// ---------------------------------------------------------------------------------------------------------------
// Courses, content and enrolments.
// ---------------------------------------------------------------------------------------------------------------

$category = $DB->get_record('course_categories', ['name' => 'Psychiatry', 'parent' => 0]);
$category = $category ? core_course_category::get($category->id) : core_course_category::create(['name' => 'Psychiatry',
    'description' => 'Department of Psychiatry: clinical psychiatry, psychopharmacology and psychotherapy.']);

$para = fn(string ...$texts) => implode('', array_map(fn($t) => html_writer::tag('p', $t), $texts));
$enrolments = [
    'PSYC310' => ['practitioner', 'psychologist'],
    'PSYC320' => ['practitioner'],
    'PSYC330' => ['psychologist'],
];
$courses = [];
cli_writeln('Courses');
foreach ($catalogue as $code => $c) {
    $course = $gen->create_course([
        'fullname' => $c['name'], 'shortname' => "$code-$month", 'category' => $category->id,
        'summary' => $para($c['summary']), 'summaryformat' => FORMAT_HTML, 'format' => 'topics',
        'numsections' => count($c['sections']), 'startdate' => usergetmidnight($now - 7 * DAYSECS), 'enablecompletion' => 1,
    ]);
    $courses[$code] = $course;
    $context = context_course::instance($course->id);
    core_tag_tag::set_item_tags('core', 'course', $course->id, $context, $c['tags']);

    foreach ($c['sections'] as $i => [$title, $text]) {
        $DB->set_field('course_sections', 'name', $title, ['course' => $course->id, 'section' => $i + 1]);
        $gen->create_module('page', ['course' => $course->id, 'section' => $i + 1, 'name' => "Reading: $title",
            'intro' => $para($text), 'content' => $para($text, 'Read this before the live session, and note one ' .
            'question to discuss with your group.'), 'contentformat' => FORMAT_HTML]);
    }
    rebuild_course_cache($course->id, true);
    $gen->create_module('assign', ['course' => $course->id, 'section' => 2, 'name' => $c['assign'],
        'intro' => $para('Submit a short write-up (500 to 800 words). It is reviewed within a week.'),
        'duedate' => $now + 10 * DAYSECS, 'assignsubmission_onlinetext_enabled' => 1]);
    $gen->create_module('quiz', ['course' => $course->id, 'section' => 3, 'name' => $c['quiz'],
        'intro' => $para('Ten questions on the topics of this course. Two attempts allowed.'), 'attempts' => 2]);
    $gen->create_module('url', ['course' => $course->id, 'section' => 1, 'name' => $c['url'][0],
        'externalurl' => $c['url'][1], 'intro' => $para('Reference for this course.')]);

    // Enrolments: the roles of the course, then two announcements by its first teacher.
    $teachers = [];
    foreach ($enrolments[$code] as $key) {
        foreach ($users[$key] as $user) {
            $gen->enrol_user($user->id, $course->id, $roles[$key], 'manual');
            $teachers[] = $user;
        }
    }
    $news = forum_get_course_forum($course->id, 'news');
    $forumgen = $gen->get_plugin_generator('mod_forum');
    foreach ($c['posts'] as $i => [$subject, $message]) {
        $forumgen->create_discussion(['course' => $course->id, 'forum' => $news->id, 'userid' => $teachers[0]->id,
            'name' => $subject, 'subject' => $subject, 'message' => $para($message), 'messageformat' => FORMAT_HTML,
            'timemodified' => $now - (2 - $i) * DAYSECS, 'mailed' => 1]);
    }
    $names = implode(' and ', array_map(fn($key) => $groups[$key][0], $enrolments[$code]));
    cli_writeln("  OK    $code-$month {$c['name']}: 3 sections, assignment, quiz, link, 2 announcements; $names enrolled");
}

// Site administrators and Managers in every course of the site.
if (class_exists('\local_rolerequest\staff_enrolment')) {
    $added = \local_rolerequest\staff_enrolment::sync_all();
    cli_writeln("  OK    Site administrators and Managers enrolled in every course ($added new enrolments)");
} else {
    foreach ($courses as $course) {
        foreach (array_merge(array_keys(get_admins()), [$manager->id]) as $userid) {
            if (!is_enrolled(context_course::instance($course->id), $userid)) {
                $gen->enrol_user($userid, $course->id, $roles['manager'], 'manual');
            }
        }
    }
    cli_writeln('  OK    Site administrators and the Manager enrolled in the 3 courses');
}

// ---------------------------------------------------------------------------------------------------------------
// Course levels and plans.
// ---------------------------------------------------------------------------------------------------------------

if (class_exists('\theme_eadtraining\local\course_levels')) {
    $levelids = array_column(\theme_eadtraining\local\course_levels::levels(), 'id');
    $posted = [];
    foreach ($catalogue as $code => $c) {
        if (in_array($c['level'], $levelids)) {
            $posted[$courses[$code]->id] = $c['level'];
        }
    }
    \theme_eadtraining\local\course_levels::save_courses($posted, array_fill_keys(array_keys($posted), 1));
    cli_writeln('  OK    Course levels: ' . count($posted) . ' courses placed (Appearance > Course levels)');
} else {
    cli_writeln('  SKIP  Course levels: theme_eadtraining is not installed');
}

if (class_exists('\local_lmssub\plan_manager')) {
    $pm = '\local_lmssub\plan_manager';
    $rolenames = role_get_names($system, ROLENAME_ALIAS, true);
    foreach ($catalogue as $code => $c) {
        $planroles = array_map(fn($key) => $roles[$key], $c['plan']);
        $name = "Single course: {$c['name']} (" . implode(' + ', array_map(fn($id) => $rolenames[$id], $planroles)) . ')';
        $pm::save_plan((object) ['name' => $name, 'description' => $c['summary'], 'type' => $pm::TYPE_COURSE,
            'active' => 1, 'devicelimit' => 2, 'gracedays' => 5, 'autorenew' => 0, 'roleids' => $planroles,
            'prices' => $c['prices'], 'courses' => [$courses[$code]->id]]);
        cli_writeln("  OK    Plan \"$name\"");
    }
} else {
    cli_writeln('  SKIP  Plans: local_lmssub is not installed');
}

purge_caches(['courses' => true]);

cli_writeln('');
cli_writeln("Psychiatry seeding of $site finished. Password of every new account: $password");
foreach ($groups as $key => [$label]) {
    cli_writeln("$label: " . implode(', ', array_map(fn($u) => $u->username, $users[$key])));
}
cli_writeln("Site administrator: $siteadmin->username   Manager: $manager->username");
cli_writeln('My courses recommends: PG students PSYC310, Practitioners PSYC330, Psychologists PSYC320.');
