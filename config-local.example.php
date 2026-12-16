<?php
// Copy to config-local.php and fill in this machine's values. config-local.php is not in git.

$basedomain  = 'lms.example.com';            // main site; tenants are <slug>.lms.example.com
$urlpattern  = 'https://%s';                 // %s = host; add '/subfolder' if not at the domain root.
$tenantsroot = '/var/www/moodledata-tenants'; // outside the web root, owned by www-data
$phpbinary   = '/usr/bin/php';                // the CLI php.exe/php binary; used by tenantmanager.php to spawn tenants.php

// Super admin for tenantmanager.php (independent of any Moodle site's own users). Generate the hash with:
//   php -r "echo password_hash('CHOOSE_A_PASSWORD', PASSWORD_DEFAULT);"
$superadminuser     = 'superadmin';
$superadminpasshash = 'PASTE_THE_GENERATED_HASH_HERE';

$CFG->dbtype    = 'mariadb';
$CFG->dblibrary = 'native';
$CFG->dbhost    = 'localhost';
$CFG->dbuser    = 'DBUSER';                  // must be allowed to CREATE DATABASE tipps_*
$CFG->dbpass    = 'DBPASS';
$CFG->prefix    = 'mdl_';
$CFG->dboptions = array (
  'dbpersist' => 0,
  'dbport' => 3306,
  'dbsocket' => '',
  'dbcollation' => 'utf8mb4_unicode_ci',
);

// Optional: a Gumlet account shared by several tenants. Each tenant needs a workspace of its own in it. The tenants
// listed here do not see these values; they only choose the provider. Others enter their own account on their site.
// $gumletaccount = ['apikey' => 'API_KEY', 'orgid' => 'ORG_ID', 'drmsecret' => 'DRM_SECRET']; // The last two: DRM only.
// $gumlettenants = [                        // By slug; '' is the main site.
//     'acme' => ['workspaceid' => 'WORKSPACE_ID', 'signsecret' => 'SIGNED_URL_SECRET'],
// ];

// Main site (bare $basedomain).
$maindbname   = 'DBNAME';
$maindataroot = '/var/www/moodledata';

// Any other machine-specific $CFG settings (sslproxy, reverseproxy, ...) go here too.
