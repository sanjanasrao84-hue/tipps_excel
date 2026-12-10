<?php
// Sets a site's colour theme from the command line: the same as Site administration > Appearance > Colour theme
// (public/theme/eadtraining/colortheme.php). The landing page, the login page and every page after login follow it.
//
//   php sitecolours.php --list                 the colour themes, and the one in use
//   php sitecolours.php <key>                  main site (TENANT=<slug> for a tenant)
//   php tenants.php colortheme <slug> <key>    a tenant ("main" for the main site)

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');

use theme_eadtraining\local\palettes;

[$options, $unrecognised] = cli_get_params(['help' => false, 'list' => false], ['h' => 'help']);
$all = palettes::all();
$site = getenv('TENANT') ?: '(main site)';

if ($options['list'] || !$unrecognised) {
    $active = palettes::active_key();
    echo "Site: {$site}  {$CFG->wwwroot}\nColour themes (* = in use):\n";
    foreach ($all as $key => $palette) {
        echo ($key === $active ? ' * ' : '   ') . str_pad($key, 20) . get_string("colortheme_{$key}", 'theme_eadtraining') .
            "  ({$palette['primary']})\n";
    }
    if ($options['help'] || (!$options['list'] && !$unrecognised)) {
        echo "\nUsage: php sitecolours.php <key>   (TENANT=<slug> for a tenant)\n";
    }
    exit(0);
}

$key = $unrecognised[0];
if (!isset($all[$key])) {
    cli_error("Unknown colour theme '{$key}'. Run: php sitecolours.php --list");
}

// What colortheme.php does: the theme, the "Primary interface color" in step with it, and a new stylesheet.
// (palettes::apply_site() checks no capability: this is the command line, run by whoever runs the server.)
palettes::apply_site($key);

echo "Site: {$site}  {$CFG->wwwroot}\nColour theme: {$key} (" . get_string("colortheme_{$key}", 'theme_eadtraining') .
    "). Reload the page with Ctrl + F5.\n";
