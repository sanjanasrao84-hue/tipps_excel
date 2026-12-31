<?php
// The course "Feeds" with 10 feeds (2 each: blog, video, link, case study, text update), its monthly plan "Channel
// subscription", and that subscription for the people already on the site who are students only. The subscription enrols
// them in the course as Student.
//
//   php seedfeedscourse.php                       shows what it would do and who would be enrolled, changes nothing
//   php seedfeedscourse.php --yes                 does it
//   --price=200                                   rupees per month, for a new plan (default 200)
//   --days=30                                     how long the students' subscription lasts (default 30)
//   TENANT=<slug> php seedfeedscourse.php         a tenant
//   php tenants.php each seedfeedscourse.php      every site
//
// Student only: the only role they hold anywhere on the site is Student, or they hold none yet and signed up as Student.
// Not: administrators, suspended or unconfirmed accounts, and anyone who signed up as something else.
// Only administrators can add or change the feeds: in this course that is taken from every role, the Manager's too.
// The subscriptions are granted (source: admin): no payment is made up, no email is sent by this run.
// Run again it adds only what is missing: new students get the subscription, those who had it are left as they are.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/resourcelib.php');
require_once($CFG->dirroot . '/course/lib.php');

use local_lmssub\plan_manager;
use local_lmssub\subscription_manager;

const FEEDS_SHORTNAME = 'FEEDS';
const FEEDS_IDNUMBER = 'feeds-course';   // Marks the course as this script's; local_editorial\system_updates knows it by this.
const FEEDS_PLAN = 'Channel subscription';
const FEEDS_MONTH = 30;                  // "Monthly" on the plan form.

[$options, $unknown] = cli_get_params(['yes' => false, 'price' => 200, 'days' => FEEDS_MONTH]);
if ($unknown) {
    cli_error('Unknown option: ' . implode(' ', $unknown));
}
$days = (int) $options['days'];
if ($days < 1 || !is_numeric($options['price']) || $options['price'] <= 0) {
    cli_error('--days and --price must be above 0');
}
$site = getenv('TENANT') ?: '(main site)';
cli_writeln("\nSite: $site  {$CFG->wwwroot}");
set_exception_handler(function (\Throwable $e) use ($site) {
    fwrite(STDERR, "Feeds course on $site FAILED: " . $e->getMessage() . "\nIt can be run again: it goes on where it stopped.\n");
    exit(1);
});
if (!class_exists(plan_manager::class) || !get_config('local_lmssub', 'version') || !enrol_get_plugin('lmssub')) {
    cli_error('The subscription plugins (local_lmssub, enrol_lmssub) are not installed: run admin/cli/upgrade.php first.');
}
$studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);

$para = fn(string ...$texts) => implode('', array_map(fn($t) => html_writer::tag('p', $t), $texts));
// Section => feeds: title, short text, then the paragraphs of a page or the address of a video or link.
$feeds = [
    'Blogs' => [
        ['Recent trends in psychiatry: care that starts online', 'What video consultations changed, and what they did not.', [
            'Video consultations have become a normal part of follow-up care in many clinics. They save travel and make it easier ' .
                'to keep appointments.',
            'They suit some situations better than others. A first assessment, a crisis or a physical examination often still ' .
                'needs a visit in person.',
            'Before the first online session, agree on privacy, on what happens if the connection drops, and on whom to call in ' .
                'an emergency.']],
        ['Why sleep belongs in every first interview', 'Three questions that take one minute.', [
            'Poor sleep can come before, with or after a change in mood. It is easy to miss when nobody asks.',
            'Ask when the person goes to bed, how long it takes to fall asleep, and how they feel in the morning.',
            'The answers often point to the next question, and give a simple way to follow progress later.']],
    ],
    'Videos' => [
        ['I had a black dog, his name was depression', 'A short animated film by the World Health Organization.',
            'https://www.youtube.com/watch?v=XiCrniLQGYc'],
        ['Living with a black dog', 'By the World Health Organization, for those who care for someone with depression.',
            'https://www.youtube.com/watch?v=2VRRx7Mtep8'],
    ],
    'Links' => [
        ['WHO: depression', 'Key facts and publications of the World Health Organization.',
            'https://www.who.int/health-topics/depression'],
        ['NIMH: schizophrenia', 'Overview, signs and treatments, by the National Institute of Mental Health (USA).',
            'https://www.nimh.nih.gov/health/topics/schizophrenia'],
    ],
    'Case studies' => [
        ['Case study: low mood after a change of shifts', 'An invented case for teaching.', [
            'This case is invented for teaching.',
            'A shift worker reports low mood, poor sleep and trouble concentrating since moving to night shifts two months ago.',
            'Questions: Which parts of the history would you explore first? What would you ask about sleep? Which physical ' .
                'causes would you want to rule out?']],
        ['Case study: worry that will not switch off', 'An invented case for teaching.', [
            'This case is invented for teaching.',
            'A university student describes constant worry about many everyday things, tense shoulders and restless nights for ' .
                'most of the past year.',
            'Questions: How would you tell this from ordinary exam stress? What would you ask about safety? How would you explain ' .
                'the next steps to the student?']],
    ],
    'Text updates' => [
        ['Reading tip: start with who was left out', 'One habit for reading research.', [
            'Before the results of a paper, read who was left out of the study. It tells you which of your patients it is about.']],
        ['Practice tip: end with a summary', 'A small step at the end of each session.', [
            'In the last two minutes, ask the person to say in their own words what was agreed. It shows at once what was not clear.']],
    ],
];

// ---------------------------------------------------------------------------------------------------------------
// Who is a student only.
// ---------------------------------------------------------------------------------------------------------------

$held = [];
$rows = $DB->get_recordset_sql(
    "SELECT DISTINCT ra.userid, r.shortname
       FROM {role_assignments} ra
       JOIN {role} r ON r.id = ra.roleid
      WHERE r.shortname NOT IN ('user', 'guest', 'frontpage', 'articlewriter')");
foreach ($rows as $row) {
    $held[(int) $row->userid][] = $row->shortname;
}
$rows->close();
$signups = $DB->get_records_sql_menu(
    "SELECT d.userid, d.data
       FROM {user_info_data} d
       JOIN {user_info_field} f ON f.id = d.fieldid
      WHERE f.shortname = ?", ['signupas']);
$students = [];
foreach ($DB->get_records('user', ['deleted' => 0, 'suspended' => 0, 'confirmed' => 1], 'username', 'id, username') as $user) {
    if (is_siteadmin($user->id) || isguestuser($user->id)) {
        continue;
    }
    $signup = core_text::strtolower(trim((string) ($signups[$user->id] ?? '')));
    $roles = $held[(int) $user->id] ?? [];
    if ($roles === ['student'] ? in_array($signup, ['', 'student', 'other'], true) : (!$roles && $signup === 'student')) {
        $students[(int) $user->id] = $user->username;
    }
}

// ---------------------------------------------------------------------------------------------------------------
// What is there already.
// ---------------------------------------------------------------------------------------------------------------

$course = $DB->get_record('course', ['shortname' => FEEDS_SHORTNAME]);
if ($course && $course->idnumber !== FEEDS_IDNUMBER) {
    cli_error('There is another course with the short name ' . FEEDS_SHORTNAME . ' (not made by this script): rename it first.');
}
$planid = $course ? (int) $DB->get_field_sql(
    "SELECT p.id
       FROM {local_lmssub_plan} p
       JOIN {local_lmssub_scope} s ON s.planid = p.id AND s.scopetype = ? AND s.targetid = ?
      WHERE p.name = ?
   ORDER BY p.id", [plan_manager::SCOPE_COURSE, $course->id, FEEDS_PLAN], IGNORE_MULTIPLE) : 0;
$had = $planid ? array_flip($DB->get_fieldset_select('local_lmssub_sub', 'DISTINCT userid', 'planid = ?', [$planid])) : [];
$new = array_diff_key($students, $had);

cli_writeln('Course "Feeds":              ' . ($course ? 'there already' : 'new, with ' . array_sum(array_map('count', $feeds)) . ' feeds'));
cli_writeln('Plan "' . FEEDS_PLAN . '": ' . ($planid ? 'there already' : "new, Rs {$options['price']} per month"));
cli_writeln('Student-only users:          ' . count($students) . ', of them ' . count($new) . " to subscribe for $days days");
foreach (array_chunk($new, 6) as $names) {
    cli_writeln('  ' . implode(', ', $names));
}
if (!$options['yes']) {
    cli_writeln("\nNothing was changed. To do this: add --yes");
    exit(0);
}

// ---------------------------------------------------------------------------------------------------------------
// The course and its feeds.
// ---------------------------------------------------------------------------------------------------------------

\core\session\manager::set_user(get_admin());
core_php_time_limit::raise();
$CFG->noemailever = true; // This run only.
$gen = \core\test\phpunit\phpunit_util::get_data_generator();

if (!$course) {
    $category = $DB->get_field('course_categories', 'id', ['name' => 'Psychiatry', 'parent' => 0], IGNORE_MULTIPLE)
        ?: core_course_category::get_default()->id;
    $course = create_course((object) [
        'fullname' => 'Feeds', 'shortname' => FEEDS_SHORTNAME, 'idnumber' => FEEDS_IDNUMBER, 'category' => $category,
        'summary' => $para('Trends in psychiatry: blogs, videos, links, case studies and short updates.'),
        'summaryformat' => FORMAT_HTML, 'format' => 'topics', 'numsections' => count($feeds), 'newsitems' => 0, 'visible' => 1,
        'startdate' => usergetmidnight(time()),
    ]);
}
$context = context_course::instance($course->id);
foreach (get_all_roles() as $role) {
    foreach (['moodle/course:manageactivities', 'moodle/course:update'] as $capability) {
        assign_capability($capability, CAP_PREVENT, $role->id, $context->id, true);
    }
}

$added = $number = $section = 0;
foreach ($feeds as $heading => $items) {
    $section++;
    course_create_sections_if_missing($course, $section);
    $record = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $section], '*', MUST_EXIST);
    if ((string) $record->name === '') {
        course_update_section($course, $record, ['name' => $heading]);
    }
    foreach ($items as [$title, $intro, $body]) {
        // The ID number says which feed it is, so one an administrator renamed is not added again.
        $idnumber = sprintf('feeds-%02d', ++$number);
        if ($DB->record_exists('course_modules', ['course' => $course->id, 'idnumber' => $idnumber])) {
            continue;
        }
        $module = ['course' => $course->id, 'section' => $section, 'name' => $title, 'intro' => $para($intro),
            'introformat' => FORMAT_HTML, 'showdescription' => 1, 'idnumber' => $idnumber];
        if (is_array($body)) {
            $gen->create_module('page', $module + ['content' => $para(...$body), 'contentformat' => FORMAT_HTML]);
        } else {
            $gen->create_module('url', $module + ['externalurl' => $body,
                'display' => $heading === 'Videos' ? RESOURCELIB_DISPLAY_EMBED : RESOURCELIB_DISPLAY_NEW]);
        }
        $added++;
    }
}
rebuild_course_cache($course->id, true);
cli_writeln("\n  OK    Course Feeds: $added feeds added, " . ($number - $added) . ' there already');

// ---------------------------------------------------------------------------------------------------------------
// The plan and the students' subscriptions, which enrol them.
// ---------------------------------------------------------------------------------------------------------------

if (!$planid) {
    $planid = plan_manager::save_plan((object) [
        'name' => FEEDS_PLAN, 'description' => 'Every feed: blogs, videos, links, case studies and short updates, by monthly subscription.',
        'type' => plan_manager::TYPE_COURSE, 'active' => 1, 'devicelimit' => 2, 'gracedays' => 0, 'autorenew' => 0,
        'roleids' => [$studentrole], 'courses' => [$course->id],
        'prices' => [['durationdays' => FEEDS_MONTH, 'amount' => $options['price']]],
    ]);
}
$prices = plan_manager::get_prices($planid);
$priceid = $prices ? (int) reset($prices)->id : null;
cli_writeln('  OK    Plan ' . FEEDS_PLAN);
foreach (array_keys($new) as $userid) {
    subscription_manager::grant($userid, $planid, $days, 'Feeds course: existing student', $priceid);
}
$enrolled = 0;
foreach (array_keys($students) as $userid) {
    $enrolled += is_enrolled($context, $userid, '', true) ? 1 : 0;
}
cli_writeln('  OK    ' . count($new) . " students subscribed; $enrolled of " . count($students) . ' student-only users are in the course now');
cli_writeln("\nCourse: " . (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false));
