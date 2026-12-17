<?php
// Puts the TIPPS Excel header and hero (section model "tipps-hero") at the top of mindcare's landing page.
//
//   php mindcarelanding.php --dry-run          only report
//   php mindcarelanding.php                    do it
//   php mindcarelanding.php --enable-builder   also turn the landing page builder on, if it is off
//
// Always works on the mindcare tenant, whatever TENANT is set to: no other site is changed. Safe to run again: the
// section is added once and keeps texts edited by the admin. Visitors see the new section, logged-in users keep their
// Home page (theme/eadtraining/_editor/model/tipps-hero/style.css).

define('CLI_SCRIPT', true);
putenv('TENANT=mindcare');

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');

use theme_eadtraining\section_manager;

[$options, $unknown] = cli_get_params(['dry-run' => false, 'enable-builder' => false, 'help' => false], ['h' => 'help']);
if ($options['help'] || $unknown) {
    echo "Usage: php mindcarelanding.php [--dry-run] [--enable-builder]\n";
    exit($unknown ? 1 : 0);
}
if ($CFG->dbname !== 'tipps_mindcare') {
    cli_error("Expected the database tipps_mindcare, got {$CFG->dbname}: nothing changed.");
}
$dry = (bool) $options['dry-run'];
$template = 'tipps-hero';
echo "Site: {$CFG->wwwroot} ({$CFG->dbname})\n";

if ($CFG->theme !== 'eadtraining') {
    cli_error("The site theme is '{$CFG->theme}', not eadtraining: nothing changed.");
}
if (!section_manager::get_template_info($template)) {
    cli_error("Section model {$template} not found in theme/eadtraining/_editor/model: nothing changed.");
}

if (!get_config('theme_eadtraining', 'homemode')) {
    if (!$options['enable-builder']) {
        cli_error("The landing page builder is off, so sections are not shown. Turning it on also changes the Home page of\n" .
            "logged-in users. To do that, run: php mindcarelanding.php --enable-builder\nNothing changed.");
    }
    echo ($dry ? '[dry run] would turn' : 'Turning') . " the landing page builder on.\n";
    if (!$dry) {
        set_config('homemode', 1, 'theme_eadtraining');
    }
}

$page = null;
foreach (section_manager::get_home_pages() as $candidate) {
    if ($candidate->template === $template) {
        $page = $candidate;
        break;
    }
}
if ($dry) {
    echo $page ? "[dry run] would show section {$page->id} at the top.\n" : "[dry run] would add the section at the top.\n";
} else {
    if (!$page) {
        require_once($CFG->dirroot . '/theme/eadtraining/_editor/editor-lib.php');
        $page = theme_eadtraining_editor_create_page($template, 'all', 'home');
        echo "Section added.\n";
    } else {
        echo "Section already there.\n";
        // Every language, so it shows whatever language the visitor uses.
        $DB->set_field('theme_eadtraining_pages', 'lang', 'all', ['id' => $page->id]);
    }
    section_manager::set_hidden((int) $page->id, false);
    section_manager::move((int) $page->id, 'top');
    section_manager::purge_caches();
}

echo "\nSections now, in order:\n";
foreach (section_manager::get_home_pages() as $section) {
    echo "  {$section->position}. {$section->template} - {$section->title}" .
        (section_manager::is_hidden($section) ? ' [hidden]' : '') . "\n";
    if ($section->template === 'psy-hero' && section_manager::is_hidden($section)) {
        echo "     ^ hidden: logged-in users have no hero on Home. Use Show in Homepage sections to bring it back.\n";
    }
}

if (!empty($CFG->forcelogin)) {
    echo "\nWARNING: \"Force users to log in\" is on, so visitors get the login page instead of the landing page.\n";
}
if (empty($CFG->enablemyhome)) {
    echo "\nWARNING: \"Enable Home\" is off, so visitors are sent to the login page instead of the landing page.\n";
}
if (empty($CFG->registerauth)) {
    echo "\nWARNING: self-registration is off, so \"Start Free Trial\" does not work.\n";
}
echo $dry ? "\nDry run: nothing changed.\n" : "\nDone. Open {$CFG->wwwroot}/ in a private window (not logged in).\n";
