<?php  // Moodle configuration file

unset($CFG);
global $CFG;
$CFG = new stdClass();

// Multi-tenancy: one codebase, one database + dataroot per tenant, picked by the web address.
//   a tenant's domain    ->  database tipps_<slug>, dataroot <tenantsroot>/<slug> (domains: tenanthosts.php, set in the
//                            Tenant Manager); its first domain is its address, the others forward to it
//   <slug>.<basedomain>  ->  the same, when $basedomain is set (forwards to the tenant's domain if it has one)
//   $mainhost            ->  the main site ($maindbname, $maindataroot); $basedomain when $mainhost is not set
// CLI scripts pick the tenant from the TENANT environment variable (unset = main site).
// Tenants are created with: php tenants.php create <slug> <adminpass>
//
// Machine-specific values (domain, paths, DB credentials) live in config-local.php, which is not in git.
// Template: config-local.example.php
require_once(__DIR__ . '/siteerror.php');
if (!is_file(__DIR__ . '/config-local.php')) {
    site_error(500, 'This site is not set up yet', 'Its settings file is missing: copy config-local.example.php to config-local.php.');
}
require(__DIR__ . '/config-local.php');
require_once(__DIR__ . '/tenanthosts.php');
$basedomain = $basedomain ?? '';
$mainhost = strtolower($mainhost ?? $basedomain);

if (PHP_SAPI === 'cli') {
    $slug = (string)getenv('TENANT');
    $host = $slug === '' ? $mainhost : tenant_host($slug);
} else {
    $requested = strtolower($_SERVER['HTTP_HOST'] ?? '');
    if ($requested === $mainhost) {
        $slug = '';
    } else if (($slug = tenant_for_host($requested)) === null) {
        if ($basedomain === '' || !preg_match('/^([a-z0-9]+)\.' . preg_quote($basedomain, '/') . '(?::\d+)?$/', $requested, $m)) {
            site_error(404, 'Site not found', 'There is no site at this address. Check the spelling of the web address.');
        }
        $slug = $m[1];
    }
    $host = $slug === '' ? $mainhost : tenant_host($slug);
    // Another of the tenant's addresses (www., <slug>.<basedomain>): to its own, as Moodle works at one address only.
    if ($requested !== $host && preg_match('/^[a-z0-9]{1,30}$/', $slug) && is_dir("$tenantsroot/$slug")) {
        header('Location: ' . parse_url(sprintf($urlpattern, 'x'), PHP_URL_SCHEME) . "://$host" . ($_SERVER['REQUEST_URI'] ?? '/'),
            true, 301);
        exit;
    }
}

$CFG->wwwroot = sprintf($urlpattern, $host);
// Which site this is: '' for the main site, else the tenant's slug (theme_eadtraining's landing_texts::is_tipps()).
$CFG->tenantslug = $slug;
if ($slug === '') {
    $CFG->dbname   = $maindbname;
    $CFG->dataroot = $maindataroot;
} else {
    // The tenant's dataroot existing is what marks the tenant as provisioned.
    if (!preg_match('/^[a-z0-9]{1,30}$/', $slug) || !is_dir("$tenantsroot/$slug")) {
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Unknown tenant: $slug\n");
            exit(1);
        }
        site_error(404, 'Site not found', 'There is no site at this address. Check the spelling of the web address.');
    }
    if (PHP_SAPI !== 'cli' && is_file("$tenantsroot/$slug/.disabled")) {
        site_error(503, 'This site is deactivated', 'It has been switched off for now, so nobody can log in. ' .
            'Courses and accounts are kept. Please contact your administrator to have it activated again.');
    }
    $CFG->dbname   = "tipps_$slug";
    $CFG->dataroot = "$tenantsroot/$slug";
}
$CFG->admin     = 'admin';

// Every login on every site opens Home first (0 = HOMEPAGE_SITE, not defined yet here). Wins over the site's own "Start page
// for users" setting and the users' preference. Someone whose role does not see Home gets the next page they do see.
$CFG->defaulthomepage = 0;

// Tenants that use the shared Gumlet account ($gumletaccount, $gumlettenants in config-local.php); see filter_gumlet.
if (isset($gumlettenants[$slug])) {
    $CFG->filter_gumlet_shared = $gumlettenants[$slug] + ($gumletaccount ?? []);
}

// The video provider and keys of a tenant, set by the super admin (tenantmanager.php). They win over everything else, and
// the tenant's admin can neither see nor change them. Without the file the tenant's admin sets them up on their site.
if (is_file("$CFG->dataroot/.video.json")) {
    $video = json_decode((string)file_get_contents("$CFG->dataroot/.video.json"), true) ?: [];
    $CFG->forced_plugin_settings['filter_gumlet']['provider'] = ($video['provider'] ?? '') === 'gumlet' ? 'gumlet' : 'vdocipher';
    $CFG->forced_plugin_settings['filter_vdocipher']['csk'] = $video['csk'] ?? '';
    $CFG->filter_gumlet_shared = ($video['gumlet'] ?? []) + ['managed' => true] + ($gumletaccount ?? []);
    unset($video);
}

$CFG->directorypermissions = 0777;

try {
    require_once(__DIR__ . '/lib/setup.php');
} catch (dml_connection_exception $e) {
    // Scripts called by a page, and the command line, get Moodle's own message.
    if (PHP_SAPI === 'cli' || (defined('AJAX_SCRIPT') && AJAX_SCRIPT) || (defined('WS_SERVER') && WS_SERVER)) {
        throw $e;
    }
    error_log("$CFG->wwwroot: no database connection: $e->debuginfo");
    site_error(503, 'We will be right back', 'The site cannot reach its database at the moment. Please try again in a few ' .
        'minutes. If it keeps happening, tell your administrator.');
}

// There is no php closing tag in this file,
// it is intentional because it prevents trailing whitespace problems!
