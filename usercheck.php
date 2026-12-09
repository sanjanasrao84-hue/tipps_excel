<?php
// Why does a user see no data after logging in? Reports what that user can reach, and with --fix makes their
// courses available.
//
//   php usercheck.php --user=varun.joshi            report only, changes nothing (TENANT=<slug> for a tenant)
//   php usercheck.php --user=varun.joshi --fix      also repair:
//       - unsuspends and confirms the account;
//       - reactivates suspended or expired enrolments, and removes enrolment end dates that have passed;
//       - with no active enrolment left, enrols the user in every course of the site with their role
//         (Practitioner / Psychologist from the seeded department, Student otherwise; --role=<shortname> to choose);
//       - purges the caches, so the Dashboard, My courses and Latest updates show it at once.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/enrollib.php');

[$options, $unrecognised] = cli_get_params(['user' => '', 'fix' => false, 'role' => '', 'help' => false],
    ['u' => 'user', 'h' => 'help']);
if ($unrecognised) {
    cli_error('Unknown option: ' . implode(', ', $unrecognised));
}
if ($options['help'] || $options['user'] === '') {
    echo "Usage: php usercheck.php --user=<username> [--fix] [--role=student|practitioner|psychologist]\n" .
        "       (TENANT=<slug> for a tenant)\n";
    exit($options['help'] ? 0 : 1);
}
$fix = (bool) $options['fix'];

echo 'Site: ' . (getenv('TENANT') ?: '(main site)') . "  {$CFG->wwwroot}  (database {$CFG->dbname})\n\n";

$user = $DB->get_record('user', ['username' => core_text::strtolower(trim($options['user'])),
    'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0]);
if (!$user) {
    $like = $DB->get_records_select('user', 'deleted = 0 AND ' . $DB->sql_like('username', ':u', false),
        ['u' => '%' . $DB->sql_like_escape(explode('.', trim($options['user']))[0]) . '%'], 'username', 'id, username', 0, 15);
    cli_error("No user '{$options['user']}' on this site." . ($like ? ' Similar usernames: ' .
        implode(', ', array_map(fn($u) => $u->username, $like)) : ' (Did you set TENANT for the right tenant?)'));
}
$say = fn(string $label, $value) => printf("%-30s %s\n", $label, $value);
$problems = [];
$fixed = [];

// 1. The account.
$say('User', fullname($user) . " ($user->username, id $user->id, $user->email)");
$say('Department', $user->department ?: '-');
$say('Suspended', $user->suspended ? 'YES' : 'no');
$say('Confirmed', $user->confirmed ? 'yes' : 'NO');
$say('Site admin', is_siteadmin($user) ? 'yes' : 'no');
if ($user->suspended || !$user->confirmed) {
    $problems[] = 'The account is suspended or not confirmed.';
    if ($fix) {
        $DB->update_record('user', (object) ['id' => $user->id, 'suspended' => 0, 'confirmed' => 1]);
        $fixed[] = 'account unsuspended and confirmed';
    }
}

// 2. Enrolments.
$now = time();
$rows = $DB->get_records_sql(
    "SELECT ue.id, ue.status, ue.timestart, ue.timeend, e.enrol, e.status AS instancestatus, e.id AS enrolid,
            c.id AS courseid, c.shortname, c.visible
       FROM {user_enrolments} ue
       JOIN {enrol} e ON e.id = ue.enrolid
       JOIN {course} c ON c.id = e.courseid
      WHERE ue.userid = ?
   ORDER BY c.shortname, e.enrol", [$user->id]);
echo "\nEnrolments:\n";
if (!$rows) {
    echo "    none\n";
}
$active = 0;
foreach ($rows as $r) {
    $why = [];
    if ((int) $r->status !== ENROL_USER_ACTIVE) {
        $why[] = 'enrolment SUSPENDED';
    }
    if ((int) $r->instancestatus !== ENROL_INSTANCE_ENABLED) {
        $why[] = "enrolment method '$r->enrol' DISABLED in the course";
    }
    if ($r->timestart > $now) {
        $why[] = 'starts ' . userdate($r->timestart);
    }
    if ($r->timeend && $r->timeend < $now) {
        $why[] = 'ENDED ' . userdate($r->timeend);
    }
    if (!$r->visible) {
        $why[] = 'course HIDDEN';
    }
    $roles = get_user_roles(context_course::instance($r->courseid), $user->id, false);
    printf("    %-22s %-8s %-40s roles: %s\n", $r->shortname, $r->enrol, $why ? implode(', ', $why) : 'active',
        implode(', ', array_map(fn($ra) => $ra->shortname, $roles)) ?: 'NONE');
    if (!$why && $roles) {
        $active++;
    }
    if (!$roles) {
        $problems[] = "No role in $r->shortname: enrolled, but the course shows nothing.";
    }
    if ($fix && $why) {
        if ($r->enrol === 'lmssub' && class_exists('\local_lmssub\access_engine')) {
            // Subscription enrolments follow the subscription: give the course an "allow" override instead.
            $DB->delete_records('local_lmssub_override', ['userid' => $user->id, 'courseid' => $r->courseid]);
            $DB->insert_record('local_lmssub_override', (object) ['userid' => $user->id, 'courseid' => $r->courseid,
                'action' => 'allow', 'reason' => 'usercheck.php --fix: demo account made available',
                'actorid' => get_admin()->id, 'timecreated' => $now]);
            \local_lmssub\access_engine::sync_user((int) $user->id, [(int) $r->courseid]);
        } else {
            $DB->update_record('user_enrolments', (object) ['id' => $r->id, 'status' => ENROL_USER_ACTIVE,
                'timestart' => min((int) $r->timestart, $now), 'timeend' => 0]);
        }
        if ((int) $r->instancestatus !== ENROL_INSTANCE_ENABLED) {
            $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['id' => $r->enrolid]);
        }
        $fixed[] = "$r->shortname: enrolment made active";
    }
}

// 3. Subscriptions.
if ($DB->get_manager()->table_exists('local_lmssub_sub')) {
    $subs = $DB->get_records_sql("SELECT s.*, p.name FROM {local_lmssub_sub} s JOIN {local_lmssub_plan} p ON p.id = s.planid
                                   WHERE s.userid = ?", [$user->id]);
    echo "\nSubscriptions:\n";
    if (!$subs) {
        echo "    none (enrolled directly, if at all)\n";
    }
    foreach ($subs as $s) {
        printf("    %-50s status %-10s %s - %s\n", format_string($s->name), $s->status ?? '?',
            userdate($s->timestart, '%d %b %Y'), $s->timeend ? userdate($s->timeend, '%d %b %Y') : 'no end');
    }
}

// 4. What the user's pages show, computed as the user.
\core\session\manager::set_user($user);
$my = enrol_get_my_courses('id, shortname', 'fullname ASC');
echo "\nWhat " . fullname($user) . " sees:\n";
$say('    My courses', count($my) . ($my ? ' (' . implode(', ', array_map(fn($c) => $c->shortname, $my)) . ')' : ''));
if (class_exists('\theme_eadtraining\local\teaching')) {
    $teaching = \theme_eadtraining\local\teaching::course_ids((int) $user->id);
    $say('    Teacher\'s Dashboard', $teaching ? 'yes, ' . count($teaching) . ' course(s) taught' : 'no (learner Dashboard)');
}
if (class_exists('\block_courseupdates\local\feed')) {
    try {
        \cache::make('block_courseupdates', 'feed')->purge();
        $say('    Latest updates', \block_courseupdates\local\feed::fetch(0, 50)['total'] . ' updates');
    } catch (\Throwable $e) {
        $say('    Latest updates', 'FAILED: ' . get_class($e) . ': ' . $e->getMessage() . ' at ' .
            basename($e->getFile()) . ':' . $e->getLine());
        $problems[] = 'Building the Latest updates list fails (above): the page shows an error or nothing.';
    }
}
if (class_exists('\block_course_announcements\local\announcements')) {
    try {
        $say('    Announcements', count(\block_course_announcements\local\announcements::fetch(50)['items'] ?? []) . ' shown');
    } catch (\Throwable $e) {
        $say('    Announcements', 'not available: ' . $e->getMessage());
    }
}
// 3a. The My courses page (my/courses.php): enabled, its Course overview block, and which tab the courses fall in.
echo "\nMy courses page:\n";
$say('    Enabled (enablemycourses)', !empty($CFG->enablemycourses) ? 'yes' : 'NO: the page and its menu item are off');
if (empty($CFG->enablemycourses)) {
    if ($fix) {
        set_config('enablemycourses', 1);
        // The primary menu is cached per user in the navigation cache.
        purge_caches(['muc' => true]);
        echo "    FIXED: switched My courses on.\n";
    } else {
        $problems[] = 'My courses is switched off: Site administration > Appearance > Navigation > "Enable My courses".';
    }
}
$mypage = $DB->get_record('my_pages', ['userid' => null, 'name' => '__courses', 'private' => 0]);
if (!$mypage) {
    $say('    Page definition', 'MISSING (my_pages __courses)');
    $problems[] = 'The My courses page definition is missing: run admin/cli/upgrade.php, or reinstall block_myoverview.';
} else {
    $blocks = $DB->get_records_sql("SELECT bi.id, bi.blockname, bi.defaultregion, bp.visible
                                      FROM {block_instances} bi
                                      JOIN {context} ctx ON ctx.id = bi.parentcontextid
                                 LEFT JOIN {block_positions} bp ON bp.blockinstanceid = bi.id
                                     WHERE bi.pagetypepattern = 'my-index' AND bi.subpagepattern = :sub
                                           AND ctx.contextlevel = :sys",
        ['sub' => (string) $mypage->id, 'sys' => CONTEXT_SYSTEM]);
    $say('    Blocks on the page', $blocks ? implode(', ', array_map(fn($b) => $b->blockname . ' (' . $b->defaultregion .
        ($b->visible === '0' ? ', HIDDEN' : '') . ')', $blocks)) : 'NONE');
    if (!array_filter($blocks, fn($b) => $b->blockname === 'myoverview')) {
        $problems[] = 'The My courses page has no Course overview block, so it shows no courses. Fix with --fix.';
        if ($fix) {
            $page = new moodle_page();
            $page->set_context(context_system::instance());
            $page->set_pagetype('my-index');
            $page->set_subpage((string) $mypage->id);
            $page->blocks->add_region('content');
            $page->blocks->add_block('myoverview', 'content', 0, false, 'my-index', (string) $mypage->id);
            echo "    FIXED: added the Course overview block to My courses.\n";
        }
    }
    $myoverview = $DB->get_record('block', ['name' => 'myoverview']);
    $say('    Course overview plugin', $myoverview ? ($myoverview->visible ? 'enabled' : 'DISABLED') : 'MISSING');
    if ($myoverview && !$myoverview->visible) {
        $problems[] = 'The Course overview block is disabled: Site administration > Plugins > Blocks > Manage blocks.';
    }
}
// Course overview starts on "In progress": courses that ended or have not started are on other tabs only.
$now = time();
$tabs = ['in progress' => 0, 'future' => 0, 'past' => 0, 'removed from view' => 0];
foreach (enrol_get_my_courses('id, startdate, enddate') as $course) {
    if (get_user_preferences('block_myoverview_hidden_course_' . $course->id, 0)) {
        $tabs['removed from view']++;
    } else if ($course->startdate > $now) {
        $tabs['future']++;
    } else if ($course->enddate && $course->enddate < $now) {
        $tabs['past']++;
    } else {
        $tabs['in progress']++;
    }
}
$say('    Courses by tab', implode(', ', array_map(fn($k, $v) => "$v $k", array_keys($tabs), $tabs)));
$say('    Tab it opens on', get_user_preferences('block_myoverview_user_grouping_preference', 'all (default)'));

// 4a. Announcements in detail: each course's Announcements forum, and why its posts are (not) shown.
if (class_exists('\block_course_announcements\local\announcements')) {
    echo "\nAnnouncements, step by step:\n";
    $say('    Web service', $DB->record_exists('external_functions',
        ['name' => 'block_course_announcements_get_announcements']) ? 'registered' : 'MISSING: run admin/cli/upgrade.php');
    $taught = class_exists('\theme_eadtraining\local\teaching')
        ? \theme_eadtraining\local\teaching::course_ids((int) $user->id) : [];
    if ($taught) {
        echo "    Teaches, so only the courses taught count: " . implode(', ', $taught) . "\n";
    }
    $mycourses = enrol_get_my_courses('id, shortname');
    foreach ($mycourses as $course) {
        $forums = $DB->get_records('forum', ['course' => $course->id, 'type' => 'news'], '', 'id');
        $line = [];
        if (!$forums) {
            $line[] = 'NO Announcements forum';
        }
        foreach ($forums as $forum) {
            $cm = get_fast_modinfo($course->id)->instances['forum'][$forum->id] ?? null;
            $discussions = $DB->count_records('forum_discussions', ['forum' => $forum->id]);
            $line[] = "$discussions discussions";
            if (!$cm) {
                $line[] = 'forum NOT on the course page';
            } else {
                if (!$cm->uservisible) {
                    $line[] = 'forum HIDDEN from the user';
                }
                if (!has_capability('mod/forum:viewdiscussion', context_module::instance($cm->id))) {
                    $line[] = 'NO mod/forum:viewdiscussion';
                }
            }
        }
        if ($taught && !in_array((int) $course->id, array_map('intval', $taught), true)) {
            $line[] = 'not taught by the user: left out';
        }
        printf("    %-22s %s\n", $course->shortname, implode(', ', $line));
    }
    try {
        $result = \block_course_announcements\local\announcements::fetch(50);
        $say('    Announcements shown', $result['total']);
        foreach (array_slice($result['items'], 0, 6) as $item) {
            echo "        - " . strip_tags($item['coursename']) . ': ' . strip_tags($item['title']) . "\n";
        }
        if (!$result['total']) {
            $problems[] = 'The user sees no announcements: see "Announcements, step by step" above.';
        }
    } catch (\Throwable $e) {
        $say('    Announcements shown', 'FAILED: ' . get_class($e) . ': ' . $e->getMessage() . ' at ' .
            basename($e->getFile()) . ':' . $e->getLine());
        $problems[] = 'Loading the announcements fails (above).';
    }
}

// 4b. Latest updates in detail: where its items come from and where they are lost.
if (class_exists('\block_courseupdates\local\feed')) {
    echo "\nLatest updates, step by step:\n";
    $plugin = core_plugin_manager::instance()->get_plugin_info('block_courseupdates');
    $say('    Block installed', $plugin && $plugin->is_installed_and_upgraded() ? 'yes (version ' . $plugin->versiondb . ')'
        : 'NO: run admin/cli/upgrade.php');
    if (!$plugin || !$plugin->is_installed_and_upgraded()) {
        $problems[] = 'block_courseupdates is not installed or not upgraded on this site: run admin/cli/upgrade.php.';
    }
    $say('    Web service', $DB->record_exists('external_functions', ['name' => 'block_courseupdates_get_updates'])
        ? 'registered' : 'MISSING');
    $stores = (string) get_config('tool_log', 'enabled_stores');
    $say('    Log stores enabled', $stores ?: 'NONE');
    if (strpos($stores, 'logstore_standard') === false) {
        $problems[] = 'The standard log store is off, so nothing is logged and Latest updates only shows deadlines. ' .
            'Turn it on in Site administration > Plugins > Logging > Manage log stores.';
    }
    $types = get_config('block_courseupdates', 'types');
    $say('    Kinds of update shown', $types === false ? '(not set: all)' : ($types === '' ? 'NONE ticked' : $types));
    if ($types === '') {
        $problems[] = 'No kind of update is ticked in the block settings, so the list is always empty.';
    }
    $days = (int) get_config('block_courseupdates', 'days') ?: \block_courseupdates\local\feed::DEFAULT_DAYS;
    $say('    Days looked back', $days);

    $feedcourses = \block_courseupdates\local\feed::courses();
    $say('    Courses looked at', count($feedcourses));
    if ($feedcourses && $DB->get_manager()->table_exists('logstore_standard_log')) {
        [$in, $params] = $DB->get_in_or_equal(array_keys($feedcourses), SQL_PARAMS_NAMED);
        $since = time() - $days * DAYSECS;
        $total = $DB->count_records_select('logstore_standard_log', "courseid $in", $params);
        $recent = $DB->get_records_sql_menu(
            "SELECT eventname, COUNT(1) FROM {logstore_standard_log}
              WHERE courseid $in AND timecreated >= :since GROUP BY eventname ORDER BY COUNT(1) DESC",
            $params + ['since' => $since]);
        $own = $DB->count_records_select('logstore_standard_log', "courseid $in AND timecreated >= :since AND userid = :me",
            $params + ['since' => $since, 'me' => $user->id]);
        $say('    Log entries in those courses', "$total in all, " . array_sum($recent) . " in the last $days days ($own by this user)");
        foreach (array_slice($recent, 0, 12, true) as $name => $n) {
            printf("        %-50s %d\n", $name, $n);
        }
        if (!$total) {
            $problems[] = 'Nothing is logged in the user\'s courses: Latest updates has nothing to show. Seed again ' .
                '(seed.php / seedtenants.php) with the standard log store on.';
        } else if (!array_sum($recent)) {
            $problems[] = "The log entries of the user's courses are all older than $days days.";
        }
        $viewers = [];
        foreach ($feedcourses as $course) {
            $viewers[$course->id] = new \block_courseupdates\local\viewer($course, (int) $user->id);
        }
        try {
            $fromlog = \block_courseupdates\local\source\logstore::collect($viewers, $since);
            $fromcalendar = \block_courseupdates\local\source\calendar::collect($viewers, $since);
            $bytype = array_count_values(array_column(array_merge($fromlog, $fromcalendar), 'type'));
            arsort($bytype);
            $say('    Items the user may see', count($fromlog) . ' from the log, ' . count($fromcalendar) .
                ' deadlines' . ($bytype ? ' (' . implode(', ', array_map(fn($t, $n) => "$t $n", array_keys($bytype), $bytype)) . ')' : ''));
            if (array_sum($recent) > $own && !$fromlog) {
                $problems[] = 'There are recent log entries by others in the user\'s courses, but none passes the ' .
                    'visibility checks for this user. Paste this output so the cause can be found.';
            }
        } catch (\Throwable $e) {
            $say('    Items the user may see', 'FAILED: ' . get_class($e) . ': ' . $e->getMessage() . ' at ' .
                basename($e->getFile()) . ':' . $e->getLine());
            $problems[] = 'Collecting the updates fails (above).';
        }
    }
    $build = $CFG->dirroot . '/blocks/courseupdates/amd/build/updates.min.js';
    $say('    JavaScript built', is_file($build) ? 'yes' : 'NO (amd/build/updates.min.js missing)');
}

\core\session\manager::set_user(get_admin());

// 5. Nothing reachable: enrol them.
if (!$my) {
    $problems[] = 'The user has no course they can open, so the Dashboard, My courses and Latest updates are empty.';
    if ($fix && !$active) {
        $rolename = $options['role'] ?: (in_array(core_text::strtolower((string) $user->department),
            ['practitioner', 'psychologist'], true) ? core_text::strtolower($user->department) : 'student');
        $roleid = $DB->get_field('role', 'id', ['shortname' => $rolename]);
        if (!$roleid) {
            cli_error("No role '$rolename' on this site: run admin/cli/upgrade.php, or pass --role=student.");
        }
        $manual = enrol_get_plugin('manual');
        foreach ($DB->get_records_select('course', 'id <> ?', [SITEID], 'sortorder', 'id, shortname') as $course) {
            $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
            if (!$instance) {
                $instance = $DB->get_record('enrol', ['id' => $manual->add_default_instance(get_course($course->id))]);
            }
            if ((int) $instance->status !== ENROL_INSTANCE_ENABLED) {
                $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['id' => $instance->id]);
            }
            $manual->enrol_user($instance, $user->id, $roleid, $now - DAYSECS, 0, ENROL_USER_ACTIVE);
            $fixed[] = "$course->shortname: enrolled as $rolename";
        }
    }
}

if ($fixed) {
    purge_all_caches();
    $fixed[] = 'caches purged';
}

echo "\n";
if ($problems) {
    echo "PROBLEMS:\n";
    foreach (array_unique($problems) as $i => $p) {
        echo '  ' . ($i + 1) . ". $p\n";
    }
} else {
    echo "Nothing wrong found: the user can open " . count($my) . " course(s).\n";
}
if ($fixed) {
    echo "\nFIXED:\n  - " . implode("\n  - ", $fixed) . "\nLog out and in again as {$user->username} to see it.\n";
} else if ($problems) {
    echo "\nRun again with --fix to repair this.\n";
}
