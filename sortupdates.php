<?php
// Sorts the news that was on Home before the Featured Feed existed. Course updates need nothing: they stay with their
// course. The articles of the site announcements are listed, and the ones you name move to the Featured Feed
// (local_editorial); what stays in the site announcements is a system update.
//
//   php sortupdates.php                            lists them, changes nothing (TENANT=<slug> for a tenant)
//   php sortupdates.php --feed=12,15 --yes         moves these (the numbers of the list) to the feed
//   php sortupdates.php --feed=all --yes           moves every article without replies
//   --kind=blog                                    what they become: blog (default), video, image, link, casestudy, text
//   php tenants.php each sortupdates.php           lists them on every site
//
// Without --yes it only shows what would move. An article with replies stays: the feed has no replies. A moved article keeps
// its date, author, topics and pictures. Take a backup first: moving back is not possible.

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');

use local_editorial\importer;
use local_editorial\post;
use local_editorial\system_updates;

[$options, $unknown] = cli_get_params(['feed' => '', 'kind' => 'blog', 'yes' => false]);
if ($unknown) {
    cli_error('Unknown option: ' . implode(' ', $unknown));
}
if (!isset(post::KINDS[$options['kind']])) {
    cli_error('--kind must be one of: ' . implode(', ', array_keys(post::KINDS)));
}
cli_writeln("\nSite: " . (getenv('TENANT') ?: '(main site)') . "  {$CFG->wwwroot}");
if (!post::available()) {
    cli_error('Featured Feed is not installed on this site yet: run admin/cli/upgrade.php first.');
}
$forum = system_updates::forum();
$rows = $forum ? $DB->get_records_sql(
    "SELECT d.id, d.name, p.created, (SELECT COUNT(1) FROM {forum_posts} r WHERE r.discussion = d.id AND r.parent <> 0) AS replies
       FROM {forum_discussions} d
       JOIN {forum_posts} p ON p.id = d.firstpost
      WHERE d.forum = ?
   ORDER BY p.created DESC", [$forum->id]) : [];
if (!$rows) {
    cli_writeln('No site announcements: nothing to sort.');
    exit(0);
}

$all = $options['feed'] === 'all';
$chosen = $all ? array_keys($rows) : array_filter(array_map('intval', explode(',', (string) $options['feed'])));
if ($wrong = array_diff($chosen, array_keys($rows))) {
    cli_error('Not in the list: ' . implode(', ', $wrong));
}
printf("%-7s %-12s %-8s %-15s %s\n", 'NUMBER', 'DATE', 'REPLIES', 'GOES TO', 'TITLE');
$move = [];
foreach ($rows as $row) {
    $moves = in_array((int) $row->id, array_map('intval', $chosen), true);
    if ($moves && !$row->replies) {
        $move[] = (int) $row->id;
    }
    printf("%-7d %-12s %-8d %-15s %s\n", $row->id, date('Y-m-d', $row->created), $row->replies,
        !$moves ? 'system updates' : ($row->replies ? 'stays (replies)' : 'feed'), $row->name);
}
if (!$options['yes']) {
    cli_writeln("\nNothing was changed. To move articles to the Featured Feed: --feed=<numbers or all> --yes");
    exit(0);
}
if (!$move) {
    cli_error('Nothing to move: name the articles with --feed=<numbers or all>.');
}
\core\session\manager::set_user(get_admin());
foreach ($move as $id) {
    importer::move($id, $options['kind']);
}
cli_writeln("\n" . count($move) . ' moved to the Featured Feed, ' . (count($rows) - count($move)) . ' stay as system updates.');
