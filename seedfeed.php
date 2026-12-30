<?php
// Samples for Home's other two parts (course updates: seedpsychupdates.php): psychiatry posts of every kind in the
// latest news (local_editorial), and two notices in the system updates (site announcements). Dates spread over the last
// days. Running it again adds nothing that is already there (same titles). Removed by `php unseed.php --yes`.
//
//   php seedfeed.php                         main site (TENANT=<slug> for a tenant)
//   php tenants.php each seedfeed.php        every site

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');

use local_editorial\post;
use local_editorial\system_updates;

cli_writeln('Feed samples on ' . (getenv('TENANT') ?: '(main site)') . " ({$CFG->wwwroot})");
if (!post::available()) {
    cli_error('Latest news is not installed on this site yet: run admin/cli/upgrade.php first.');
}
$admin = get_admin();
\core\session\manager::set_user($admin);
$para = fn(string ...$texts) => implode('', array_map(fn($t) => html_writer::tag('p', $t), $texts));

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
// Kind, title, topics, text, web address.
$others = [
    ['video', 'I had a black dog, his name was depression', ['Psychiatry', 'Depression'],
        $para('A short animated film made with the World Health Organization on living with depression.'),
        'https://www.youtube.com/watch?v=XiCrniLQGYc'],
    ['link', 'WHO: facts and guidance on depression', ['Psychiatry', 'Depression'],
        $para('The topic page of the World Health Organization, with key facts and its publications.'),
        'https://www.who.int/health-topics/depression'],
    ['casestudy', 'Case study: low mood after a change of shift pattern', ['Psychiatry', 'Sleep'],
        $para('An invented case for teaching. A shift worker reports low mood, poor sleep and trouble concentrating since ' .
            'moving to night shifts.', 'Which parts of the history would you explore first, and what would you ask about sleep?'), ''],
    ['text', 'Reading tip: start with the limits of a study', ['Research'],
        $para('Before the results of a paper, read who was left out of the study. It tells you which of your patients it is about.'), ''],
];
$posts = array_map(fn($a) => ['blog', $a[0], $a[1], $para($a[2], $a[3]), ''], $articles);
array_splice($posts, 1, 0, $others);
$added = 0;
foreach ($posts as $i => [$kind, $title, $topics, $content, $url]) {
    if ($DB->record_exists(post::TABLE, ['title' => $title])) {
        continue;
    }
    $time = time() - (2 + 7 * $i) * HOURSECS;
    post::save((object) ['kind' => $kind, 'title' => $title, 'topics' => $topics, 'content' => $content,
        'contentformat' => FORMAT_HTML, 'url' => $url, 'published' => 1, 'userid' => $admin->id, 'timecreated' => $time,
        'timepublished' => $time]);
    $added++;
}
cli_writeln("  OK    Latest news: $added posts added, " . (count($posts) - $added) . ' there already');

$forum = forum_get_course_forum(SITEID, 'news');
system_updates::restrict_posting();
$notices = [
    ['Home now has separate tabs', 'Latest news, course updates and system updates each have a tab on Home.'],
    ['Planned maintenance: sample notice', 'This is a sample. A notice like this tells everyone when the site will be unavailable.'],
];
$forumgen = \core\test\phpunit\phpunit_util::get_data_generator()->get_plugin_generator('mod_forum');
$added = 0;
foreach ($notices as $i => [$title, $text]) {
    if ($DB->record_exists('forum_discussions', ['forum' => $forum->id, 'name' => $title])) {
        continue;
    }
    // mailed: nobody gets a sample by email.
    $discussion = $forumgen->create_discussion(['course' => SITEID, 'forum' => $forum->id, 'userid' => $admin->id,
        'name' => $title, 'subject' => $title, 'message' => $para($text), 'messageformat' => FORMAT_HTML, 'mailed' => 1]);
    $time = time() - (3 + 20 * $i) * HOURSECS;
    $DB->execute('UPDATE {forum_posts} SET created = ?, modified = ? WHERE discussion = ?', [$time, $time, $discussion->id]);
    $DB->set_field('forum_discussions', 'timemodified', $time, ['id' => $discussion->id]);
    $added++;
}
cli_writeln("  OK    System updates: $added notices added, " . (count($notices) - $added) . ' there already');
