<?php
// Psychiatry updates for Home and the Dashboard, after seedpsychiatry.php: in each of its courses (PSYC310, PSYC320,
// PSYC330, the newest of each) two course updates (the course's Updates forum, block_courseupdates), one more
// announcement, a new "Case of the week" page and a quiz that opened yesterday and closes in five days, all by a
// teacher of the course; and six psychiatry news articles in the site announcements, with topics (tags) and a picture.
// Everything is logged as posting it on the site would be, with times spread over the last three days, so Home's feed
// lists it newest first. Running it again adds nothing that is already there (same titles).
//
// Removed with the courses by `php unseed.php --yes` (the news articles too, by their titles).
//
//   php seedpsychupdates.php
//   php tenants.php each seedpsychupdates.php      every site

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');

[$options, $unrecognised] = cli_get_params(['help' => false], ['h' => 'help']);
if ($options['help']) {
    cli_writeln("Psychiatry updates and news for the courses of seedpsychiatry.php.\n\nphp seedpsychupdates.php");
    exit(0);
}
$site = getenv('TENANT') ?: '(main site)';
set_exception_handler(function (\Throwable $e) use ($site) {
    fwrite(STDERR, "Psychiatry updates on $site FAILED: " . $e->getMessage() . "\n");
    exit(1);
});

$admin = get_admin();
\core\session\manager::set_user($admin);
core_php_time_limit::raise();
mt_srand(20261223);

$gen = \core\test\phpunit\phpunit_util::get_data_generator();
$forumgen = $gen->get_plugin_generator('mod_forum');
$now = time();
$start = $now - 1;
$para = fn(string ...$texts) => implode('', array_map(fn($t) => html_writer::tag('p', $t), $texts));

cli_writeln("Psychiatry updates on $site ({$CFG->wwwroot})");

// ---------------------------------------------------------------------------------------------------------------
// The courses of seedpsychiatry.php, and a teacher of each.
// ---------------------------------------------------------------------------------------------------------------

$content = [
    'PSYC310' => [
        'updates' => [
            ['New OSCE station videos for history taking', 'Four new OSCE station videos are in section 1: a first ' .
                'episode of psychosis, a depressive episode, mania and an anxiety disorder. Watch them before Saturday.'],
            ['MSE checklist updated for the exam', 'The mental state examination checklist now follows the latest exam ' .
                'pattern. Download it from section 1 and use it in every case write-up.'],
        ],
        'announcement' => ['Grand round: catatonia in the emergency department', 'This Friday at 4:00 pm IST, the ' .
            'grand round discusses recognising and treating catatonia. Residents present two cases.'],
        'page' => ['Case of the week: first episode psychosis', 'A 22-year-old student with three months of social ' .
            'withdrawal and hearing voices. Work through the history, the mental state examination and the differential ' .
            'diagnosis before the discussion.'],
        'quiz' => 'Weekly MCQ: psychopathology',
    ],
    'PSYC320' => [
        'updates' => [
            ['Clozapine monitoring protocol added', 'The clozapine section now has a step-by-step monitoring protocol: ' .
                'blood counts, myocarditis screening and managing constipation.'],
            ['Antidepressant switching chart revised', 'The switching chart in section 1 now includes vortioxetine and ' .
                'agomelatine, with washout periods.'],
        ],
        'announcement' => ['CME webinar: lithium in 2027', 'Join the CME webinar on lithium prescribing and monitoring ' .
            'next Tuesday at 7:30 pm IST. Two CME credits for attendance.'],
        'page' => ['Case of the week: treatment-resistant depression', 'A 45-year-old teacher has not improved after two ' .
            'antidepressants at adequate doses. Review the options: optimisation, augmentation, switching and ECT.'],
        'quiz' => 'Weekly MCQ: drug interactions',
    ],
    'PSYC330' => [
        'updates' => [
            ['New CBT role-play: panic disorder', 'A new role-play video shows interoceptive exposure for panic disorder, ' .
                'with the therapist explaining each step.'],
            ['DBT diary card template added', 'A printable DBT diary card is now in section 3, with an example filled ' .
                'in for a client with self-harm urges.'],
        ],
        'announcement' => ['Case formulation workshop on Saturday', 'Bring a de-identified case: in small groups we ' .
            'build a five Ps formulation and share it back with the group.'],
        'page' => ['Case of the week: social anxiety in a young adult', 'A 24-year-old software engineer avoids meetings ' .
            'and calls. Draft a CBT formulation and the first three sessions.'],
        'quiz' => 'Weekly MCQ: therapy techniques',
    ],
];

$courses = [];
foreach (array_keys($content) as $code) {
    $course = $DB->get_records_select('course', $DB->sql_like('shortname', ':code'), ['code' => "$code-%"], 'id DESC', '*', 0, 1);
    if (!$course) {
        cli_error("No $code course on $site: run php seedpsychiatry.php first.");
    }
    $courses[$code] = reset($course);
}

$teacherroles = $DB->get_fieldset_select('role', 'id', "shortname IN ('practitioner', 'psychologist', 'editingteacher')");
$teacherof = function (stdClass $course) use ($teacherroles, $admin): stdClass {
    $context = context_course::instance($course->id);
    foreach (get_role_users($teacherroles, $context, false, 'ra.id AS raid, u.*', 'ra.id') as $user) {
        return $user;
    }
    return $admin;
};

/** Logs a new discussion as its author, as posting it on the site does (the forum generator does not). */
$logdiscussion = function (stdClass $forum, stdClass $discussion, int $userid): void {
    $cm = get_coursemodule_from_instance('forum', $forum->id, $forum->course, false, MUST_EXIST);
    \mod_forum\event\discussion_created::create(['context' => context_module::instance($cm->id), 'userid' => $userid,
        'objectid' => $discussion->id, 'other' => ['forumid' => $forum->id, 'forumtype' => $forum->type]])->trigger();
};

/** Where a post shows (block_courseupdates, "Where should this show?"): the defaults of its kind. */
$places = function (int $discussionid, string $type): void {
    if (class_exists('\block_courseupdates\local\display') && \block_courseupdates\local\display::is_ready()) {
        \block_courseupdates\local\display::save($discussionid, \block_courseupdates\local\display::DEFAULTS[$type]);
    }
};

/** A new discussion, once (by its title). */
$post = function (stdClass $forum, int $userid, string $subject, string $message, array $extra = []) use ($DB,
        $forumgen, $para, $logdiscussion, $now): ?stdClass {
    if ($DB->record_exists('forum_discussions', ['forum' => $forum->id, 'name' => $subject])) {
        return null;
    }
    $discussion = $forumgen->create_discussion(array_merge(['course' => $forum->course, 'forum' => $forum->id, 'userid' => $userid,
        'name' => $subject, 'subject' => $subject, 'message' => $para($message), 'messageformat' => FORMAT_HTML,
        'mailed' => 1, 'timemodified' => $now], $extra));
    $logdiscussion($forum, $discussion, $userid);
    return $discussion;
};

cli_writeln('Course updates');
$hasposter = class_exists('\block_courseupdates\local\poster');
foreach ($content as $code => $c) {
    $course = $courses[$code];
    $teacher = $teacherof($course);
    \core\session\manager::set_user($teacher);
    $added = [];

    if ($hasposter) {
        $poster = '\block_courseupdates\local\poster';
        $forum = $DB->get_record('forum', ['id' => $poster::forum_id($poster::UPDATE, $course)], '*', MUST_EXIST);
        foreach ($c['updates'] as [$subject, $message]) {
            if ($discussion = $post($forum, (int) $teacher->id, $subject, $message)) {
                $places((int) $discussion->id, $poster::UPDATE);
                $added[] = 'update';
            }
        }
    }
    $news = forum_get_course_forum($course->id, 'news');
    [$subject, $message] = $c['announcement'];
    if ($discussion = $post($news, (int) $teacher->id, $subject, $message)) {
        $places((int) $discussion->id, 'announcement');
        $added[] = 'announcement';
    }

    [$title, $text] = $c['page'];
    if (!$DB->record_exists('page', ['course' => $course->id, 'name' => $title])) {
        $gen->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => $title, 'intro' => $para($text),
            'content' => $para($text, 'Post your answer in the forum before the weekly discussion.'),
            'contentformat' => FORMAT_HTML]);
        $added[] = 'page';
    }
    if (!$DB->record_exists('quiz', ['course' => $course->id, 'name' => $c['quiz']])) {
        $gen->create_module('quiz', ['course' => $course->id, 'section' => 2, 'name' => $c['quiz'],
            'intro' => $para('Ten questions on this week\'s topic. Open until the end of the week.'), 'attempts' => 1,
            'timeopen' => $now - DAYSECS, 'timeclose' => $now + 5 * DAYSECS]);
        $added[] = 'quiz (opened yesterday, closes in 5 days)';
    }
    \core\session\manager::set_user($admin);
    cli_writeln("  OK    {$course->shortname} by " . fullname($teacher) . ': ' . ($added ? implode(', ', $added) : 'all there already'));
}

// ---------------------------------------------------------------------------------------------------------------
// Psychiatry news on Home: site announcements with topics and a picture.
// ---------------------------------------------------------------------------------------------------------------

cli_writeln('Site news');
$sitenews = forum_get_course_forum(SITEID, 'news');
$images = glob($CFG->dirroot . '/theme/eadtraining/_editor/model/psy-featured-courses/img/course-*.webp') ?: [];
$articles = [
    ['WHO releases updated guidance on depression care in primary settings', ['Psychiatry', 'Depression'],
        'New guidance asks primary care teams to screen for depression at routine visits and to offer brief ' .
        'psychological interventions before referral.',
        'Psychiatrists are encouraged to support primary care through regular case consultations.'],
    ['Early intervention in psychosis: what the latest trials show', ['Psychiatry', 'Psychosis'],
        'Programmes that start treatment within the first months of psychosis show better recovery and fewer ' .
        'hospital admissions after five years.',
        'Family involvement and supported employment were the elements most linked with good outcomes.'],
    ['Ketamine and esketamine for treatment-resistant depression', ['Psychiatry', 'Psychopharmacology'],
        'A review of recent studies on rapid-acting antidepressants: who benefits, how long the effect lasts and how ' .
        'to monitor safely.', 'Clinics are advised to follow structured protocols with blood pressure monitoring.'],
    ['Mental Healthcare Act: advance directives in practice', ['Psychiatry', 'Mental health law'],
        'How advance directives and nominated representatives work under the Mental Healthcare Act 2017, with ' .
        'examples from outpatient practice.', 'A short checklist helps clinicians record and respect them.'],
    ['Suicide prevention: safety planning in the emergency department', ['Psychiatry', 'Suicide prevention'],
        'A brief safety planning intervention in the emergency department reduced repeat attempts in follow-up studies.',
        'The plan lists warning signs, coping steps, people to contact and how to make the surroundings safer.'],
    ['Child and adolescent psychiatry: screen time and sleep', ['Child psychiatry', 'Sleep'],
        'Late-evening screen use is linked with shorter sleep and low mood in adolescents.',
        'Simple family rules, such as no screens in the bedroom, are a practical first step.'],
];
$sitecm = get_coursemodule_from_instance('forum', $sitenews->id, SITEID, false, MUST_EXIST);
$sitecontext = context_module::instance($sitecm->id);
$fs = get_file_storage();
$added = 0;
foreach ($articles as $i => [$subject, $tags, $first, $second]) {
    $discussion = $post($sitenews, (int) $admin->id, $subject, '', ['message' => $para($first, $second), 'tags' => $tags]);
    if (!$discussion) {
        continue;
    }
    if ($images) {
        $firstpost = $DB->get_record('forum_posts', ['discussion' => $discussion->id, 'parent' => 0], '*', MUST_EXIST);
        $fs->create_file_from_pathname(['contextid' => $sitecontext->id, 'component' => 'mod_forum', 'filearea' => 'attachment',
            'itemid' => $firstpost->id, 'filepath' => '/', 'filename' => 'picture-' . ($i + 1) . '.webp'],
            $images[$i % count($images)]);
        $DB->set_field('forum_posts', 'attachment', 1, ['id' => $firstpost->id]);
    }
    $added++;
}
cli_writeln("  OK    $added psychiatry articles with topics and pictures (" . (count($articles) - $added) . ' there already)');

// ---------------------------------------------------------------------------------------------------------------
// Times: spread over the last three days, newest first on Home. The forum posts and the log entries alike.
// ---------------------------------------------------------------------------------------------------------------

get_log_manager()->dispose(); // Writes the buffered log entries now.
$spread = fn() => $now - mt_rand(1 * HOURSECS, 72 * HOURSECS);
$courseids = array_merge(array_map(fn($course) => (int) $course->id, $courses), [SITEID]);
[$in, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
$moved = 0;
foreach ($DB->get_records_select('forum_discussions', "course $in AND timemodified >= :start", $params + ['start' => $start],
        '', 'id, firstpost') as $discussion) {
    $time = $spread();
    $DB->set_field('forum_discussions', 'timemodified', $time, ['id' => $discussion->id]);
    $DB->execute('UPDATE {forum_posts} SET created = :t1, modified = :t2 WHERE id = :id',
        ['t1' => $time, 't2' => $time, 'id' => $discussion->firstpost]);
    $DB->execute('UPDATE {logstore_standard_log} SET timecreated = :t WHERE eventname = :ev AND objectid = :id
        AND timecreated >= :start', ['t' => $time, 'ev' => '\mod_forum\event\discussion_created', 'id' => $discussion->id,
        'start' => $start]);
    $moved++;
}
if ($DB->get_manager()->table_exists('logstore_standard_log')) {
    $DB->execute("UPDATE {logstore_standard_log} SET timecreated = timecreated - :back
                   WHERE courseid $in AND eventname = :ev AND timecreated >= :start",
        $params + ['back' => 2 * HOURSECS, 'ev' => '\core\event\course_module_created', 'start' => $start]);
}
cli_writeln("  OK    $moved posts dated over the last three days");

purge_caches(['courses' => true]);
if (class_exists('\block_courseupdates\local\feed')) {
    try {
        \cache::make('block_courseupdates', 'feed')->purge();
    } catch (\Throwable $e) {
        // Not installed on this site: nothing cached.
    }
}
cli_writeln("Psychiatry updates on $site finished. Open Home logged in as a Practitioner or Psychologist of these courses.");
