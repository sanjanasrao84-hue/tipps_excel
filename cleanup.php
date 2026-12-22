<?php
// Wipes the current data of one site and leaves an empty Moodle with its settings and site admins.
//
//   php cleanup.php           asks you to type the database name, then cleans up
//   php cleanup.php --yes     cleans up without asking
//
// Picks the site like every CLI script: TENANT unset = main site, TENANT=<slug> = that tenant.
// Every site at once: php tenants.php each cleanup.php --yes
//
// Removed: every course (with its activities, enrolments, grades, completion and files), every course category
// but one, every user except the site admins and guest, cohorts, messages and notifications, logs and task logs,
// payments, the lmssub plans / subscriptions / orders, the payment gateway orders, Google Calendar connections and
// role requests. Then the file trash, temp files and caches are emptied.
// Kept: site settings (config), theme settings, plugins, roles, payment accounts, the site admins.
//
// This cannot be undone. Back up the database and dataroot first if you may need the data again.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/cohort/lib.php');

[$options, $unrecognised] = cli_get_params(['yes' => false, 'help' => false], ['y' => 'yes', 'h' => 'help']);
if ($unrecognised) {
    cli_error('Unknown option: ' . implode(', ', $unrecognised));
}
if ($options['help']) {
    echo "Wipes all courses, users (except site admins), payments, subscriptions and logs of this site.\n" .
        "Usage: php cleanup.php [--yes]   (TENANT=<slug> for a tenant)\n";
    exit(0);
}

$site = getenv('TENANT') ?: '(main site)';
echo "Site: $site  {$CFG->wwwroot}\nDatabase: {$CFG->dbname}\n";
if (!$options['yes']) {
    echo "This permanently deletes all courses, users (except site admins), payments, subscriptions and logs.\n";
    echo "Type the database name to confirm: ";
    if (trim((string)fgets(STDIN)) !== $CFG->dbname) {
        cli_error('Aborted: the name did not match, nothing was deleted.');
    }
}

cli_writeln("Cleanup of $site started.");
set_exception_handler(function (\Throwable $e) use ($site) {
    fwrite(STDERR, "Cleanup of $site FAILED: " . $e->getMessage() . "\n");
    exit(1);
});

\core\session\manager::set_user(get_admin());
core_php_time_limit::raise();
raise_memory_limit(MEMORY_HUGE);
$dbman = $DB->get_manager();

// Courses (delete_course also removes their activities, enrolments, grades, completion, files and context).
$courseids = $DB->get_fieldset_select('course', 'id', 'id <> ?', [SITEID]);
foreach ($courseids as $i => $id) {
    delete_course($id, false);
    cli_writeln('Courses: ' . ($i + 1) . '/' . count($courseids));
}
fix_course_sortorder();

// Categories: keep the first top-level one (Moodle needs one), delete the rest.
$categoryids = $DB->get_fieldset_sql('SELECT id FROM {course_categories} WHERE parent = 0 ORDER BY sortorder');
$keep = array_shift($categoryids);
$categoryids = array_merge($categoryids,
    $DB->get_fieldset_select('course_categories', 'id', 'parent = ?', [$keep]));
foreach ($categoryids as $id) {
    if ($DB->record_exists('course_categories', ['id' => $id])) {
        core_course_category::get($id, MUST_EXIST, true)->delete_full(false);
    }
}
cli_writeln('Categories: deleted ' . count($categoryids));

// Users, except guest and the site admins. A site admin that seed.php --siteaccounts added (ID number seed-siteadmin)
// stops being an admin first and goes too.
$seedadmins = $DB->get_fieldset_select('user', 'id', 'idnumber = ? AND deleted = 0', ['seed-siteadmin']);
if ($seedadmins) {
    set_config('siteadmins', implode(',', array_diff(explode(',', $CFG->siteadmins), $seedadmins)));
}
$admins = array_map('intval', explode(',', $CFG->siteadmins));
$users = $DB->get_records_select('user', 'deleted = 0 AND id <> ?', [$CFG->siteguest]);
$deleted = 0;
foreach ($users as $user) {
    if (!in_array((int)$user->id, $admins, true)) {
        delete_user($user);
        $deleted++;
    }
}
cli_writeln("Users: deleted $deleted, kept " . count($admins) . ' site admin(s)');

// Cohorts.
foreach ($DB->get_records('cohort') as $cohort) {
    cohort_delete_cohort($cohort);
}

// Tables that only hold data (no settings): emptied.
$tables = [
    // Messaging and notifications.
    'messages', 'message_read', 'message', 'message_conversations', 'message_conversation_members',
    'message_conversation_actions', 'message_user_actions', 'message_contacts', 'message_contact_requests',
    'message_users_blocked', 'notifications', 'message_popup_notifications', 'message_email_messages',
    // Logs.
    'logstore_standard_log', 'task_log',
    // Payments and subscriptions.
    'payments', 'local_lmssub_plan', 'local_lmssub_price', 'local_lmssub_scope', 'local_lmssub_order',
    'local_lmssub_sub', 'local_lmssub_event', 'local_lmssub_webhook', 'local_lmssub_override', 'local_lmssub_device',
    'paygw_lmspay_order', 'paygw_razorpay', 'paygw_razorpay_order', 'paygw_razorpay_expiry', 'paygw_razorpay_upi',
    // Google Calendar and role requests.
    'local_gcal_connection', 'local_gcal_eventmap', 'local_gcal_eventmeta', 'local_gcal_log',
    'local_rolerequest',
];
foreach ($tables as $table) {
    if ($dbman->table_exists($table)) {
        $DB->delete_records($table);
    }
}
cli_writeln('Data tables: emptied ' . count($tables));

// Files of the deleted courses and users, temp files, caches.
(new \core\task\file_trash_cleanup_task())->execute();
(new \core\task\file_temp_cleanup_task())->execute();
purge_all_caches();

cli_writeln("Cleanup of $site finished successfully.");
