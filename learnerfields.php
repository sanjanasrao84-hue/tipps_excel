<?php
// Creates the user profile fields the learners' Excel export needs and Moodle does not have, so those users can be
// imported with Upload users (CSV column profile_field_<shortname>). Fields that already exist (same short name)
// are left as they are.
//
//   set TENANT=mindcare
//   php learnerfields.php            lists what would be created, changes nothing
//   php learnerfields.php --apply    creates the missing categories and fields
//
// Excel columns covered by standard Moodle fields (no profile field needed):
//   Name -> firstname + lastname, Email -> email (+ username), Mobile -> phone2,
//   Affiliation - Name of college/hospital -> institution, Complete Shipping address -> address,
//   Role -> profile_field_signupas (existing "I am signing up as": Student / Faculty / Admin) and role1 for the course.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/user/profile/lib.php');

[$options, $unrecognised] = cli_get_params(['apply' => false, 'help' => false], ['h' => 'help']);
if ($unrecognised) {
    cli_error('Unknown option: ' . implode(', ', $unrecognised));
}
if ($options['help']) {
    echo "Usage: php learnerfields.php [--apply]   (TENANT=<slug> for a tenant)\n";
    exit(0);
}
$apply = (bool) $options['apply'];

// Category name => fields. Learner details: the user sees and edits them. Admin only: hidden from the user, locked.
$learner = ['visible' => PROFILE_VISIBLE_PRIVATE, 'locked' => 0];
$admin = ['visible' => PROFILE_VISIBLE_NONE, 'locked' => 1];
$categories = [
    'Learner details' => [
        ['shortname' => 'degree', 'name' => 'Degree', 'datatype' => 'text'] + $learner,
        // The 7 values found in the Excel export.
        ['shortname' => 'yearofstudy', 'name' => 'Year of study', 'datatype' => 'menu', 'options' => [
            '1st year', '2nd year', '3rd year', 'Post PG', 'Senior Resident', 'Private practitioner', 'Faculty',
        ]] + $learner,
        ['shortname' => 'secondemail', 'name' => 'Second email', 'datatype' => 'text'] + $learner,
        ['shortname' => 'telegram', 'name' => 'Telegram name', 'datatype' => 'text'] + $learner,
        // The user's own referral code: shown to them, not editable, one per user.
        ['shortname' => 'refercode', 'name' => 'Refer code', 'datatype' => 'text', 'unique' => 1] +
            ['visible' => PROFILE_VISIBLE_PRIVATE, 'locked' => 1],
    ],
    'Admin only' => [
        ['shortname' => 'source', 'name' => 'Source', 'datatype' => 'text'] + $admin,
        ['shortname' => 'utmsource', 'name' => 'UTM source', 'datatype' => 'text'] + $admin,
        // The 4 values found in the Excel export.
        ['shortname' => 'segment', 'name' => 'Segment', 'datatype' => 'menu',
            'options' => ['free', 'trial', 'paid', 'returning']] + $admin,
        ['shortname' => 'leadstatus', 'name' => 'Lead status', 'datatype' => 'text'] + $admin,
        ['shortname' => 'referralcodeused', 'name' => 'Referral code used', 'datatype' => 'text'] + $admin,
        ['shortname' => 'credits', 'name' => 'Credits', 'datatype' => 'text'] + $admin,
        ['shortname' => 'usernotes', 'name' => 'User notes', 'datatype' => 'textarea'] + $admin,
    ],
];

echo 'Site: ' . (getenv('TENANT') ?: '(main site)') . "  {$CFG->wwwroot}  (database {$CFG->dbname})\n";
echo $apply ? "Creating the missing fields.\n\n" : "Dry run: nothing is changed. Add --apply to create them.\n\n";

$created = 0;
foreach ($categories as $categoryname => $fields) {
    $categoryid = $DB->get_field('user_info_category', 'id', ['name' => $categoryname]);
    echo "Category '$categoryname'" . ($categoryid ? " (exists)\n" : ($apply ? " (created)\n" : " (would be created)\n"));
    if (!$categoryid && $apply) {
        $categoryid = $DB->insert_record('user_info_category', (object) [
            'name' => $categoryname,
            'sortorder' => (int) $DB->get_field_sql('SELECT MAX(sortorder) FROM {user_info_category}') + 1,
        ]);
    }
    foreach ($fields as $f) {
        $column = 'profile_field_' . $f['shortname'];
        if ($existing = $DB->get_record('user_info_field', ['shortname' => $f['shortname']], 'id, name, datatype')) {
            echo "  = {$f['name']}: already exists as '{$existing->name}' ({$existing->datatype})   CSV column: $column\n";
            continue;
        }
        echo '  ' . ($apply ? '+' : '~') . " {$f['name']} ({$f['datatype']}" .
            (isset($f['options']) ? ': ' . implode(' | ', $f['options']) : '') . ')' .
            ($f['visible'] == PROFILE_VISIBLE_NONE ? ', admin only' : '') . "   CSV column: $column\n";
        if (!$apply) {
            continue;
        }
        $record = (object) [
            'shortname' => $f['shortname'],
            'name' => $f['name'],
            'datatype' => $f['datatype'],
            'description' => '',
            'descriptionformat' => FORMAT_HTML,
            'categoryid' => $categoryid,
            'sortorder' => (int) $DB->count_records('user_info_field', ['categoryid' => $categoryid]) + 1,
            'required' => 0,
            'locked' => $f['locked'],
            'visible' => $f['visible'],
            'forceunique' => $f['unique'] ?? 0,
            'signup' => 0,
            'defaultdata' => '',
            'defaultdataformat' => FORMAT_HTML,
        ];
        if ($f['datatype'] === 'text') {
            // Display size, maximum length, not a password, no link.
            $record->param1 = 30;
            $record->param2 = 255;
            $record->param3 = 0;
            $record->param4 = '';
            $record->param5 = '';
        } else if ($f['datatype'] === 'menu') {
            $record->param1 = implode("\n", $f['options']);
        }
        $DB->insert_record('user_info_field', $record);
        $created++;
    }
}

echo "\n" . ($apply ? "$created field(s) created. Purge caches: php tenants.php each admin/cli/purge_caches.php\n"
    : "Run again with --apply to create the fields marked ~.\n");
