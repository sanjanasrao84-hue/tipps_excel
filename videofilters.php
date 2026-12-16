<?php
// Switches the text filters of both video providers on for a site; without them students see the video's code instead
// of the player. Run by tenants.php when a tenant's video provider is set: create --videofile, setvideo.
//
//   php videofilters.php        main site (TENANT=<slug> for a tenant)

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/filterlib.php');

foreach (['gumlet', 'vdocipher'] as $filter) {
    if (!get_config("filter_$filter", 'version')) {
        fwrite(STDERR, "filter_$filter is not installed on this site: run the upgrade, then this again.\n");
        exit(1);
    }
    filter_set_global_state($filter, TEXTFILTER_ON);
}
reset_text_filters_cache();
