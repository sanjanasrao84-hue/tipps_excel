<?php
// Guidelines for every seeded course, on the landing page's Guidelines page (login/index.php?tlpage=guides).
//
// For the courses of seed.php, seedpsychiatry.php and seedpsychology.php that are on the site, whatever their month
// (PSY101-202612, PSY101-202701...). Three or four cards each. PSY101, PSY210 and PSY180 have theirs in the theme
// (_editor/model/_assets/lang/en.php, tipps_guides_5 to 12): they are used here too, for the courses of every month.
// Cards already there, also those the admin changed or hid, stay as they are; a card counts as there when its course has one
// with the same heading. Running it again adds only what is missing.
//
// On the TIPPS sites (main site and the tipps tenant) the page shows the guidelines of the Practitioner role's courses: those of
// the practising level (Level 2) and those a plan on sale gives the role in. This script sets the page to that level, or, on any
// other site, to "Every level"; --keeplevel leaves it as it is. The guidelines of the other courses are saved too and show when
// the admin chooses "Every level". Edit them in Site administration > Appearance > Landing page texts and faculty.
// `php unseed.php --yes` removes them with their courses.
//
// These are short summaries for a demo, written from the published guidance named on each card. A clinician must check them
// against the current guidance before anyone relies on them.
//
//   php seedguidelines.php --dry-run      lists what would be added, changes nothing
//   php seedguidelines.php
//   TENANT=<slug> php seedguidelines.php  a tenant;  php tenants.php each seedguidelines.php  every site

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params(['dry-run' => false, 'keeplevel' => false, 'help' => false],
    ['n' => 'dry-run', 'h' => 'help']);
if ($unrecognised) {
    cli_error('Unknown option: ' . implode(', ', $unrecognised));
}
if ($options['help']) {
    cli_writeln("Guidelines for every seeded course, on the landing page's Guidelines page.\n\n" .
        "php seedguidelines.php [--dry-run] [--keeplevel]\n" .
        "--dry-run: list them, change nothing.\n" .
        "--keeplevel: do not change which courses the page shows (the Practitioner role's; on tenants all).");
    exit(0);
}
$site = getenv('TENANT') ?: '(main site)';

set_exception_handler(function (\Throwable $e) use ($site) {
    fwrite(STDERR, "Guidelines on $site FAILED: " . $e->getMessage() . "\n");
    exit(1);
});

\core\session\manager::set_user(get_admin());

if (!class_exists('\theme_eadtraining\local\landing_cards')) {
    cli_error('theme_eadtraining is not installed on this site.');
}

/** The cards as saved, with those the admin does not show. */
class seedguidelines_cards extends \theme_eadtraining\local\landing_cards {
    /**
     * All guidelines.
     *
     * @return array
     */
    public static function all(): array {
        return self::cards('guides');
    }
}

// ---------------------------------------------------------------------------------------------------------------
// Course code => [heading, source, guideline, pearl or tip].
// ---------------------------------------------------------------------------------------------------------------

$guidelines = [
    // seedpsychiatry.php.
    'PSYC310' => [
        ['Acute Agitation and Violence', 'NICE NG10',
            'Verbal de-escalation in a calm space first. If medication is needed, offer it by mouth; if that is not possible, ' .
            'IM lorazepam alone, or IM haloperidol with promethazine.',
            'Without an ECG, or with evidence of heart disease, avoid IM haloperidol with promethazine and use IM lorazepam. ' .
            'Monitor vital signs after every injection.'],
        ['First-Episode Psychosis', 'NICE CG178',
            'Refer without delay to an early intervention service. Offer an oral antipsychotic together with CBT for psychosis ' .
            'and family intervention.',
            'Rule out delirium, substance use and other medical causes, and record weight, pulse, blood pressure, glucose and ' .
            'lipids before starting.'],
        ['Delirium', 'NICE CG103',
            'Find and treat the cause: infection, medicines, pain, constipation, dehydration, low oxygen. Reorient and reassure, ' .
            'with familiar people and good sleep at night.',
            'The hypoactive form is easily missed or taken for depression. Suspect delirium whenever a change is sudden and ' .
            'fluctuates.'],
    ],
    'PSYC320' => [
        ['Acute Mania', 'NICE CG185',
            'Stop any antidepressant. If not already on an antimanic medicine, offer haloperidol, olanzapine, quetiapine or ' .
            'risperidone, guided by past response and physical health.',
            'Do not offer valproate to anyone who could become pregnant unless other options fail and a pregnancy prevention ' .
            'programme is in place.'],
        ['Lithium Monitoring', 'NICE CG185',
            'Before starting: renal and thyroid function, calcium, weight, and an ECG when there is cardiac risk. Measure the ' .
            'level one week after starting and after each dose change until stable, then every 3 months in the first year.',
            'Take the sample 12 hours after the dose. NSAIDs, ACE inhibitors, thiazides and dehydration raise the level: teach ' .
            'the early signs of toxicity.'],
        ['Metabolic Monitoring with Antipsychotics', 'NICE CG178',
            'Weight weekly for the first 6 weeks, then at 12 weeks, 1 year and yearly. Pulse, blood pressure, glucose or HbA1c ' .
            'and lipids at 12 weeks, 1 year and yearly.',
            'Early weight gain predicts later gain: act in the first weeks with diet, activity and a review of the medicine.'],
        ['Treatment-Resistant Schizophrenia: Clozapine', 'NICE CG178',
            'Offer clozapine when there is no adequate response to two different antipsychotics at adequate doses, one of them a ' .
            'second-generation antipsychotic other than clozapine.',
            'Check blood counts as the local monitoring service requires. Ask about constipation at every visit, and about ' .
            'smoking: stopping it raises the clozapine level.'],
    ],
    'PSYC330' => [
        ['Obsessive-Compulsive Disorder', 'NICE CG31',
            'CBT with exposure and response prevention (ERP), with more therapist time as impairment increases. An SSRI is an ' .
            'alternative, or is combined with CBT when impairment is severe.',
            'Ask the family about reassurance and help with rituals: reducing it is part of the treatment.'],
        ['Post-Traumatic Stress Disorder', 'NICE NG116',
            'Individual trauma-focused CBT, usually 8 to 12 sessions. EMDR is an option for non-combat trauma that began more ' .
            'than 3 months ago.',
            'Do not offer psychologically focused debriefing after a trauma, or benzodiazepines to prevent PTSD.'],
        ['Emotion Dysregulation and Recurrent Self-Harm', 'NICE CG78',
            'In borderline personality disorder, consider dialectical behaviour therapy when reducing recurrent self-harm is a ' .
            'priority. Agree a crisis plan early.',
            'Do not use medicines specifically for the disorder itself. Avoid brief therapies of under 3 months.'],
    ],
    // seedpsychology.php.
    'PSYD410' => [
        ['Specific Phobia', 'APA Division 12',
            'Graded exposure to the feared situation, planned together as a ladder from easier to harder steps and repeated until ' .
            'the fear is manageable.',
            'Look for safety behaviours, such as holding on or looking away: they keep the fear going.'],
        ['Behavioural Activation for Low Mood', 'NICE NG222',
            'Track activity and mood for a week, then schedule small, valued activities and review what changed. An option for ' .
            'less severe and more severe depression.',
            'Follow the plan, not the mood: action usually comes before motivation.'],
        ['Chronic Insomnia', 'AASM • ESRS',
            'Cognitive behavioural therapy for insomnia (CBT-I) first: stimulus control, sleep restriction, relaxation and work ' .
            'on unhelpful beliefs about sleep.',
            'Sleep hygiene alone is not enough. Take care with sleep restriction in epilepsy, bipolar disorder and safety-critical ' .
            'work.'],
    ],
    'PSYD420' => [
        ['Choosing and Using a Test', 'AERA • APA • NCME',
            'Start from the referral question. Choose a test with evidence of reliability and validity for that purpose, and norms ' .
            'that fit the person\'s age, language and culture.',
            'Follow the standard instructions exactly, and record any change: norms do not apply to a test given differently.'],
        ['Cognitive Screening in Suspected Dementia', 'NICE NG97',
            'Take a history from the person and someone who knows them, then use a validated brief structured test. Refer on when ' .
            'dementia is still suspected and reversible causes were looked for.',
            'A normal score does not rule out dementia. Consider hearing, vision, education, language and mood.'],
        ['Reporting and Feedback', 'APA',
            'Answer the referral question, combine interview, observation and scores, give confidence intervals, and write ' .
            'recommendations the reader can use.',
            'Never base a diagnosis on one score. Go through the findings with the person in plain words.'],
    ],
    'PSYD430' => [
        ['Informed Consent', 'BACP • APA',
            'Before starting, explain the approach, its benefits and limits, alternatives, records, fees and the right to stop. ' .
            'Check understanding and write it down.',
            'Consent is a conversation that continues: come back to it when the goals or the method change.'],
        ['Repairing Ruptures in the Alliance', 'APA',
            'Notice withdrawal or confrontation, name it gently, invite the client\'s view, take responsibility for your part and ' .
            'agree how to go on.',
            'Ask for feedback in every session. Clients often leave without saying that something went wrong.'],
        ['When Someone May Be at Risk of Serious Harm', 'BACP',
            'Assess the immediate danger, consult a supervisor, tell the client what you must share and why when it is safe to, ' .
            'share only what is needed, and record the decision.',
            'Know the law and the local safeguarding contacts before you need them.'],
    ],
    // seed.php. PSY101, PSY210 and PSY180: see the top.
    'HLT201' => [
        ['Burnout', 'WHO ICD-11 • NICE NG212',
            'Look at the work first: workload, control, support and rosters. Then add individual help, such as stress management, ' .
            'mindfulness or CBT-based skills.',
            'Burnout is an occupational phenomenon, not a medical diagnosis: screen for depression, anxiety and suicidal thoughts.'],
        ['Fatigue on Night Shifts', 'NIOSH',
            'Limit consecutive nights, protect rest between shifts, plan a short nap when allowed, and use caffeine early in the ' .
            'shift only.',
            'The drive home is a high-risk time. Arrange another way home after a long night.'],
        ['After a Distressing Event at Work', 'NICE NG116 • WHO',
            'Check safety and practical needs, offer support without pressing for details, and follow up over the next month.',
            'Do not offer single-session debriefing. Refer when symptoms last beyond a month or stop the person functioning.'],
    ],
    'HLT160' => [
        ['Healthy Diet for Adults', 'WHO',
            'At least 400 g of fruit and vegetables a day, less than 10% of energy from free sugars, up to 30% from fat, and less ' .
            'than 5 g of salt.',
            'Suggest one change at a time, starting from what the person already eats.'],
        ['Physical Activity for Adults', 'WHO',
            '150 to 300 minutes of moderate activity a week, or 75 to 150 minutes of vigorous activity, and muscle strengthening ' .
            'on 2 or more days.',
            'Some activity is better than none. Break up long periods of sitting.'],
        ['When to Suspect an Eating Disorder', 'NICE NG69',
            'Ask about restriction, bingeing, vomiting, laxatives and worry about weight. Refer at once to a specialist service ' .
            'when an eating disorder is suspected.',
            'Do not use BMI alone to decide who needs help: people of any weight can be seriously ill.'],
    ],
];

// Courses that are not clinical: without the "1st-Line Protocol" and "Clinical Pearl" labels.
$practice = [
    'XLS110' => [
        ['Prepare the Data First', 'Good practice',
            'Keep the raw data untouched on its own sheet. One header row, one record per row, one type of data per column, and no ' .
            'merged cells.', 'Turn the range into a Table (Ctrl + T), so formulas and charts grow with it.'],
        ['Formulas You Can Trust', 'Good practice',
            'Put assumptions in labelled cells instead of inside formulas, use the same formula down a column, and check totals in ' .
            'a second way.', 'Do not hide errors with IFERROR until you know what causes them.'],
        ['Charts That Answer a Question', 'Good practice',
            'Bars to compare, lines for change over time, and a title that says what the chart shows. Start bar charts at zero.',
            'Remove whatever the reader does not need: 3D effects, extra gridlines, long legends.'],
    ],
    'COM120' => [
        ['Emails That Get an Answer', 'Good practice',
            'A clear subject, the request in the first lines, one topic per email, and who does what by when.',
            'Read it once as the receiver before sending.'],
        ['Meetings Worth Attending', 'Good practice',
            'Send the purpose and agenda beforehand, invite only those needed, and end with decisions, owners and dates.',
            'If there is no decision to make, send a note instead.'],
        ['Giving Feedback', 'Good practice',
            'Describe the situation, the behaviour and its effect, then listen and agree the next step.',
            'Give it soon, in private, and about the work, not the person.'],
    ],
    'MKT130' => [
        ['Set the Goal Before the Channel', 'Good practice',
            'Name the audience, one measurable goal and a budget, then choose channels where that audience already is.',
            'Decide what success looks like before the campaign starts.'],
        ['Honest Advertising', 'ASCI Code',
            'Claims must be truthful and backed by evidence. Paid and influencer posts need a clear label that they are ' .
            'advertising.', 'Put the label where people see it first, not among the hashtags.'],
        ['Consent for Personal Data', 'Good practice',
            'Ask clearly before sending marketing messages, collect only what you need, and make it easy to unsubscribe.',
            'Never add bought contact lists to a mailing.'],
    ],
    'CS140' => [
        ['Readable Code', 'PEP 8',
            'Four spaces, lower_case_names for functions and variables, one import per line, and names that say what a thing is.',
            'Let a formatter do the layout, so reviews are about the logic.'],
        ['Handling Errors', 'Python documentation',
            'Catch only the exceptions you can handle, keep the try block short, and open files using "with" so that they always ' .
            'close.', 'A bare "except:" hides real mistakes, even a typing error.'],
        ['Testing Small Pieces', 'Good practice',
            'Write short functions that do one thing, and test normal, empty and wrong input for each.',
            'When you fix a bug, first write the test that shows it.'],
    ],
    'ACC150' => [
        ['Double Entry', 'Good practice',
            'Every transaction has equal debits and credits. Enter it on its date, with a reference to its document.',
            'A trial balance that agrees can still hold entries in the wrong account.'],
        ['Accruals and Matching', 'Accrual basis',
            'Record income when it is earned and expenses when they are incurred, not when the money moves.',
            'Look for unpaid bills and prepaid costs at every month end.'],
        ['Bank Reconciliation', 'Good practice',
            'Every month, match the cash book with the bank statement and explain each difference.',
            'The person who reconciles should not be the one who makes the payments.'],
    ],
    'ENG190' => [
        ['Speak a Little Every Day', 'Good practice',
            'Ten to fifteen minutes of speaking a day does more than one long session a week. Record yourself and listen back.',
            'Aim to be understood first. Correct one kind of mistake at a time.'],
        ['Learn Words in Phrases', 'Good practice',
            'Note new words inside a whole sentence, use them the same day, and review them after a day, a week and a month.',
            'Learn the words that go together: "make a decision", not only "decision".'],
        ['Listening and Pronunciation', 'Good practice',
            'Listen once for the main idea and again for details, then repeat short parts aloud, copying the stress and rhythm.',
            'Word stress matters more than accent for being understood.'],
    ],
    'PM170' => [
        ['Start with a Project Charter', 'Good practice',
            'Agree the purpose, scope, sponsor, main risks, budget and measures of success before planning the work.',
            'Write down what is out of scope too.'],
        ['Risk Register', 'Good practice',
            'List each risk with its likelihood, impact, owner and response, and review it at every status meeting.',
            'A risk without an owner is not being managed.'],
        ['Changes to the Scope', 'Good practice',
            'Put each request in writing, assess its effect on time, cost and quality, and get approval before starting.',
            'Small unrecorded extras are how projects run late.'],
    ],
];

$cards = [];
foreach ([[$guidelines, false], [$practice, true]] as [$list, $plain]) {
    foreach ($list as $code => $items) {
        foreach ($items as [$heading, $tag, $text, $pearl]) {
            $cards[$code][] = ['heading' => $heading, 'tag' => $tag, 'text' => $text, 'pearl' => $pearl, 'plain' => $plain];
        }
    }
}
// Those of the theme.
$texts = \theme_eadtraining\local\landing_texts::model_texts();
for ($i = 1; isset($texts["tipps_guides_{$i}_heading"]); $i++) {
    if ($for = $texts["tipps_guides_{$i}_course"] ?? '') {
        $card = ['plain' => false];
        foreach (['heading', 'tag', 'text', 'pearl'] as $key) {
            $card[$key] = $texts["tipps_guides_{$i}_{$key}"] ?? '';
        }
        $cards[explode('|', $for)[0]][] = $card;
    }
}

// ---------------------------------------------------------------------------------------------------------------
// The seeded courses of this site.
// ---------------------------------------------------------------------------------------------------------------

cli_writeln("Guidelines on $site ({$CFG->wwwroot})" . ($options['dry-run'] ? ', dry run' : ''));

$allcourses = $DB->get_records_select('course', 'id <> ?', [SITEID], 'sortorder', 'id, shortname, fullname, visible');
$offpage = \theme_eadtraining\local\course_levels::hidden();
// A guideline of a deleted course is on no page: leave it out, as saving would make it one for all courses.
$rows = array_values(array_filter(seedguidelines_cards::all(),
    fn($card) => empty($card['course']) || isset($allcourses[$card['course']])));
$there = [];
foreach ($rows as $card) {
    $there[(int) ($card['course'] ?? 0)][core_text::strtolower(trim($card['heading']))] = true;
}

$seeded = $added = 0;
foreach ($allcourses as $course) {
    if (!preg_match('/^([A-Z]+\d{3})-\d{6}(-\d+)?$/', $course->shortname, $match) || !isset($cards[$match[1]])) {
        continue;
    }
    $seeded++;
    $new = 0;
    foreach ($cards[$match[1]] as $card) {
        if (!isset($there[$course->id][core_text::strtolower($card['heading'])])) {
            $rows[] = ['show' => true, 'course' => (int) $course->id, 'button' => '', 'link' => ''] + $card;
            $new++;
        }
    }
    $added += $new;
    $note = !$course->visible ? '  NOTE  hidden course, so not on the page'
        : (in_array((int) $course->id, $offpage) ? '  NOTE  unticked in Course levels, so not on the page' : '');
    cli_writeln("  OK    {$course->shortname} {$course->fullname}: $new to add, " . (count($cards[$match[1]]) - $new) .
        " there already$note");
}
if (!$seeded) {
    cli_error('No seeded course on this site: run seed.php, seedpsychiatry.php or seedpsychology.php first.');
}

$level = \theme_eadtraining\local\landing_cards::level('guides');
$levelnames = array_column(\theme_eadtraining\local\course_levels::levels(), 'name', 'id');
$rolelevel = \theme_eadtraining\local\landing_cards::LEVELS['guides'];
$newlevel = $options['keeplevel'] ? $level
    : (\theme_eadtraining\local\landing_texts::is_tipps() && isset($levelnames[$rolelevel]) ? $rolelevel : 0);
$forrole = $newlevel === $rolelevel && \theme_eadtraining\local\landing_texts::is_tipps();
cli_writeln('  NOTE  The page ' . ($newlevel === $level ? 'shows' : 'is set to show') . ' the guidelines of ' .
    ($newlevel ? "the courses of the level \"" . ($levelnames[$newlevel] ?? $newlevel) . '"' .
        ($forrole ? ' and of those the plans sell to Practitioners' : '') : 'every course'));
if (isset(\theme_eadtraining\local\landing_sections::hidden()['guides'])) {
    cli_writeln('  NOTE  The Guidelines section is hidden: show it in Appearance > Landing page texts and faculty');
}

if ($options['dry-run']) {
    cli_writeln("\nDry run: $added guidelines for $seeded courses would be added, nothing was changed.");
    exit(0);
}
if (!$added && $level === $newlevel) {
    cli_writeln("\nAll guidelines are there already, nothing was changed.");
    exit(0);
}

// ---------------------------------------------------------------------------------------------------------------
// Save them as the admin form does. A card that is not shown has no "show", like an unticked box.
// ---------------------------------------------------------------------------------------------------------------

foreach ($rows as $i => $row) {
    $rows[$i]['order'] = $i + 1;
}
\theme_eadtraining\local\landing_cards::save('guides', $rows,
    \theme_eadtraining\local\landing_cards::is_separate('guides'), $newlevel);

cli_writeln("\nGuidelines on $site finished: $added added, for $seeded courses.");
cli_writeln('See them at ' . \theme_eadtraining\local\landing_cards::page_url('guides'));
