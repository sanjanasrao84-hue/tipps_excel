<?php
/**
 * Tests the subscription flow of one site from plan to payment to course access, with the site's own code.
 *
 *   $env:TENANT="tipps"; php subflowtest.php
 *
 * Part 1 only reads: can learners of this site buy a plan now, and do the current subscriptions match the enrolments?
 * Part 2 creates a test learner, courses, plans and a payment account, and buys, renews, cancels and expires
 * subscriptions with them. All of it runs in one database transaction that is always undone at the end, so nothing
 * stays on the site. No payment gateway is contacted (Razorpay is replaced by a stand-in) and no email is sent.
 *
 * Exit code: 0 when every check of part 2 passes, 1 otherwise.
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->libdir . '/enrollib.php');

use local_lmssub\access_engine;
use local_lmssub\attempt_manager;
use local_lmssub\plan_manager;
use local_lmssub\subscription_manager as subs;
use paygw_lmspay\order_manager;

$CFG->noemailever = true;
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
        cli_writeln("  PASS  $name");
    } else {
        $failed[] = $name;
        cli_writeln("  FAIL  $name" . ($detail !== '' ? "\n        $detail" : ''));
    }
}

/**
 * The learner's subscription enrolment in a course.
 *
 * @param int $userid
 * @param int $courseid
 * @return stdClass|null
 */
function sub_enrolment(int $userid, int $courseid): ?stdClass {
    global $DB;
    return $DB->get_record_sql("SELECT ue.* FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
        WHERE e.enrol = 'lmssub' AND e.courseid = ? AND ue.userid = ?", [$courseid, $userid]) ?: null;
}

/**
 * Whether the subscription enrolment lets the learner in now.
 *
 * @param int $userid
 * @param int $courseid
 * @return bool
 */
function has_access(int $userid, int $courseid): bool {
    $ue = sub_enrolment($userid, $courseid);
    return $ue && (int) $ue->status === ENROL_USER_ACTIVE && (!$ue->timeend || $ue->timeend > time());
}

/** Stand-in for Razorpay: nothing leaves this machine. */
class fake_razorpay extends \paygw_lmspay\razorpay_api {
    /** @var array what fetch_payment() answers */
    public array $payment = [];
    /** @var int number of orders made */
    private int $orders = 0;

    #[\Override]
    protected function request(string $method, string $path, array $data = [], bool $public = false): array {
        throw new coding_exception("The test tried to contact Razorpay: $method $path");
    }

    #[\Override]
    public function create_order(int $amount, string $currency, string $receipt, array $notes): array {
        return ['id' => 'order_TEST' . (++$this->orders) . random_string(8), 'amount' => $amount];
    }

    #[\Override]
    public function fetch_payment(string $paymentid): array {
        return ['id' => $paymentid] + $this->payment;
    }

    #[\Override]
    public function get_methods(bool $fresh = false): array {
        return ['card' => true];
    }

    #[\Override]
    public function verify_signature(string $orderid, string $paymentid, string $signature): bool {
        return $signature === 'good';
    }
}

cli_writeln('Site: ' . (getenv('TENANT') ?: '(main site)') . "  $CFG->wwwroot");
\core\session\manager::set_user(get_admin());

// ---------------------------------------------------------------------------------------------------------------------
cli_writeln("\n1. This site now (read only)");
$blockers = [];
$plans = plan_manager::get_purchasable_plans();
cli_writeln('  Plans on sale: ' . count($plans));
if (!$plans) {
    $blockers[] = 'no plan is on sale';
}
if (plan_manager::prices_hidden()) {
    $blockers[] = 'prices are hidden (Subscriptions > Settings, hideprices), so checkout is closed';
}
$accountid = plan_manager::get_payment_account_id();
if (!$accountid) {
    $blockers[] = 'no payment account: none is enabled, or there are several and none is chosen in the settings';
} else if (!array_filter((new \core_payment\account($accountid))->get_gateways(), fn($g) => $g->get('enabled')
        && in_array('INR', component_class_callback('\paygw_' . $g->get('gateway') . '\gateway', 'get_supported_currencies', [], [])))) {
    $blockers[] = 'the payment account has no enabled gateway that takes INR';
}
cli_writeln($blockers ? "  Learners CANNOT buy now:\n    - " . implode("\n    - ", $blockers) : '  Learners can buy now.');

$mismatches = 0;
$subscribers = $DB->get_fieldset_sql('SELECT DISTINCT userid FROM {local_lmssub_sub}');
foreach ($subscribers as $userid) {
    $overrides = $DB->get_records_menu('local_lmssub_override', ['userid' => $userid], '', 'courseid, action');
    foreach (access_engine::compute_user_access((int) $userid) as $courseid => $access) {
        if (($overrides[$courseid] ?? '') !== 'block' && !has_access((int) $userid, (int) $courseid)) {
            $mismatches++;
            cli_writeln("  User id $userid has paid access to course id $courseid but is not enrolled.");
        }
    }
}
cli_writeln('  Subscribers: ' . count($subscribers) . ", missing enrolments: $mismatches");

// ---------------------------------------------------------------------------------------------------------------------
cli_writeln("\n2. The whole flow with test data (undone at the end)");
$counts = fn() => array_map(fn($t) => $DB->count_records($t),
    ['user', 'course', 'local_lmssub_plan', 'local_lmssub_sub', 'local_lmssub_order', 'payments', 'payment_accounts',
        'paygw_lmspay_order', 'task_adhoc']);
$before = $counts();
$transaction = $DB->start_delegated_transaction();
$error = null;
try {
    // Settings for this run only, in memory: nothing is saved.
    $CFG->paygw_plugins_sortorder = 'lmspay,razorpay';
    $CFG->forced_plugin_settings['local_lmssub'] = array_merge($CFG->forced_plugin_settings['local_lmssub'] ?? [],
        ['enablecoursesubs' => 1, 'enablefullsubs' => 1, 'hideprices' => 0, 'bundlediscount' => 10]);
    $CFG->forced_plugin_settings['paygw_lmspay'] = array_merge($CFG->forced_plugin_settings['paygw_lmspay'] ?? [],
        ['surcharge' => 0]);

    $tag = 'subflow' . random_int(100000, 999999);
    $newuser = fn(string $n) => (int) user_create_user((object) ['username' => "$tag$n", 'password' => 'Test@1a' . random_string(12),
        'firstname' => 'Flow', 'lastname' => "Test $n", 'email' => "$tag$n@example.invalid", 'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id]);
    $learner = $newuser('a');
    $other = $newuser('b');
    $category = (int) $DB->get_field_sql('SELECT MIN(id) FROM {course_categories}');
    $newcourse = fn(string $n) => (int) create_course((object) ['fullname' => "$tag course $n", 'shortname' => "$tag$n",
        'category' => $category])->id;
    $course1 = $newcourse('1');
    $course2 = $newcourse('2');

    $account = \core_payment\helper::save_payment_account((object) ['name' => $tag, 'idnumber' => $tag, 'enabled' => 1,
        'contextid' => context_system::instance()->id]);
    $CFG->forced_plugin_settings['local_lmssub']['paymentaccount'] = $account->get('id');
    $setgateway = fn(array $config) => \core_payment\helper::save_payment_gateway((object) [
        'accountid' => $account->get('id'), 'gateway' => 'lmspay', 'enabled' => 1,
        'config' => json_encode($config + ['brandname' => 'Flow test'])]);
    $setgateway(['provider' => 'model']);

    $studentrole = enrol_get_plugin('lmssub')->get_student_roleid();
    $newplan = fn(string $name, array $data) => plan_manager::save_plan((object) ($data + ['name' => "$tag $name",
        'type' => plan_manager::TYPE_COURSE, 'active' => 1, 'devicelimit' => 1, 'gracedays' => 0, 'roleids' => [$studentrole],
        'prices' => [['durationdays' => 30, 'amount' => 500]]]));
    $priceof = fn(int $planid) => (int) array_key_first(plan_manager::get_prices($planid));
    $pay = function(int $priceid, int $userid) {
        $order = order_manager::create('local_lmssub', 'plan', $priceid, $userid);
        return [$order, order_manager::complete($order['reference'], $userid, 'netbanking', ['value' => 'SBIN'])];
    };
    $near = fn(int $actual, int $expected) => abs($actual - $expected) <= 60;

    $planid = $newplan('single', ['courses' => [$course1], 'gracedays' => 2]);
    $plan2 = $newplan('single 2', ['courses' => [$course2]]);
    $priceid = $priceof($planid);

    cli_writeln(' Buying');
    check('The plan is listed for its course', isset(plan_manager::get_purchasable_plans($course1)[$planid]));
    check('No access before paying', !has_access($learner, $course1));
    $a = attempt_manager::record_checkout_attempt($learner, $priceid);
    $b = attempt_manager::record_checkout_attempt($learner, $priceid);
    check('Two clicks on Proceed to payment are one attempt', (int) $a->id === (int) $b->id);
    $order = order_manager::create('local_lmssub', 'plan', $priceid, $learner);
    check('The order is for the plan\'s price (Rs 500)', $order['amount'] === 50000, "amount: {$order['amount']} paise");
    [$ok] = order_manager::complete($order['reference'], $other, 'netbanking', ['value' => 'SBIN']);
    check('Another user cannot complete the order', !$ok);
    $now = time();
    [$ok, $message] = order_manager::complete($order['reference'], $learner, 'netbanking', ['value' => 'SBIN']);
    check('The payment completes', $ok, $message);
    $sub = subs::find_current($learner, $planid);
    check('The subscription is active for 30 days', $sub && $sub->status === subs::STATUS_ACTIVE
        && $near((int) $sub->timeend, $now + 30 * DAYSECS));
    check('The learner is enrolled in the course', has_access($learner, $course1));
    $ue = sub_enrolment($learner, $course1);
    check('The enrolment ends after the 2 grace days', $ue && $near((int) $ue->timeend, $now + 32 * DAYSECS));
    check('The learner has the plan\'s role', user_has_role_assignment($learner, $studentrole,
        context_course::instance($course1)->id));
    check('The learner is not enrolled in other courses', !has_access($learner, $course2));
    check('The paid order is recorded', $DB->count_records('local_lmssub_order',
        ['userid' => $learner, 'status' => 'paid', 'amount' => 50000]) === 1);
    [$ok] = order_manager::complete($order['reference'], $learner, 'netbanking', ['value' => 'SBIN']);
    check('The same order cannot be used twice', !$ok && $DB->count_records('payments', ['userid' => $learner]) === 1);
    $order = order_manager::create('local_lmssub', 'plan', $priceid, $learner);
    $DB->set_field('paygw_lmspay_order', 'timecreated', time() - 3 * HOURSECS, ['reference' => $order['reference']]);
    [$ok] = order_manager::complete($order['reference'], $learner, 'netbanking', ['value' => 'SBIN']);
    check('An order older than 2 hours is refused', !$ok);

    cli_writeln(' Renewing, cancelling, expiring');
    $end = (int) $sub->timeend;
    $pay($priceid, $learner);
    $renewed = subs::find_current($learner, $planid);
    check('Renewing adds 30 days to the same subscription', $renewed->id == $sub->id
        && $near((int) $renewed->timeend, $end + 30 * DAYSECS));
    $sub = subs::cancel($renewed, 'test', $learner);
    $ue = sub_enrolment($learner, $course1);
    check('Cancelled: access stays until the end date, without grace', has_access($learner, $course1)
        && $near((int) $ue->timeend, (int) $sub->timeend));
    $pay($priceid, $learner);
    $sub = subs::find_current($learner, $planid);
    check('Paying again after cancelling makes it active', $sub->status === subs::STATUS_ACTIVE);
    $expiry = function() {
        ob_start();
        try {
            (new \local_lmssub\task\process_expiry())->execute();
        } finally {
            ob_end_clean();
        }
    };
    $DB->set_field('local_lmssub_sub', 'timeend', time() - HOURSECS, ['id' => $sub->id]);
    $expiry();
    $sub = subs::get((int) $sub->id);
    check('End date passed: grace period starts, access stays', $sub->status === subs::STATUS_GRACE
        && has_access($learner, $course1), "status: $sub->status");
    $DB->set_field('local_lmssub_sub', 'graceend', time() - 1, ['id' => $sub->id]);
    $expiry();
    $sub = subs::get((int) $sub->id);
    $ue = sub_enrolment($learner, $course1);
    check('Grace over: expired and access closed', $sub->status === subs::STATUS_EXPIRED && !has_access($learner, $course1),
        "status: $sub->status");
    check('The enrolment is kept (suspended), so progress is not lost', $ue && (int) $ue->status === ENROL_USER_SUSPENDED);
    $now = time();
    $pay($priceid, $learner);
    $sub = subs::get((int) $sub->id);
    check('Buying after expiry reopens it for 30 days from now', $sub->status === subs::STATUS_ACTIVE
        && $near((int) $sub->timeend, $now + 30 * DAYSECS) && has_access($learner, $course1));
    subs::revoke($sub, 'test', $learner);
    check('Revoked: access closes at once', !has_access($learner, $course1));

    cli_writeln(' Other plans');
    $nocourse = $newplan('no course', ['nocourse' => 1]);
    $enrolled = $DB->count_records('user_enrolments', ['userid' => $other]);
    [, [$ok]] = $pay($priceof($nocourse), $other);
    check('A plan without a course: subscribed, enrolled in nothing', $ok && subs::find_current($other, $nocourse)
        && $DB->count_records('user_enrolments', ['userid' => $other]) === $enrolled);
    $bundle = plan_manager::get_learner_bundle([$course2, $course1]);
    $price = plan_manager::get_prices($bundle);
    $price = reset($price);
    check('A bundle costs its courses less the 10% discount (Rs 900)', (int) $price->amount === 90000,
        "amount: $price->amount paise");
    check('The same courses give the same bundle', plan_manager::get_learner_bundle([$course1, $course2]) === $bundle);
    [, [$ok]] = $pay((int) $price->id, $other);
    check('Paying a bundle opens both courses', $ok && has_access($other, $course1) && has_access($other, $course2));

    cli_writeln(' Razorpay checkout (stand-in)');
    $setgateway(['provider' => 'razorpay', 'keyid' => 'rzp_test_flowtest1', 'keysecret' => 'none', 'upivpa' => 'flowtest@test']);
    $fake = new fake_razorpay('rzp_test_flowtest1', 'none');
    order_manager::$testapi = $fake;
    $price2 = $priceof($plan2);
    $start = function(int $priceid) use ($fake, $learner, $DB) {
        $order = order_manager::create('local_lmssub', 'plan', $priceid, $learner);
        $fake->payment = ['status' => 'captured', 'order_id' => $order['rporderid'], 'amount' => $order['amount'],
            'currency' => 'INR', 'method' => 'card'];
        return $order['reference'];
    };
    $reference = $start($price2);
    [$ok] = order_manager::complete($reference, $learner, 'netbanking', ['value' => 'SBIN']);
    check('It cannot be completed without Razorpay\'s proof', !$ok);
    [$ok] = order_manager::complete_razorpay($reference, $learner, 'pay_TEST1', 'bad');
    check('A wrong signature is refused', !$ok);
    $right = $fake->payment;
    $fake->payment['amount'] = 100;
    [$ok] = order_manager::complete_razorpay($reference, $learner, 'pay_TEST1', 'good');
    check('A payment of a smaller amount is refused', !$ok && !has_access($learner, $course2));
    $fake->payment = $right;
    [$ok, $message] = order_manager::complete_razorpay($reference, $learner, 'pay_TEST1', 'good');
    check('A right payment opens the course', $ok && has_access($learner, $course2), $message);

    // Last, because an exception in these leaves a nested transaction open.
    cli_writeln(' The admin changes the plan after the learner paid');
    $plan3 = $newplan('switched off', ['nocourse' => 1]);
    $reference = $start($priceof($plan3));
    $DB->set_field('local_lmssub_plan', 'active', 0, ['id' => $plan3]);
    try {
        [$ok, $message] = order_manager::complete_razorpay($reference, $learner, 'pay_TEST2', 'good');
    } catch (\Throwable $e) {
        [$ok, $message] = [false, $e->getMessage()];
    }
    check('Plan switched off while paying by card: the learner still gets it', $ok && subs::find_current($learner, $plan3),
        "money taken, nothing delivered: $message");

    $plan4 = $newplan('price changed', ['nocourse' => 1]);
    $reference = $start($priceof($plan4));
    [$ok, $message] = order_manager::submit_utr($reference, $learner, (string) random_int(100000000000, 999999999999));
    check('A UPI payment can be sent for approval', $ok, $message);
    // What saving the plan form with a new price does: the old price is switched off.
    $record = plan_manager::get_plan($plan4);
    plan_manager::save_plan((object) ['id' => $plan4, 'name' => $record->name, 'type' => $record->type, 'active' => 1,
        'devicelimit' => 1, 'gracedays' => 0, 'roleids' => [$studentrole], 'nocourse' => 1,
        'prices' => [['durationdays' => 30, 'amount' => 600]]]);
    try {
        $ok = order_manager::review_utr((int) $DB->get_field('paygw_lmspay_order', 'id', ['reference' => $reference]), true,
            (int) $USER->id);
        $message = '';
    } catch (\Throwable $e) {
        [$ok, $message] = [false, $e->getMessage()];
    }
    check('Price changed before the admin approves the UPI payment: it can still be approved',
        $ok && subs::find_current($learner, $plan4), "money taken, cannot be approved: $message");
    check('The payment is recorded with the price the learner paid (Rs 500)',
        (float) $DB->get_field_sql('SELECT p.amount FROM {payments} p JOIN {paygw_lmspay_order} o ON o.paymentid = p.id
            WHERE o.reference = ?', [$reference]) === 500.0);
    $refused = function(int $priceid) use ($learner): bool {
        try {
            order_manager::create('local_lmssub', 'plan', $priceid, $learner);
        } catch (\moodle_exception $e) {
            return $e->errorcode === 'plannotavailable';
        }
        return false;
    };
    check('No new payment for a plan that is switched off', $refused($priceof($plan3)));
    check('No new payment at the old price', $refused((int) $DB->get_field('local_lmssub_price', 'id',
        ['planid' => $plan4, 'active' => 0], MUST_EXIST)));

    cli_writeln(' The same with the razorpay gateway (its demo mode)');
    \core_payment\helper::save_payment_gateway((object) ['accountid' => $account->get('id'), 'gateway' => 'razorpay',
        'enabled' => 1, 'config' => json_encode(['brandname' => 'Flow test', 'clientid' => 'demo', 'secret' => 'demosecret',
            'environment' => 'demo', 'upivpa' => 'flowtest@test', 'upiname' => 'Flow test'])]);
    $rp = new \paygw_razorpay\razorpay_helper('demo', 'demosecret', 'demo');
    $plan5 = $newplan('razorpay switched off', ['nocourse' => 1]);
    $price5 = $priceof($plan5);
    $order = $rp->create_order('local_lmssub', 'plan', $price5, $learner, 500, 'INR');
    $DB->set_field('local_lmssub_plan', 'active', 0, ['id' => $plan5]);
    \core\session\manager::set_user(core_user::get_user($learner));
    try {
        $bad = \paygw_razorpay\external\transaction_complete::execute('local_lmssub', 'plan', $price5, $order['order_id'],
            'pay_DEMOflowtest1', 'bad', 'card');
        $result = \paygw_razorpay\external\transaction_complete::execute('local_lmssub', 'plan', $price5, $order['order_id'],
            'pay_DEMOflowtest1', $order['demotoken'], 'card');
    } catch (\Throwable $e) {
        $bad = $result = ['success' => false, 'message' => $e->getMessage()];
    }
    \core\session\manager::set_user(get_admin());
    check('A wrong signature is refused', !$bad['success']);
    check('Plan switched off while paying by card: the learner still gets it', $result['success']
        && subs::find_current($learner, $plan5), $result['message']);

    $plan6 = $newplan('razorpay price changed', ['nocourse' => 1]);
    $price6 = $priceof($plan6);
    $details = \paygw_razorpay\upi_manager::get_details('local_lmssub', 'plan', $price6, $learner);
    [$ok, $message] = \paygw_razorpay\upi_manager::submit($details['reference'], (string) random_int(100000000000, 999999999999),
        $learner);
    check('A UPI payment can be sent for approval', $ok, $message);
    $DB->set_field('local_lmssub_price', 'active', 0, ['id' => $price6]);
    try {
        $ok = \paygw_razorpay\upi_manager::approve((int) $DB->get_field('paygw_razorpay_upi', 'id',
            ['reference' => $details['reference']]), (int) $USER->id);
        $message = '';
    } catch (\Throwable $e) {
        [$ok, $message] = [false, $e->getMessage()];
    }
    check('Price changed before the admin approves the UPI payment: it can still be approved',
        $ok && subs::find_current($learner, $plan6), "money taken, cannot be approved: $message");
} catch (\Throwable $e) {
    $error = $e;
} finally {
    $DB->force_transaction_rollback();
    order_manager::$testapi = null;
    // Nothing that was cached during the test may outlive it.
    plan_manager::reset_caches();
    cache_helper::purge_by_event('changesincoursecat');
    cache_helper::purge_by_event('changesincourse');
}

if ($error) {
    cli_writeln('  STOPPED: ' . get_class($error) . ': ' . $error->getMessage() . (empty($error->debuginfo) ? '' :
        "\n  Debug: $error->debuginfo") . "\n  at " . $error->getFile() . ':' . $error->getLine());
}
$undone = $before === $counts();
cli_writeln("\n" . ($undone ? 'The test data is gone: the site is as it was.'
    : 'WARNING: the number of records differs from before the test. Someone may be using the site, or test data stayed: ' .
        "look for users and courses named \"$tag\"."));
cli_writeln("$passed passed, " . count($failed) . ' failed' . ($error ? ', stopped before the end' : '') . '.');
exit($failed || $error || !$undone ? 1 : 0);
