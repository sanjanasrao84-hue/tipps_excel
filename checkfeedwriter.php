<?php
// Checks that a person with permission can write in the Featured Feed: does what the page "Write a feed" does, as that
// person, step by step, and prints the exact error of the step that fails. The test post is deleted again at the end.
//
//   php checkfeedwriter.php                      lists who has the permission, checks the first of them
//   php checkfeedwriter.php --user=<username>    checks this person
//   TENANT=<slug> php checkfeedwriter.php        a tenant

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/filelib.php'); // Only what edit.php loads too: a missing file must show here as well.

use local_editorial\form\post_form;
use local_editorial\post;

[$options, $unknown] = cli_get_params(['user' => '']);
if ($unknown) {
    cli_error('Unknown option: ' . implode(' ', $unknown));
}
$CFG->debug = DEBUG_DEVELOPER;
$CFG->debugdeveloper = true;
$CFG->debugdisplay = 1;

cli_writeln('Site: ' . (getenv('TENANT') ?: 'main') . " ({$CFG->wwwroot})");
$plugin = new stdClass();
require($CFG->dirroot . '/local/editorial/version.php');
$installed = get_config('local_editorial', 'version');
cli_writeln("Featured Feed: version $installed in the database, {$plugin->version} in the code" .
    ($installed == $plugin->version ? '' : '  <-- run admin/cli/upgrade.php'));

$writers = post::writers() ? $DB->get_records_list('user', 'id', post::writers(), 'username') : [];
cli_writeln('People with permission: ' . (implode(', ', array_column($writers, 'username')) ?: 'nobody'));
$user = $options['user'] !== '' ? $DB->get_record('user', ['username' => $options['user'], 'deleted' => 0]) : reset($writers);
if (!$user) {
    cli_error($options['user'] !== '' ? "There is no user {$options['user']}." : 'Give the permission to somebody first.');
}
cli_writeln("Checking as: {$user->username}");
\core\session\manager::set_user($user);

$id = 0;
$failed = false;
$step = function (string $name, callable $do) use (&$failed) {
    if ($failed) {
        return null;
    }
    try {
        $result = $do();
        cli_writeln("  OK    $name");
        return $result;
    } catch (\Throwable $e) {
        $failed = true;
        cli_writeln("  FAIL  $name");
        cli_writeln('        ' . get_class($e) . ': ' . $e->getMessage());
        if (!empty($e->debuginfo)) {
            cli_writeln('        ' . $e->debuginfo);
        }
        cli_writeln('        ' . $e->getFile() . ':' . $e->getLine());
        cli_writeln('        ' . str_replace("\n", "\n        ", $e->getTraceAsString()));
        return null;
    }
};

try {
    $step('Has the permission', function () {
        if (!post::can_write()) {
            throw new moodle_exception('error_cannotwrite', 'local_editorial');
        }
    });
    $step('Is ready to use the site (profile complete, no new password asked for)', function () use ($user) {
        if (user_not_fully_set_up($user) || get_user_preferences('auth_forcepasswordchange', false, $user)) {
            throw new coding_exception('This person must complete their profile or change their password first');
        }
    });
    $step('Opens the page', fn() => post::setup_page(new moodle_url('/local/editorial/edit.php')));
    $step('Gets the form ready', function () {
        $context = context_system::instance();
        $post = (object) ['id' => null, 'content' => '', 'contentformat' => FORMAT_HTML];
        $post = file_prepare_standard_editor($post, 'content', post::editor_options(), $context, 'local_editorial', 'content', null);
        file_prepare_standard_filemanager($post, 'image', post::image_options(), $context, 'local_editorial', 'image', null);
    });
    $step('Sees the form', fn() => (new post_form())->render());
    $data = $step('Sends the form', function () {
        $sent = post_form::mock_ajax_submit(['id' => 0, 'kind' => 'blog', 'title' => 'Check: please ignore',
            'summary' => '', 'url' => '', 'anonymous' => 0, 'published' => 1, 'topics' => '_qf__force_multiselect_submission',
            'content_editor' => ['text' => '<p>Check.</p>', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'image_filemanager' => file_get_unused_draft_itemid()]);
        $form = new post_form(null, null, 'post', '', null, true, $sent);
        $data = $form->get_data();
        if (!$data) {
            throw new coding_exception('The form was not accepted: ' . json_encode($form->validation($sent, [])));
        }
        return $data;
    });
    $id = (int) $step('Saves the post', fn() => post::save_form($data));
    $step('The post is in the feed', function () use (&$id) {
        if (!isset(post::published(100)[$id])) {
            throw new coding_exception('Saved, but not in the list of published posts');
        }
    });
    $step('Opens the post', function () use (&$id) {
        global $OUTPUT;
        $post = post::get($id);
        $OUTPUT->render_from_template('local_editorial/post', post::cards([$post])[0] + ['content' => post::content($post)]);
    });
    $step('Home shows it', fn() => class_exists('\theme_eadtraining\local\home_feed')
        ? \theme_eadtraining\local\home_feed::export() : null);
} finally {
    // Also after a failure halfway.
    foreach ($DB->get_fieldset_select(post::TABLE, 'id', 'title = ? AND userid = ?', ['Check: please ignore', $user->id]) as $test) {
        post::delete((int) $test);
    }
}
cli_writeln($failed ? 'Something is wrong: send the lines above.' : 'Everything works for this person. The test post was deleted.');
exit($failed ? 1 : 0);
