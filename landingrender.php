<?php
// Read-only: builds the landing page's course sections the way the site home does, as a visitor who is not logged
// in, and shows what each one produces. Changes no data (the whole-page check may refill the landing page cache).
//
//   php landingrender.php        main site (TENANT=<slug> for a tenant)

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/theme/eadtraining/_editor/editor-lib.php');

$PAGE->set_url('/');
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('frontpage');
$PAGE->set_pagetype('site-index');
$PAGE->force_theme('eadtraining');

echo 'Site: ' . (getenv('TENANT') ?: '(main site)') . " ({$CFG->dbname}), language {$CFG->lang}\n";
echo 'Visitor: ' . (isloggedin() ? "user {$USER->id}" : 'not logged in') . "\n\n";

$lang = $USER->lang ?? $CFG->lang;
$pages = $DB->get_records_select('theme_eadtraining_pages', "local = 'home' AND lang IN (:lang, 'all')",
    ['lang' => $lang], 'sort ASC');
echo count($pages) . " sections for language '$lang' or 'all'\n\n";

foreach ($pages as $page) {
    $info = json_decode((string) $page->info);
    $type = $info->type ?? '(none)';
    $hasplaceholder = strpos((string) $page->html, '[[change-to-blocks]]') !== false;
    $file = "{$CFG->dirroot}/theme/eadtraining/_editor/model/{$page->template}/create-block.php";
    printf("Section %-4d %-26s sort %-3s type %-10s %s%s\n", $page->id, $page->template, $page->sort, $type,
        !empty($info->hidden) ? 'HIDDEN ' : '', $hasplaceholder ? 'has [[change-to-blocks]]' : '');

    if (!in_array($page->template, ['all-courses', 'psy-featured-courses'], true)) {
        continue;
    }
    if ($type !== 'html-form' && $type !== 'form') {
        echo "    PROBLEM: its saved type is '$type', so the page builder never adds the course list to it.\n";
    }
    if (!$hasplaceholder) {
        echo "    note: no [[change-to-blocks]] in its HTML; the course list is added at its end.\n";
    }
    if (!is_file($file)) {
        echo "    PROBLEM: $file is missing.\n";
        continue;
    }
    require_once($file);
    $fn = str_replace('-', '_', "{$page->template}_createblocks");
    try {
        $html = $fn($page);
    } catch (Throwable $e) {
        echo '    PROBLEM: building the course list failed: ' . get_class($e) . ': ' . $e->getMessage() . "\n";
        echo '      at ' . $e->getFile() . ':' . $e->getLine() . "\n";
        continue;
    }
    preg_match_all('#course/view\.php\?id=(\d+)#', $html, $m);
    $ids = array_unique($m[1]);
    echo '    course list: ' . strlen($html) . ' bytes, ' . count($ids) . ' course links'
        . ($ids ? ' (ids ' . implode(', ', $ids) . ')' : '') . "\n";
    echo '    text: ' . substr(trim(preg_replace('/\s+/', ' ', strip_tags($html))), 0, 200) . "\n";
}

// The whole landing page, as the site home builds it.
echo "\nWhole page check:\n";
try {
    $visible = array_filter($pages, fn($p) => empty(json_decode((string) $p->info)->hidden));
    $compiled = theme_eadtraining_compile_pages($visible, $lang, false);
    foreach ($compiled->pages as $c) {
        preg_match_all('#course/view\.php\?id=(\d+)#', (string) ($c->html ?? ''), $m);
        printf("  %-26s %6d bytes  %d course links\n", $c->template ?? '?', strlen((string) ($c->html ?? '')),
            count(array_unique($m[1])));
    }
} catch (Throwable $e) {
    echo '  PROBLEM: ' . get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() . "\n";
}
