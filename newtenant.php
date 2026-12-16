<?php
// Turns a fresh copy of the blank tenant into a tenant of its own: name, admin password, address and security keys.
// Run by tenants.php create, right after the copy; it refuses any site that is not such a copy.
//
//   TENANT=<slug> php newtenant.php <adminpass> <site full name>

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/mod/lti/upgradelib.php');
require_once($CFG->dirroot . '/enrol/lti/upgradelib.php');

const BLANK = 'blanktenant'; // BLANK_TENANT in tenants.php.

$slug = (string)getenv('TENANT');
[, $adminpass, $fullname] = $argv + [1 => '', 2 => ''];
$site = $DB->get_record('course', ['id' => SITEID], 'id, shortname', MUST_EXIST);
if ($slug === '' || $slug === BLANK || $site->shortname !== BLANK || $adminpass === '') {
    cli_error('This is not a fresh copy of the blank tenant: nothing was changed.');
}

// The blank tenant's address, in settings such as the no-reply address.
$host = (string)parse_url($CFG->wwwroot, PHP_URL_HOST);
$oldhost = BLANK . substr($host, strlen($slug));
foreach (['config', 'config_plugins'] as $table) {
    $rows = $DB->get_records_select($table, $DB->sql_like('value', '?'), ['%' . $DB->sql_like_escape($oldhost) . '%']);
    foreach ($rows as $row) {
        set_config($row->name, str_replace($oldhost, $host, $row->value), $row->plugin ?? null);
    }
}
$DB->set_field('mnet_host', 'wwwroot', $CFG->wwwroot, ['id' => $CFG->mnet_localhost_id]);

// Keys that must never be the same on two tenants. Those removed here are made again by Moodle when it needs them.
set_config('siteidentifier', random_string(32) . $host);
foreach (['oauth2_private_key', 'oauth2_encryption_key', 'reposecretkey'] as $name) {
    unset_config($name);
}
foreach (['mod_lti' => ['kid', 'privatekey'], 'enrol_lti' => ['lti_13_kid', 'lti_13_privatekey'],
        'backup' => ['backup_encryptkey']] as $plugin => $names) {
    foreach ($names as $name) {
        unset_config($name, $plugin);
    }
}
mod_lti_verify_private_key();
enrol_lti_verify_private_key();

// As the installer sets it.
$DB->set_field('user', 'password', \core\di::get(\core\authentication\password::class)->hash($adminpass),
    ['username' => 'admin']);

// The name last: until here the script can be run again.
$DB->update_record('course', ['id' => SITEID, 'fullname' => $fullname !== '' ? $fullname : $slug, 'shortname' => $slug,
    'timecreated' => time(), 'timemodified' => time()]);
purge_all_caches();
echo "Set up '$slug' with its own name, password and keys.\n";
