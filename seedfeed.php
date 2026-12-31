<?php
// Samples for the Featured Feed (local_editorial): posts of every type, as people would post them: videos that play on
// the card, pictures, links, articles with a picture in the text, case studies and short texts. Also four notices in the
// system updates (site announcements). Course updates: seedpsychupdates.php.
//
//   php seedfeed.php                         main site (TENANT=<slug> for a tenant)
//   php tenants.php each seedfeed.php        every site
//
// Dates spread over the last days. Running it again adds nothing that is already there (same titles); a sample from an
// older version of this script that has no picture yet gets it. Removed by `php unseed.php --yes`, which knows the posts
// by their titles: add new ones there too.
// The pictures are drawn here (GD), so nothing is downloaded and nobody else's picture is used.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');

use local_editorial\post;
use local_editorial\system_updates;

cli_writeln('Feed samples on ' . (getenv('TENANT') ?: '(main site)') . " ({$CFG->wwwroot})");
if (!post::available() || !isset(post::KINDS['image'])) {
    cli_error('Featured Feed is not installed on this site yet: run admin/cli/upgrade.php first.');
}
$admin = get_admin();
\core\session\manager::set_user($admin);
$para = fn(string ...$texts) => implode('', array_map(fn($t) => html_writer::tag('p', $t), $texts));

/**
 * Draws a picture with a heading and a few lines, each with a number.
 *
 * @param string $font A TrueType font file
 * @param string $heading
 * @param string[] $lines At most five short ones
 * @param int[][] $colours Background from, to, and accent: [red, green, blue] each
 * @return string PNG
 */
function seedfeed_picture(string $font, string $heading, array $lines, array $colours): string {
    [$from, $to, $accent] = $colours;
    [$width, $height] = [1200, 800];
    $image = imagecreatetruecolor($width, $height);
    for ($y = 0; $y < $height; $y++) {
        $mix = array_map(fn($a, $b) => (int) round($a + ($b - $a) * $y / $height), $from, $to);
        imageline($image, 0, $y, $width, $y, imagecolorallocate($image, ...$mix));
    }
    $dark = imagecolorallocate($image, 24, 44, 60);
    $white = imagecolorallocate($image, 255, 255, 255);
    $main = imagecolorallocate($image, ...$accent);
    imagefilledrectangle($image, 80, 178, 200, 186, $main);
    // The heading as large as fits.
    for ($size = 50; $size > 24; $size -= 2) {
        $box = imagettfbbox($size, 0, $font, $heading);
        if ($box[2] - $box[0] <= $width - 160) {
            break;
        }
    }
    imagettftext($image, $size, 0, 80, 145, $dark, $font, $heading);
    foreach (array_values($lines) as $i => $line) {
        $middle = 260 + $i * 108;
        imagefilledellipse($image, 116, $middle, 72, 72, $main);
        $box = imagettfbbox(28, 0, $font, (string) ($i + 1));
        imagettftext($image, 28, 0, (int) (116 - ($box[2] + $box[0]) / 2), $middle + 14, $white, $font, (string) ($i + 1));
        imagettftext($image, 30, 0, 184, $middle + 14, $dark, $font, $line);
    }
    ob_start();
    imagepng($image);
    return ob_get_clean();
}

$teal = [[226, 246, 243], [170, 220, 214], [20, 110, 105]];
$violet = [[236, 235, 255], [196, 192, 247], [82, 75, 190]];
$sand = [[255, 245, 228], [250, 214, 170], [176, 84, 20]];

// kind, title, topics, content; optional: url (video, link), picture and textpicture ([heading, lines, colours]): the
// post's own picture, and one inside the text, where the content says {picture}.
$posts = [
    ['kind' => 'blog', 'title' => 'WHO releases updated guidance on depression care in primary settings',
        'topics' => ['Psychiatry', 'Depression'],
        'content' => $para('New guidance asks primary care teams to screen for depression at routine visits and to offer brief ' .
            'psychological interventions before referral.',
            'Psychiatrists are encouraged to support primary care through regular case consultations.')],
    ['kind' => 'video', 'title' => 'I had a black dog, his name was depression', 'topics' => ['Psychiatry', 'Depression'],
        'content' => $para('A short animated film made with the World Health Organization on living with depression.'),
        'url' => 'https://www.youtube.com/watch?v=XiCrniLQGYc'],
    ['kind' => 'image', 'title' => 'Picture: five habits for better sleep', 'topics' => ['Sleep'],
        'content' => $para('Save it, print it, or share it with someone who sleeps badly.'),
        'picture' => ['Five habits for better sleep', ['Get up at the same time every day', 'Daylight in the morning',
            'No coffee after lunch', 'Screens off an hour before bed', 'A cool, dark and quiet room'], $violet]],
    ['kind' => 'link', 'title' => 'WHO: facts and guidance on depression', 'topics' => ['Psychiatry', 'Depression'],
        'content' => $para('The topic page of the World Health Organization, with key facts and its publications.'),
        'url' => 'https://www.who.int/health-topics/depression'],
    ['kind' => 'casestudy', 'title' => 'Case study: low mood after a change of shift pattern', 'topics' => ['Psychiatry', 'Sleep'],
        'content' => $para('An invented case for teaching. A shift worker reports low mood, poor sleep and trouble concentrating ' .
            'since moving to night shifts.', 'Which parts of the history would you explore first, and what would you ask about sleep?')],
    ['kind' => 'text', 'title' => 'Reading tip: start with the limits of a study', 'topics' => ['Research'],
        'content' => $para('Before the results of a paper, read who was left out of the study. It tells you which of your ' .
            'patients it is about.')],
    ['kind' => 'blog', 'title' => 'How a sleep diary helps in the clinic', 'topics' => ['Sleep'],
        'content' => $para('People often remember their worst nights. A diary kept for two weeks shows the usual ones too.',
            'Ask for a few things only, so that it gets filled in:') . '{picture}' .
            $para('Look at it together at the next visit, and choose one thing to change first.'),
        'textpicture' => ['A sleep diary, every morning', ['When did you go to bed?', 'How long until you fell asleep?',
            'How often did you wake up?', 'When did you get up?', 'How rested do you feel?'], $teal]],
    ['kind' => 'video', 'title' => 'Living with a black dog: for family and carers', 'topics' => ['Depression', 'Families'],
        'content' => $para('By the World Health Organization, for those who care for someone with depression.'),
        'url' => 'https://www.youtube.com/watch?v=2VRRx7Mtep8'],
    ['kind' => 'image', 'title' => 'Picture: a breathing exercise for a busy day', 'topics' => ['Stress'],
        'content' => $para('Two minutes between two appointments are enough. Stop if you feel dizzy.'),
        'picture' => ['Breathe: two quiet minutes', ['Sit down, both feet on the floor', 'Breathe in and count to four',
            'Breathe out and count to six', 'Repeat ten times', 'Notice how your shoulders feel'], $teal]],
    ['kind' => 'blog', 'title' => 'Early intervention in psychosis: what the latest trials show',
        'topics' => ['Psychiatry', 'Psychosis'],
        'content' => $para('Programmes that start treatment within the first months of psychosis show better recovery and fewer ' .
            'hospital admissions after five years.',
            'Family involvement and supported employment were the elements most linked with good outcomes.')],
    ['kind' => 'link', 'title' => 'NIMH: signs and treatment of schizophrenia', 'topics' => ['Psychiatry', 'Psychosis'],
        'content' => $para('Overview, signs and treatments, by the National Institute of Mental Health (USA).'),
        'url' => 'https://www.nimh.nih.gov/health/topics/schizophrenia'],
    ['kind' => 'blog', 'title' => 'Ketamine and esketamine for treatment-resistant depression',
        'topics' => ['Psychiatry', 'Psychopharmacology'],
        'content' => $para('A review of recent studies on rapid-acting antidepressants: who benefits, how long the effect lasts ' .
            'and how to monitor safely.', 'Clinics are advised to follow structured protocols with blood pressure monitoring.')],
    ['kind' => 'image', 'title' => 'Picture: warning signs to take seriously', 'topics' => ['Suicide prevention'],
        'content' => $para('Ask directly and stay with the person. In immediate danger, call the local emergency number.'),
        'picture' => ['Warning signs to take seriously', ['Talking about being a burden', 'Pulling away from other people',
            'Giving away things they care about', 'Sudden calm after a bad time', 'Looking for ways to hurt themselves'], $sand]],
    ['kind' => 'blog', 'title' => 'Mental Healthcare Act: advance directives in practice',
        'topics' => ['Psychiatry', 'Mental health law'],
        'content' => $para('How advance directives and nominated representatives work under the Mental Healthcare Act 2017, with ' .
            'examples from outpatient practice.', 'A short checklist helps clinicians record and respect them.')],
    ['kind' => 'blog', 'title' => 'Suicide prevention: safety planning in the emergency department',
        'topics' => ['Psychiatry', 'Suicide prevention'],
        'content' => $para('A brief safety planning intervention in the emergency department reduced repeat attempts in ' .
            'follow-up studies.',
            'The plan lists warning signs, coping steps, people to contact and how to make the surroundings safer.')],
    ['kind' => 'blog', 'title' => 'Child and adolescent psychiatry: screen time and sleep', 'topics' => ['Child psychiatry', 'Sleep'],
        'content' => $para('Late-evening screen use is linked with shorter sleep and low mood in adolescents.',
            'Simple family rules, such as no screens in the bedroom, are a practical first step.')],
];

$fs = get_file_storage();
$context = context_system::instance();
$font = $CFG->libdir . '/default.ttf';
$draws = function_exists('imagettftext') && is_readable($font);
if (!$draws) {
    cli_writeln('  NOTE  PHP cannot draw text here (GD with FreeType): the picture posts are left out');
}
// Adds a picture to a post, in the area "image" (its own) or "content" (in the text).
$attach = function (int $id, string $area, array $picture) use ($fs, $context, $font, $admin): void {
    if ($fs->is_area_empty($context->id, 'local_editorial', $area, $id)) {
        $fs->create_file_from_string(['contextid' => $context->id, 'component' => 'local_editorial', 'filearea' => $area,
            'itemid' => $id, 'filepath' => '/', 'filename' => 'picture.png', 'userid' => $admin->id],
            seedfeed_picture($font, ...$picture));
    }
};

$added = $skipped = 0;
$kinds = [];
foreach ($posts as $i => $sample) {
    if ($sample['kind'] === 'image' && !$draws) {
        $skipped++;
        continue;
    }
    $id = (int) $DB->get_field(post::TABLE, 'id', ['title' => $sample['title']], IGNORE_MULTIPLE);
    if (!$id) {
        $img = '';
        if (isset($sample['textpicture']) && $draws) {
            $alt = $sample['textpicture'][0] . ': ' . implode(' ', $sample['textpicture'][1]);
            $img = html_writer::tag('p', html_writer::empty_tag('img', ['src' => '@@PLUGINFILE@@/picture.png', 'alt' => $alt,
                'class' => 'img-fluid']));
        }
        $time = time() - (2 + 7 * $i) * HOURSECS;
        // A draft until its files are there: nobody sees half a post.
        $id = post::save((object) ['kind' => $sample['kind'], 'title' => $sample['title'], 'topics' => $sample['topics'],
            'content' => str_replace('{picture}', $img, $sample['content']), 'contentformat' => FORMAT_HTML,
            'url' => $sample['url'] ?? '', 'published' => 0, 'userid' => $admin->id, 'timecreated' => $time,
            'timepublished' => $time]);
        if ($img !== '') {
            $attach($id, 'content', $sample['textpicture']);
        }
        if (isset($sample['picture'])) {
            $attach($id, 'image', $sample['picture']);
        }
        post::save((object) ['id' => $id, 'published' => 1]);
        $added++;
        $kinds[$sample['kind']] = ($kinds[$sample['kind']] ?? 0) + 1;
    } else if (isset($sample['picture'])) {
        $attach($id, 'image', $sample['picture']);
    }
}
cli_writeln("  OK    Featured Feed: $added posts added" .
    ($kinds ? ' (' . implode(', ', array_map(fn($kind, $n) => "$n $kind", array_keys($kinds), $kinds)) . ')' : '') .
    ', ' . (count($posts) - $added - $skipped) . ' there already');

// ---------------------------------------------------------------------------------------------------------------
// System updates.
// ---------------------------------------------------------------------------------------------------------------

$forum = forum_get_course_forum(SITEID, 'news');
system_updates::restrict_posting();
$notices = [
    ['Videos and pictures now show in the Featured Feed',
        'Videos play in the feed itself, and pictures show whole. Open a post to read all of it.'],
    ['Keep an update for later with the star',
        'Press the star on an update to keep it. The star at the top of the page opens your starred updates.'],
    ['Home now has separate tabs', 'Featured Feed, course updates and system updates each have a tab on Home.'],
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
