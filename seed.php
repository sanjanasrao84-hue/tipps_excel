<?php
// Adds a new batch of realistic demo data to one site every time it runs:
//   - 10 students and 10 faculty with real-looking names, cities and departments,
//   - 3 courses (2, 3 and 4 sections) picked from a catalogue of real subjects, each holding one of every activity
//     and resource offered in "Add an activity or resource", named and filled for its topic,
//   - content inside them: announcements, forum discussions and replies, book chapters, glossary terms, quiz questions,
//     assignment submissions and grades, calendar events,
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
        'help' => false],
    ['h' => 'help']
);
if ($unrecognised) {
    cli_error('Unknown option: ' . implode(', ', $unrecognised));
}
if ($options['help']) {
    echo "Adds 10 students, 10 faculty, 3 courses with content, subscription plans, subscribers and payments.\n" .
        "Usage: php seed.php [--reset] [--password=<password>] [--seed=<number>] [--adminrole=teacher|student|none]\n" .
        "       (TENANT=<slug> for a tenant)\n" .
        "--reset wipes the site first (cleanup.php), so every developer ends up with the same data.\n" .
        "--courses=PSY101,PSY210,PSY180: the three catalogue courses to create, by code (default: the next three\n" .
        "  not on the site yet). Gives each tenant its own subjects (seedtenants.php).\n" .
        "--adminrole: how the admin joins the new courses (default teacher), so the admin login shows the data too.\n";
    exit(0);
}

$adminrolename = (string) $options['adminrole'];
if (!in_array($adminrolename, ['teacher', 'student', 'none'], true)) {
    cli_error('--adminrole must be teacher, student or none');
}

$site = getenv('TENANT') ?: '(main site)';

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

// ---------------------------------------------------------------------------------------------------------------
// People.
// ---------------------------------------------------------------------------------------------------------------

cli_writeln('People');
$students = [];
for ($n = 1; $n <= 10; $n++) {
    $students[] = $makeperson();
}
cli_writeln('  OK    10 students: ' . implode(', ', array_map(fn($u) => fullname($u) . " ($u->username)", $students)));

$faculty = [];
for ($n = 1; $n <= 10; $n++) {
    $faculty[] = $makeperson();
}
cli_writeln('  OK    10 faculty: ' . implode(', ', array_map(fn($u) => fullname($u) . " ($u->username)", $faculty)));

// Faculty role: through the role request flow when local_rolerequest is installed, otherwise assigned directly.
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
    $courses[] = (object) ['course' => $course, 'sections' => array_slice($sections, 0, $numsections),
        'link' => $link, 'summary' => $summary, 'cms' => []];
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
cli_writeln('Activities (' . implode(', ', $modules) . ')');

// Name and settings of each activity type, from the section it sits in.
$activity = function (string $modname, string $topic, stdClass $c) use ($para, $now): array {
    $lc = core_text::strtolower($topic);
    $intro = fn(string $text) => ['intro' => $para($text), 'introformat' => FORMAT_HTML];
    return match ($modname) {
        'assign' => ['name' => "Assignment: $topic case study", 'duedate' => $now + 14 * DAYSECS,
            'allowsubmissionsfromdate' => $now, 'grade' => 100, 'assignsubmission_onlinetext_enabled' => 1]
            + $intro("Write 500 to 800 words applying what you learned about $lc to a real situation you have seen."),
        'quiz' => ['name' => "Quiz: $topic", 'timeclose' => $now + 21 * DAYSECS, 'grade' => 10]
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
        'workshop' => ['name' => "Peer review: $topic"] + $intro("Submit a short piece on $lc and review two classmates' work."),
        'data' => ['name' => "Resource bank: $topic"] + $intro("Add useful articles and videos on $lc."),
        'folder' => ['name' => "Slides and handouts: $topic"] + $intro("Slides and handouts from the $lc session."),
        'resource' => ['name' => "Lecture notes: $topic (PDF)"] + $intro("Printable notes on $lc."),
        'scorm' => ['name' => "Interactive module: $topic"] + $intro("A self-paced interactive module on $lc."),
        'imscp' => ['name' => "Content package: $topic"] + $intro("Packaged learning content on $lc."),
        'h5pactivity' => ['name' => "Interactive exercise: $topic"] + $intro("Practise $lc with an interactive exercise."),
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
        try {
            if (file_exists("$CFG->dirroot/mod/$modname/tests/generator/lib.php")) {
                $instance = $gen->create_module($modname, $record);
            } else {
                $instance = create_module((object) ($record + ['modulename' => $modname]));
                $instance->cmid = $instance->coursemodule;
            }
            $c->cms[$modname] = ['instance' => $instance, 'topic' => $topic];
            $added++;
        } catch (\Throwable $e) {
            $skipped[] = $modname;
            $problems[] = "$modname in {$c->course->shortname}: " . $e->getMessage();
        }
    }
    cli_writeln("  OK    {$c->course->shortname}: $added activities" . ($skipped ? ', skipped ' . implode(', ', $skipped) : ''));
}

// ---------------------------------------------------------------------------------------------------------------
// Teachers, plans, subscribers and payments.
// ---------------------------------------------------------------------------------------------------------------

cli_writeln('Teaching');
// Course 1: four teachers, course 2: three, course 3: three; the first of each is the lead.
$teaching = [[0, 1, 2, 3], [4, 5, 6], [7, 8, 9]];
foreach ($courses as $i => $c) {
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

    // Who buys what: [student index, plan, duration option index, days ago].
    $purchases = [[0, 'course', 0, 2], [1, 'course', 1, 6], [2, 'course', 0, 11], [3, 'course', 0, 19],
        [4, 'bundle', 0, 3], [5, 'bundle', 1, 9], [6, 'bundle', 0, 24], [7, 'all', 0, 1], [8, 'all', 1, 15],
        [9, 'ta', 0, 5]];
    $lmspay = $DB->get_manager()->table_exists('paygw_lmspay_order');
    $paid = 0;
    foreach ($purchases as [$s, $plankey, $priceindex, $daysago]) {
        if (empty($plans[$plankey]) || !$accountid) {
            continue;
        }
        $step(fullname($students[$s]) . ' subscribed', function () use ($students, $s, $plans, $plankey, $priceindex,
                $daysago, $accountid, $methods, $lmspay, $now, $pm, &$paid) {
            global $DB;
            $prices = array_values($pm::get_prices((int) $plans[$plankey]));
            $price = $prices[$priceindex] ?? $prices[0];
            $user = $students[$s];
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
    if ($lmspay && !empty($plans['course'])) {
        $step('Pending and failed payment attempts', function () use ($students, $plans, $pm, $now) {
            global $DB;
            $price = array_values($pm::get_prices((int) $plans['course']))[0];
            foreach ([[$students[8], 'pending', 'upi', 'BHIM UPI'], [$students[3], 'rejected', 'card', 'RuPay ending 3388']]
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

// Make sure every student can reach every course (subscriptions cover most; enrol directly where they do not).
$enrolled = 0;
foreach ($courses as $c) {
    $context = context_course::instance($c->course->id);
    foreach ($students as $user) {
        if (!is_enrolled($context, $user, '', true)) {
            $gen->enrol_user($user->id, $c->course->id, $studentrole);
            $enrolled++;
        }
    }
}
if ($enrolled) {
    cli_writeln("  OK    $enrolled direct enrolments for students without a subscription to the course");
}

// ---------------------------------------------------------------------------------------------------------------
// Course content.
// ---------------------------------------------------------------------------------------------------------------

$forumgen = $gen->get_plugin_generator('mod_forum');
foreach ($courses as $c) {
    $course = $c->course;
    $teacher = $c->teacher;
    cli_writeln("Content in $course->shortname");

    $step('Announcements', function () use ($course, $teacher, $c, $forumgen, $para, $now) {
        $news = forum_get_course_forum($course->id, 'news');
        $topic1 = $c->sections[0][0];
        $posts = [
            ["Welcome to $course->fullname", $para("Dear learners,", "Welcome to $course->fullname! " . $c->summary,
                "Start with the section \"$topic1\" and introduce yourself in the discussion forum this week.",
                "Best wishes,<br>" . fullname($teacher))],
            ['Live class schedule', $para("Our live classes run every Tuesday and Thursday at 7:00 pm IST.",
                "The joining link is in each section. Recordings are uploaded within 24 hours.")],
            ['Assignment deadline reminder', $para("A reminder that the first assignment is due on " .
                userdate($now + 14 * DAYSECS, '%d %B %Y') . ". Submit early if you can, and ask in the forum if anything is unclear.")],
        ];
        foreach ($posts as $i => [$subject, $message]) {
            $forumgen->create_discussion(['course' => $course->id, 'forum' => $news->id, 'userid' => $teacher->id,
                'name' => $subject, 'subject' => $subject, 'message' => $message, 'messageformat' => FORMAT_HTML,
                'timemodified' => $now - (count($posts) - $i) * DAYSECS]);
        }
        return count($posts) . ' posts by ' . fullname($teacher);
    });

    if (isset($c->cms['forum'])) {
        $step('Forum discussions and replies', function () use ($course, $c, $students, $teacher, $forumgen, $para) {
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
                foreach ([[$students[($t + 3) % 10], "Thanks for sharing! I had the same thought while reading this week's material."],
                          [$teacher, "Good point. We will discuss this with examples in the next live class."]] as [$by, $text]) {
                    $forumgen->create_post(['discussion' => $discussion->id, 'userid' => $by->id,
                        'parent' => $discussion->firstpost, 'subject' => "Re: $subject", 'message' => $para($text),
                        'messageformat' => FORMAT_HTML]);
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

purge_caches(['courses' => true]);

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
cli_writeln('Courses: ' . implode(', ', array_map(fn($c) => "{$c->course->fullname} ({$c->course->shortname})", $courses)));
