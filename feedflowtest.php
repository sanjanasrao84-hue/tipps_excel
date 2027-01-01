<?php
/**
 * Tests the way from a subscription to reading and writing the Featured Feed, with the site's own code.
 *
 *   php feedflowtest.php                       the main site
 *   $env:TENANT="tipps"; php feedflowtest.php  a tenant
 *
 * Part 1 only reads: can people of this site subscribe now, and who can write in the feed?
 * Part 2 makes test people, plans and a payment account, pays for the plans, and reads and writes the feed as those people.
 * All of it runs in one database transaction that is always undone, so nothing stays on the site. No payment gateway is
 * contacted and no email is sent. The payments themselves are tested in more detail by subflowtest.php.
 *
 * Exit code: 0 when every check of part 2 passes, 1 otherwise.
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/filelib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');

use local_editorial\editor_role;
use local_editorial\form\post_form;
use local_editorial\post;
use local_editorial\system_updates;
use local_lmssub\access_engine;
use local_lmssub\plan_manager;
use local_lmssub\subscription_manager as subs;
use paygw_lmspay\order_manager;
use theme_eadtraining\local\home_feed;

$CFG->noemailever = true; // This run only.
$passed = 0;
$failed = [];

/**
 * Reports one check.
 *
 * @param string $name
 * @param bool $ok
 * @param string $detail shown when it fails
 */
function check(string $name, bool $ok, string $detail = ''): void {
    global $passed, $failed;
    if ($ok) {
        $passed++;
    } else {
        $failed[] = $name;
    }
    cli_writeln(($ok ? '  PASS  ' : '  FAIL  ') . $name . (!$ok && $detail !== '' ? "\n        $detail" : ''));
}

cli_writeln('Site: ' . (getenv('TENANT') ?: '(main site)') . "  $CFG->wwwroot");
foreach (['local_lmssub', 'local_editorial', 'paygw_lmspay'] as $plugin) {
    if (!get_config($plugin, 'version')) {
        cli_error("$plugin is not installed: run admin/cli/upgrade.php first.");
    }
}

// ---------------------------------------------------------------------------------------------------------------
cli_writeln("\n1. This site now (read only)");
$code = new stdClass();
(function () use (&$code, $CFG) {
    $plugin = new stdClass();
    require($CFG->dirroot . '/local/editorial/version.php');
    $code = $plugin;
})();
$upgrade = get_config('local_editorial', 'version') < $code->version;
cli_writeln('  Upgrade: ' . ($upgrade ? 'STILL TO DO (plans.bat, 4)' : 'done'));
cli_writeln('  Role Feed editor: ' . (editor_role::id() ? 'there, given to ' . count(editor_role::userids()) . ' user(s)'
    : 'NOT THERE YET, the upgrade makes it'));
cli_writeln('  People with the permission to write (not by role): ' . count(post::writers()));
cli_writeln('  Published posts in the feed: ' . $DB->count_records(post::TABLE, ['published' => 1]));
$feeds = system_updates::feeds_id();
if ((int) get_config('local_lmssub', 'version') < access_engine::FEED_VERSION) {
    cli_error('The subscriptions must be upgraded first: run admin/cli/upgrade.php (plans.bat, 4).');
}
cli_writeln('  Plans that include the feed: ' . (implode(', ', $DB->get_fieldset_select('local_lmssub_plan', 'name', 'feed = 1'))
    ?: 'NONE, so everyone reads it, visitors too'));
$blockers = [];
if (plan_manager::prices_hidden()) {
    $blockers[] = 'the setting "Prices not decided yet" is on, which stops every purchase and renewal';
}
if (!plan_manager::get_payment_account_id()) {
    $blockers[] = 'no payment account is chosen in the subscription settings';
}
cli_writeln($blockers ? "  People CANNOT subscribe now:\n    - " . implode("\n    - ", $blockers)
    : '  People can subscribe now (gateways: see subflowtest.php).');

// ---------------------------------------------------------------------------------------------------------------
cli_writeln("\n2. The whole way with test data (undone at the end)");
$PAGE->set_context(context_system::instance());
$counts = fn() => array_map(fn($t) => $DB->count_records($t), ['user', 'course', 'role', 'role_assignments', 'local_lmssub_plan',
    'local_lmssub_sub', 'local_lmssub_order', 'payments', 'payment_accounts', 'paygw_lmspay_order', post::TABLE, 'files']);
$before = $counts();
$transaction = $DB->start_delegated_transaction();
$error = null;
$tag = 'feedflow' . random_int(100000, 999999);
try {
    // Settings for this run only, in memory: nothing is saved.
    $CFG->paygw_plugins_sortorder = 'lmspay,razorpay';
    $CFG->forced_plugin_settings['local_lmssub'] = array_merge($CFG->forced_plugin_settings['local_lmssub'] ?? [],
        ['enablecoursesubs' => 1, 'enablefullsubs' => 1, 'hideprices' => 0]);
    $CFG->forced_plugin_settings['paygw_lmspay'] = array_merge($CFG->forced_plugin_settings['paygw_lmspay'] ?? [],
        ['surcharge' => 0]);
    $admin = get_admin();
    \core\session\manager::set_user($admin);

    $newuser = fn(string $n) => $DB->get_record('user', ['id' => user_create_user((object) ['username' => "$tag$n",
        'password' => 'Test@1a' . random_string(12), 'firstname' => 'Flow', 'lastname' => "Test $n",
        'email' => "$tag$n@example.invalid", 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id])], '*', MUST_EXIST);
    $reader = $newuser('channel');
    $learner = $newuser('course');
    $editor = $newuser('editor');
    $category = (int) $DB->get_field_sql('SELECT MIN(id) FROM {course_categories}');
    $course = (int) create_course((object) ['fullname' => "$tag course", 'shortname' => $tag, 'category' => $category])->id;
    $feeds = $feeds ?: (int) create_course((object) ['fullname' => "$tag feeds", 'shortname' => "{$tag}f",
        'idnumber' => system_updates::FEEDS_IDNUMBER, 'category' => $category])->id;

    $account = \core_payment\helper::save_payment_account((object) ['name' => $tag, 'idnumber' => $tag, 'enabled' => 1,
        'contextid' => context_system::instance()->id]);
    $CFG->forced_plugin_settings['local_lmssub']['paymentaccount'] = $account->get('id');
    \core_payment\helper::save_payment_gateway((object) ['accountid' => $account->get('id'), 'gateway' => 'lmspay', 'enabled' => 1,
        'config' => json_encode(['provider' => 'model', 'brandname' => 'Flow test'])]);
    $student = enrol_get_plugin('lmssub')->get_student_roleid();
    $newplan = fn(string $name, int $courseid, int $feed): int => (int) plan_manager::save_plan((object) ['name' => "$tag $name",
        'type' => plan_manager::TYPE_COURSE, 'active' => 1, 'devicelimit' => 1, 'gracedays' => 0, 'roleids' => [$student],
        'courses' => [$courseid], 'feed' => $feed, 'prices' => [['durationdays' => 30, 'amount' => 200]]]);
    $channel = $newplan('channel', $feeds, 1);
    $courseplan = $newplan('course plan', $course, 0);

    $pay = function (int $planid, stdClass $user): array {
        \core\session\manager::set_user($user);
        $order = order_manager::create('local_lmssub', 'plan', (int) array_key_first(plan_manager::get_prices($planid)), (int) $user->id);
        return order_manager::complete($order['reference'], (int) $user->id, 'netbanking', ['value' => 'SBIN']);
    };
    $tabs = function (stdClass $user): string {
        \core\session\manager::set_user($user);
        $tabs = array_column(home_feed::export()['tabs'], 'key');
        sort($tabs);
        return implode(',', $tabs);
    };
    // Opens the page to write a post as a user: true, or the code of the error.
    $openwrite = function (stdClass $user) {
        \core\session\manager::set_user($user);
        try {
            post::setup_page(new moodle_url('/local/editorial/edit.php'));
            return true;
        } catch (moodle_exception $e) {
            return $e->errorcode;
        }
    };
    // Sends the form of that page as the current user, as the browser does.
    $write = function (string $title, int $published): int {
        $sent = post_form::mock_ajax_submit(['id' => 0, 'kind' => 'blog', 'title' => $title, 'summary' => '', 'url' => '',
            'anonymous' => 0, 'published' => $published, 'topics' => '_qf__force_multiselect_submission',
            'content_editor' => ['text' => '<p>Test.</p>', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'image_filemanager' => file_get_unused_draft_itemid()]);
        $form = new post_form(null, null, 'post', '', null, true, $sent);
        $data = $form->get_data();
        if (!$data) {
            throw new coding_exception('The form was not accepted: ' . json_encode($form->validation($sent, [])));
        }
        return post::save_form($data);
    };
    $sees = function (stdClass $user, int $postid): bool {
        \core\session\manager::set_user($user);
        return post::get($postid) !== null;
    };
    $adminpost = post::save((object) ['kind' => 'blog', 'title' => "$tag admin", 'content' => '<p>Text</p>',
        'contentformat' => FORMAT_HTML, 'published' => 1]);

    cli_writeln(' Before subscribing');
    check('Someone without a plan cannot open a post', !$sees($reader, $adminpost));
    \core\session\manager::set_user(guest_user());
    check('A visitor cannot open a post', post::get($adminpost) === null);

    cli_writeln(' Subscribing to the channel');
    [$ok, $message] = $pay($channel, $reader);
    check('The payment completes', $ok, (string) $message);
    $sub = subs::find_current((int) $reader->id, $channel);
    check('The subscription is active', $sub && $sub->status === subs::STATUS_ACTIVE);
    check('Home shows the Featured Feed only', ($got = $tabs($reader)) === 'feed', "tabs: $got");
    check('They can open a post', $sees($reader, $adminpost));
    check('They cannot write', $openwrite($reader) === 'error_cannotwrite' && !post::can_write());

    cli_writeln(' Subscribing to a plan with a course');
    [$ok, $message] = $pay($courseplan, $learner);
    check('The payment completes', $ok, (string) $message);
    check('Home shows course and system updates, not the feed', ($got = $tabs($learner)) === 'course,system', "tabs: $got");
    check('They cannot open a post of the feed', !$sees($learner, $adminpost));
    check('They cannot write', $openwrite($learner) === 'error_cannotwrite');
    [$ok, $message] = $pay($channel, $learner);
    check('Paying for the channel too opens the feed', $ok && ($got = $tabs($learner)) === 'course,feed,system'
        && $sees($learner, $adminpost), (string) $message);
    subs::expire(subs::find_current((int) $learner->id, $channel), 'feedflowtest.php');
    check('When the channel ends, the feed closes again', ($got = $tabs($learner)) === 'course,system'
        && !$sees($learner, $adminpost), "tabs: $got");

    cli_writeln(' Writing as a Feed editor');
    [$ok, $message] = $pay($channel, $editor);
    check('A subscriber who is not an editor yet cannot write', $ok && $openwrite($editor) === 'error_cannotwrite', (string) $message);
    \core\session\manager::set_user($admin);
    role_assign(editor_role::ensure(), $editor->id, context_system::instance()->id);
    check('With the role, the page to write opens', ($got = $openwrite($editor)) === true, (string) $got);
    $own = $write("$tag own", 1);
    $draft = $write("$tag draft", 0);
    check('The post is saved and in the feed', isset(post::published(20)[$own]));
    check('A draft is not in the feed', !isset(post::published(20)[$draft]));
    check('They may change and delete a post of an administrator', post::can_edit(post::get($adminpost)));
    check('They cannot choose who writes or post system updates', !post::can_manage() && system_updates::write_url() === '');

    cli_writeln(' Reading what the editor wrote');
    check('The channel subscriber sees the post', $sees($reader, $own));
    check('The channel subscriber does not see the draft', !$sees($reader, $draft));
    check('The course plan subscriber does not see the post', !$sees($learner, $own));
    \core\session\manager::set_user($editor);
    post::delete($own);
    check('The editor deletes the post: it is gone for the subscriber', !$sees($reader, $own));
    \core\session\manager::set_user($admin);
    role_unassign(editor_role::id(), $editor->id, context_system::instance()->id);
    check('Without the role they cannot write any more', $openwrite($editor) === 'error_cannotwrite');
    check('They still read the feed with their subscription', $sees($editor, $adminpost));
} catch (Throwable $e) {
    $error = $e;
} finally {
    $DB->force_transaction_rollback();
    // Nothing that was cached during the test may outlive it.
    \core\session\manager::set_user(get_admin());
    plan_manager::reset_caches();
    accesslib_clear_all_caches(true);
    cache_helper::purge_by_event('changesincoursecat');
    cache_helper::purge_by_event('changesincourse');
    if (get_config('block_courseupdates', 'version')) {
        \cache::make('block_courseupdates', 'feed')->purge();
    }
}

if ($error) {
    cli_writeln('  STOPPED: ' . get_class($error) . ': ' . $error->getMessage() . (empty($error->debuginfo) ? '' :
        "\n  Debug: $error->debuginfo") . "\n  at " . $error->getFile() . ':' . $error->getLine());
}
$undone = $before === $counts();
cli_writeln("\n" . ($undone ? 'The test data is gone: the site is as it was.'
    : "WARNING: the number of records differs from before the test. Someone may be using the site, or look for \"$tag\"."));
cli_writeln(($failed || $error ? 'FAIL: ' : 'PASS: ') . "$passed passed, " . count($failed) . ' failed'
    . ($error ? ', stopped before the end' : '') . '.');
exit($failed || $error || !$undone ? 1 : 0);
