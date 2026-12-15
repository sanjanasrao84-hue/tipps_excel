<?php
// Super admin tenant control panel. Deliberately independent of every Moodle site's own login/database,
// so "super admin" is a real separate credential, not just a regular admin account on one particular site,
// and this keeps working even if a tenant's own database is broken.
$root = realpath(__DIR__ . '/..');

// Started by tm_start_job() as "php tenantmanager.php --tm-job=<id> <job folder>": run that job, nothing else.
if (PHP_SAPI === 'cli') {
    if (preg_match('/^--tm-job=([a-f0-9]{16})$/', $argv[1] ?? '', $m) && is_dir($argv[2] ?? '')) {
        set_time_limit(0);
        tm_job_main($argv[2], $m[1]);
    }
    exit;
}

session_name('tm_session');
session_start();

$CFG = new stdClass(); // config-local.php assigns $CFG->dbtype etc.; those values are unused here.
require("$root/config-local.php");
$phpbinary = $phpbinary ?? null; // Optional in config-local.php: found automatically when not set.

function tm_csrf(): string {
    if (empty($_SESSION['tm_csrf'])) {
        $_SESSION['tm_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['tm_csrf'];
}

function tm_check_csrf(): bool {
    return isset($_POST['csrf']) && hash_equals($_SESSION['tm_csrf'] ?? '', (string)$_POST['csrf']);
}

/**
 * The command-line PHP that runs tenants.php: $phpbinary from config-local.php, else found next to this PHP.
 * Under Apache PHP_BINARY is empty or the web server itself, and on Windows PHP_BINDIR is a build-time path
 * (C:\php), so the folder of the loaded php.ini is tried too: XAMPP keeps php.exe there.
 */
function tm_php_binary(?string $configured): string {
    if ($configured !== null && $configured !== '') {
        return $configured;
    }
    $exe = PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php';
    $candidates = [];
    if (PHP_SAPI === 'cli' || preg_match('/^php(\d[\d.]*)?(\.exe)?$/i', basename(PHP_BINARY))) {
        $candidates[] = PHP_BINARY;
    }
    if ($ini = php_ini_loaded_file()) {
        $candidates[] = dirname($ini) . DIRECTORY_SEPARATOR . $exe;
    }
    $candidates[] = PHP_BINDIR . DIRECTORY_SEPARATOR . $exe;
    foreach ($candidates as $candidate) {
        if ($candidate !== '' && is_file($candidate)) {
            return $candidate;
        }
    }
    return 'php'; // Last resort: whatever is on the PATH.
}

/**
 * The command for tenants.php, as a list: proc_open() then quotes each argument itself, with no shell in between.
 * (escapeshellarg() on Windows turns %, ! and " into spaces: a password "Pass!2026" would become "Pass 2026".)
 */
function tm_command(string $root, ?string $phpbinary, array $args): array {
    return [tm_php_binary($phpbinary), "$root/tenants.php", ...array_map('strval', $args)];
}

function tm_null_device(): string {
    return PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
}

function tm_run(string $root, ?string $phpbinary, array $args): array {
    $outfile = tempnam(sys_get_temp_dir(), 'tm_');
    $descriptors = [0 => ['file', tm_null_device(), 'r'], 1 => ['file', $outfile, 'w'], 2 => ['file', $outfile, 'a']];
    $proc = proc_open(tm_command($root, $phpbinary, $args), $descriptors, $pipes, $root);
    $rc = $proc ? proc_close($proc) : -1;
    $out = trim((string)file_get_contents($outfile));
    @unlink($outfile);
    return [$rc === 0, $out];
}

/**
 * Long commands (create installs a whole Moodle database: minutes) run in the background, so the request does not
 * hit max_execution_time or the web server's timeout and other tabs stay usable. Output goes to <id>.log, the exit
 * code to <id>.rc when done; <id>.json describes the job.
 */
function tm_jobdir(string $root): string {
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tipps_tm_jobs_' . substr(md5($root), 0, 8);
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    return $dir;
}

function tm_start_job(string $root, ?string $phpbinary, array $args, string $label, string $slug): string {
    $id = bin2hex(random_bytes(8));
    $base = tm_jobdir($root) . DIRECTORY_SEPARATOR . $id;
    file_put_contents("$base.json", json_encode(['label' => $label, 'slug' => $slug, 'started' => time()]));
    // The command holds a password: the runner reads this file and deletes it at once.
    file_put_contents("$base.cmd.json", json_encode(['cmd' => tm_command($root, $phpbinary, $args), 'cwd' => $root]));
    // This file again, as a command-line runner (tm_job_main). Not waited for: proc_open() returns at once and
    // the process keeps running after this request ends.
    $null = tm_null_device();
    $proc = proc_open([tm_php_binary($phpbinary), __FILE__, "--tm-job=$id", tm_jobdir($root)],
        [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
        $pipes, $root, null, ['create_process_group' => true]);
    if (!$proc) {
        file_put_contents("$base.log", 'Could not start the background job.');
        file_put_contents("$base.rc", '1');
        @unlink("$base.cmd.json");
    }
    return $id;
}

/**
 * The background runner: runs a job's command, its output to <id>.log, then its exit code to <id>.rc.
 * Given the job folder by the web request, so both agree on it whatever the CLI's temp folder is.
 */
function tm_job_main(string $jobdir, string $id): void {
    $base = $jobdir . DIRECTORY_SEPARATOR . $id;
    $spec = json_decode((string)@file_get_contents("$base.cmd.json"), true);
    @unlink("$base.cmd.json");
    if (empty($spec['cmd'])) {
        file_put_contents("$base.rc", '1');
        return;
    }
    $descriptors = [0 => ['file', tm_null_device(), 'r'], 1 => ['file', "$base.log", 'w'], 2 => ['file', "$base.log", 'a']];
    $proc = proc_open($spec['cmd'], $descriptors, $pipes, $spec['cwd']);
    file_put_contents("$base.rc", (string)($proc ? proc_close($proc) : 1));
}

/** The job's description, output and state (null: no such job). */
function tm_job(string $root, string $id): ?array {
    $base = tm_jobdir($root) . DIRECTORY_SEPARATOR . $id;
    if (!preg_match('/^[a-f0-9]{16}$/', $id) || !is_file("$base.json")) {
        return null;
    }
    $job = json_decode((string)file_get_contents("$base.json"), true) ?: [];
    $job['log'] = is_file("$base.log") ? trim((string)file_get_contents("$base.log")) : '';
    $rc = is_file("$base.rc") ? trim((string)file_get_contents("$base.rc")) : null;
    $job['done'] = $rc !== null && $rc !== '';
    $job['ok'] = $job['done'] && $rc === '0';
    return $job;
}

/** A create still running for this slug, so a second click does not start another install of it. */
function tm_running_job_for(string $root, string $slug): ?string {
    foreach (glob(tm_jobdir($root) . DIRECTORY_SEPARATOR . '*.json') ?: [] as $file) {
        $id = basename($file, '.json');
        $job = tm_job($root, $id);
        if ($job && !$job['done'] && ($job['slug'] ?? '') === $slug && time() - ($job['started'] ?? 0) < 3 * 3600) {
            return $id;
        }
    }
    return null;
}

function tm_list(string $tenantsroot): array {
    $slugs = array_map('basename', glob("$tenantsroot/*", GLOB_ONLYDIR) ?: []);
    sort($slugs);
    $out = [];
    foreach ($slugs as $slug) {
        $out[] = ['slug' => $slug, 'active' => !is_file("$tenantsroot/$slug/.disabled")];
    }
    return $out;
}

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES);
}

// --- Login / logout ---
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: tenantmanager.php');
    exit;
}

$loginerror = '';
if (isset($_POST['tm_login'])) {
    if (($_POST['username'] ?? '') === $superadminuser
            && password_verify((string)($_POST['password'] ?? ''), $superadminpasshash)) {
        session_regenerate_id(true);
        $_SESSION['tm_authed'] = true;
    } else {
        $loginerror = 'Invalid username or password.';
    }
}

if (empty($_SESSION['tm_authed'])) {
    ?>
    <!DOCTYPE html>
    <html><head><meta charset="utf-8"><title>Super Admin Login</title>
    <style>
    body { font-family: system-ui, sans-serif; background: #f3effc; display: grid; place-items: center;
        height: 100vh; margin: 0; }
    form { background: #fff; padding: 32px; border-radius: 16px; box-shadow: 0 8px 24px rgba(109,40,217,.12);
        width: 320px; }
    h1 { font-size: 1.3rem; margin: 0 0 20px; color: #2b1f4a; }
    input { width: 100%; box-sizing: border-box; padding: 10px; margin-bottom: 14px; border: 1px solid #d8cff2;
        border-radius: 8px; }
    button { width: 100%; padding: 10px; border: none; border-radius: 8px; background: #7c3aed; color: #fff;
        font-weight: 700; cursor: pointer; }
    .err { color: #be123c; margin-bottom: 14px; font-size: .9rem; }
    </style></head><body>
    <form method="post">
      <h1>Super Admin Login</h1>
      <?php if ($loginerror) : ?><div class="err"><?php echo h($loginerror); ?></div><?php endif; ?>
      <input type="text" name="username" placeholder="Username" required autofocus>
      <input type="password" name="password" placeholder="Password" required>
      <input type="hidden" name="tm_login" value="1">
      <button type="submit">Log in</button>
    </form>
    </body></html>
    <?php
    exit;
}

// --- Authenticated from here on ---
$action = $_POST['action'] ?? ($_GET['action'] ?? '');
$slug = preg_replace('/[^a-z0-9]/', '', strtolower($_POST['slug'] ?? ($_GET['slug'] ?? '')));

if ($action && (($_SERVER['REQUEST_METHOD'] === 'GET' && in_array($action, ['activate', 'deactivate'], true))
        || ($_SERVER['REQUEST_METHOD'] === 'POST' && tm_check_csrf()))) {
    // Create and design sync run in the background and show their progress on a job page.
    if ($action === 'create' || $action === 'syncdesign') {
        if ($action === 'create') {
            if ($slug === '') {
                $_SESSION['tm_notice'] = ['ok' => false, 'text' => 'Enter a slug.'];
                header('Location: tenantmanager.php');
                exit;
            }
            $job = tm_running_job_for($root, $slug);
            if ($job === null) {
                $pass = (string)($_POST['adminpass'] ?? '');
                $name = trim((string)($_POST['fullname'] ?? '')) ?: $slug;
                $job = tm_start_job($root, $phpbinary, ['create', $slug, $pass, $name], "Creating tenant \"$slug\"", $slug);
            }
        } else {
            $label = $slug !== '' ? "Copying the main site's design to \"$slug\"" : "Copying the main site's design to every tenant";
            $job = tm_start_job($root, $phpbinary, $slug !== '' ? ['syncdesign', $slug] : ['syncdesign'], $label, '');
        }
        header('Location: tenantmanager.php?job=' . $job);
        exit;
    }

    // The rest run here: no time limit, and the session is released so other tabs do not wait for this one.
    set_time_limit(0);
    ignore_user_abort(true);
    session_write_close();
    switch ($action) {
        case 'delete':
            $confirm = strtolower(trim((string)($_POST['confirmslug'] ?? '')));
            if ($confirm !== $slug) {
                $ok = false;
                $out = 'Typed name did not match; nothing deleted.';
                break;
            }
            [$ok, $out] = tm_run($root, $phpbinary, ['delete', $slug, '--yes']);
            break;
        case 'activate':
            [$ok, $out] = tm_run($root, $phpbinary, ['activate', $slug]);
            break;
        case 'deactivate':
            [$ok, $out] = tm_run($root, $phpbinary, ['deactivate', $slug]);
            break;
        case 'resetpassword':
            $newpass = (string)($_POST['newpass'] ?? '');
            $username = trim((string)($_POST['username'] ?? '')) ?: 'admin';
            if ($newpass === '') {
                $ok = false;
                $out = 'New password was empty; nothing changed.';
                break;
            }
            [$ok, $out] = tm_run($root, $phpbinary, ['resetpassword', $slug, $newpass, $username]);
            break;
        default:
            $ok = false;
            $out = 'Unknown action.';
    }
    session_start(); // Released above; reopen to leave the result for the next page.
    $_SESSION['tm_notice'] = ['ok' => $ok, 'text' => $out];
    header('Location: tenantmanager.php');
    exit;
}

// A background job: its progress, refreshed every few seconds until it is done.
$jobid = (string)($_GET['job'] ?? '');
$job = $jobid !== '' ? tm_job($root, $jobid) : null;
if ($jobid !== '' && !$job) {
    header('Location: tenantmanager.php');
    exit;
}

$notice = $_SESSION['tm_notice'] ?? null;
unset($_SESSION['tm_notice']);
$csrf = tm_csrf();
$tenants = tm_list($tenantsroot);
?>
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Tenant Manager</title>
<?php if ($job && !$job['done']) : ?><meta http-equiv="refresh" content="4"><?php endif; ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
body { font-family: system-ui, sans-serif; background: #f3effc; margin: 0; padding: 30px 20px; }
.tm-wrap { max-width: 1100px; margin: 0 auto; }
.tm-top { display: flex; justify-content: flex-end; margin-bottom: 10px; }
.tm-top a { color: #6b6480; font-size: .85rem; text-decoration: none; }
.tm-header { display: flex; align-items: center; gap: 18px; padding: 8px 4px 22px;
    border-bottom: 2px solid #c9b8f5; margin-bottom: 24px; }
.tm-header__icon { display: grid; place-items: center; width: 56px; height: 56px; flex: none;
    border-radius: 16px; background: linear-gradient(135deg, #ede6fb, #e2d4fb); color: #6d28d9; font-size: 1.6rem; }
.tm-header h1 { margin: 0; font-size: 1.7rem; font-weight: 800; color: #1e1b2e; }
.tm-header p { margin: 2px 0 0; color: #6b6480; font-size: .95rem; }
.tm-notice { padding: 12px 18px; border-radius: 10px; margin-bottom: 20px; font-size: .9rem; white-space: pre-wrap; }
.tm-notice--ok { background: #e6f9ee; color: #15803d; }
.tm-notice--err { background: #fde8ea; color: #be123c; }
.tm-card { background: #fff; border: 1px solid #e6def9; border-radius: 18px; margin-bottom: 26px;
    box-shadow: 0 4px 18px rgba(109, 40, 217, .06); overflow: hidden; }
.tm-card__title { display: flex; align-items: center; gap: 10px; padding: 18px 24px;
    background: linear-gradient(90deg, #f1eafd, #f7f3fe); font-size: 1.15rem; font-weight: 800; color: #2b1f4a; }
.tm-card__title .tm-icon { color: #7c3aed; }
.tm-card__body { padding: 26px 24px; }
.tm-field { margin-bottom: 20px; display: flex; gap: 14px; align-items: flex-start; }
.tm-field__icon { display: grid; place-items: center; width: 22px; height: 22px; margin-top: 10px; color: #7c3aed; flex: none; }
.tm-field__main { flex: 1; min-width: 0; }
.tm-field label { font-weight: 700; color: #2b1f4a; display: block; margin-bottom: 8px; font-size: .95rem; }
.tm-field label .req { color: #e11d48; margin-left: 2px; }
.tm-field input[type="text"], .tm-field input[type="password"] {
    width: 100%; box-sizing: border-box; padding: 10px 14px; border: 1px solid #d8cff2; border-radius: 10px;
    font-size: .95rem; outline: none; }
.tm-field input:focus { border-color: #7c3aed; box-shadow: 0 0 0 3px rgba(124, 58, 237, .15); }
.tm-pwrow { position: relative; display: flex; }
.tm-pwrow input { width: 100%; }
.tm-pweye { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none;
    color: #8a81a8; cursor: pointer; padding: 4px; }
.tm-hint { display: flex; align-items: flex-start; gap: 6px; margin-top: 8px; color: #6b6480; font-size: .82rem; }
.tm-actions { display: flex; justify-content: flex-end; gap: 12px; padding-top: 18px; border-top: 1px solid #eee3fb; }
.tm-btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; border-radius: 10px;
    font-weight: 700; font-size: .92rem; cursor: pointer; border: 1px solid transparent; text-decoration: none; }
.tm-btn-secondary { background: #fff; border-color: #ddd4f2; color: #4b4367; }
.tm-btn-primary { background: linear-gradient(135deg, #7c3aed, #6d28d9); color: #fff; }
.tm-btn-danger { background: #fff; border-color: #f3c6ce; color: #be123c; }
.tm-btn-ghost { background: #fff; border-color: #ddd4f2; color: #4b4367; padding: 7px 14px; font-size: .85rem; }
.tm-tenant { display: flex; align-items: center; justify-content: space-between; gap: 16px;
    padding: 16px 20px; border: 1px solid #ece4fb; border-radius: 14px; margin-bottom: 12px; background: #fdfcff; }
.tm-tenant__name { font-weight: 800; color: #2b1f4a; }
.tm-tenant__url { color: #7c3aed; font-size: .85rem; text-decoration: none; }
.tm-badge { padding: 3px 10px; border-radius: 999px; font-size: .75rem; font-weight: 700; margin-left: 10px; }
.tm-badge--active { background: #e6f9ee; color: #15803d; }
.tm-badge--off { background: #fde8ea; color: #be123c; }
.tm-tenant__actions { display: flex; align-items: center; gap: 8px; }
.tm-tenant__actions form { display: inline-flex; align-items: center; gap: 8px; }
.tm-tenant__actions input[type="text"] { padding: 7px 10px; border: 1px solid #ddd4f2; border-radius: 8px; font-size: .82rem; width: 150px; }
.tm-empty { color: #8a81a8; font-style: italic; }
.tm-pwform { display: flex; align-items: center; gap: 8px; margin: -4px 0 12px; padding: 12px 20px;
    border: 1px solid #ece4fb; border-top: none; border-radius: 0 0 14px 14px; background: #fdfcff; }
.tm-pwform input[type="password"], .tm-pwform input[type="text"] { flex: 1; max-width: 200px; padding: 8px 12px;
    border: 1px solid #d8cff2; border-radius: 8px; font-size: .9rem; }
.tm-job__state { display: flex; align-items: center; gap: 10px; font-weight: 700; color: #2b1f4a; margin-bottom: 6px; }
.tm-job__state--ok { color: #15803d; }
.tm-job__state--err { color: #be123c; }
.tm-job__meta { color: #6b6480; font-size: .85rem; margin-bottom: 14px; }
.tm-job__log { max-height: 360px; overflow: auto; margin: 0 0 18px; padding: 14px 16px; border-radius: 10px;
    background: #1e1b2e; color: #e9e4f7; font-size: .8rem; line-height: 1.5; white-space: pre-wrap; word-break: break-word; }
</style></head><body>
<div class="tm-wrap">
  <div class="tm-top"><a href="?logout=1">Log out</a></div>
  <div class="tm-header">
    <div class="tm-header__icon"><i class="fa fa-building"></i></div>
    <div><h1>Tenant Manager</h1><p>Create and manage tenants for your application</p></div>
  </div>

  <?php if ($notice) : ?>
    <div class="tm-notice <?php echo $notice['ok'] ? 'tm-notice--ok' : 'tm-notice--err'; ?>"><?php echo h($notice['text']); ?></div>
  <?php endif; ?>

  <?php if ($job) :
      $elapsed = time() - (int)($job['started'] ?? time());
      $elapsedtext = sprintf('%d min %02d s', intdiv($elapsed, 60), $elapsed % 60);
  ?>
  <div class="tm-card">
    <div class="tm-card__title"><i class="fa fa-gears tm-icon"></i> <?php echo h($job['label'] ?? 'Job'); ?></div>
    <div class="tm-card__body">
      <?php if (!$job['done']) : ?>
        <div class="tm-job__state"><i class="fa fa-spinner fa-spin"></i> Working&hellip;</div>
        <div class="tm-job__meta">Running for <?php echo $elapsedtext; ?>. Creating a tenant usually takes 5&ndash;15 minutes.
          This page updates by itself; you can leave it and come back, the job keeps running.</div>
      <?php elseif ($job['ok']) : ?>
        <div class="tm-job__state tm-job__state--ok"><i class="fa fa-circle-check"></i> Done</div>
      <?php else : ?>
        <div class="tm-job__state tm-job__state--err"><i class="fa fa-circle-xmark"></i> Failed: see the output below</div>
      <?php endif; ?>
      <pre class="tm-job__log"><?php echo h($job['log'] !== '' ? $job['log'] : 'Starting…'); ?></pre>
      <?php if ($job['done']) : ?>
        <div class="tm-actions"><a class="tm-btn tm-btn-primary" href="tenantmanager.php"><i class="fa fa-check"></i> Back to tenants</a></div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="tm-card">
    <div class="tm-card__title"><i class="fa fa-building tm-icon"></i> Create a New Tenant</div>
    <div class="tm-card__body">
      <form method="post">
        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="action" value="create">
        <div class="tm-field">
          <div class="tm-field__icon"><i class="fa fa-globe"></i></div>
          <div class="tm-field__main">
            <label>Slug (Subdomain) <span class="req">*</span></label>
            <input type="text" name="slug" required maxlength="30" pattern="[A-Za-z0-9]{1,30}" placeholder="admin"
                   autocapitalize="none" spellcheck="false"
                   title="Letters and digits only, up to 30 (no spaces, hyphens or other symbols)"
                   oninput="var p = this.selectionStart; this.value = this.value.toLowerCase(); this.setSelectionRange(p, p);">
            <div class="tm-hint"><i class="fa fa-circle-info"></i> A unique subdomain for this tenant (e.g., admin, client1):
              letters and digits only, up to 30. Capitals become lowercase, so CodingNinja is saved as codingninja.</div>
          </div>
        </div>
        <div class="tm-field">
          <div class="tm-field__icon"><i class="fa fa-lock"></i></div>
          <div class="tm-field__main">
            <label>Admin Password <span class="req">*</span></label>
            <div class="tm-pwrow">
              <input id="tm-pw" type="password" name="adminpass" required>
              <button type="button" class="tm-pweye" onclick="tmTogglePw()"><i id="tm-pw-icon" class="fa fa-eye"></i></button>
            </div>
            <div class="tm-hint"><i class="fa fa-circle-info"></i> Set a secure password for the tenant admin.</div>
          </div>
        </div>
        <div class="tm-field">
          <div class="tm-field__icon"><i class="fa fa-calendar"></i></div>
          <div class="tm-field__main">
            <label>Full Site Name (Optional)</label>
            <input type="text" name="fullname" placeholder="e.g., Admin Portal, Client Portal">
            <div class="tm-hint"><i class="fa fa-circle-info"></i> A display name for the tenant site.</div>
          </div>
        </div>
        <div class="tm-actions">
          <a class="tm-btn tm-btn-secondary" href="tenantmanager.php"><i class="fa fa-xmark"></i> Cancel</a>
          <button class="tm-btn tm-btn-primary" type="submit"><i class="fa fa-plus"></i> Create Tenant</button>
        </div>
      </form>
    </div>
  </div>

  <div class="tm-card">
    <div class="tm-card__title"><i class="fa fa-layer-group tm-icon"></i> Existing Tenants</div>
    <div class="tm-card__body">
      <?php if (!$tenants) : ?><p class="tm-empty">No tenants yet.</p><?php else : ?>
      <form method="post" class="tm-actions" style="border-top: 0; padding-top: 0; margin-bottom: 16px;"
            onsubmit="return confirm('Replace every tenant\'s look and landing page with the main site\'s? Their courses and users are not touched.');">
        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="action" value="syncdesign">
        <button class="tm-btn tm-btn-secondary" type="submit"
                title="Each tenant's landing page then lists its own courses">
          <i class="fa fa-paintbrush"></i> Copy main site's landing page to all tenants
        </button>
      </form>
      <?php endif; ?>
      <?php foreach ($tenants as $t) :
          $url = sprintf($urlpattern, "{$t['slug']}.{$basedomain}");
          $toggleaction = $t['active'] ? 'deactivate' : 'activate';
      ?>
      <div class="tm-tenant">
        <div>
          <span class="tm-tenant__name"><?php echo h($t['slug']); ?></span>
          <span class="tm-badge <?php echo $t['active'] ? 'tm-badge--active' : 'tm-badge--off'; ?>">
            <?php echo $t['active'] ? 'Active' : 'Deactivated'; ?>
          </span>
          <br><a class="tm-tenant__url" href="<?php echo h($url); ?>" target="_blank"><?php echo h($url); ?></a>
        </div>
        <div class="tm-tenant__actions">
          <form method="post" onsubmit="return confirm('Replace the look and landing page of &quot;<?php
              echo h($t['slug']); ?>&quot; with the main site\'s? Its courses and users are not touched.');">
            <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="action" value="syncdesign">
            <input type="hidden" name="slug" value="<?php echo h($t['slug']); ?>">
            <button class="tm-btn tm-btn-ghost" type="submit" title="Copy the main site's landing page">
              <i class="fa fa-paintbrush"></i> Copy main design
            </button>
          </form>
          <a class="tm-btn tm-btn-ghost" href="?action=<?php echo $toggleaction; ?>&slug=<?php echo h($t['slug']); ?>">
            <i class="fa <?php echo $t['active'] ? 'fa-pause' : 'fa-play'; ?>"></i>
            <?php echo $t['active'] ? 'Deactivate' : 'Activate'; ?>
          </a>
          <button type="button" class="tm-btn tm-btn-ghost" onclick="tmTogglePwForm('<?php echo h($t['slug']); ?>')">
            <i class="fa fa-key"></i> Reset admin password
          </button>
          <form method="post" onsubmit="return confirm('This permanently deletes the database and files for &quot;<?php
              echo h($t['slug']); ?>&quot;. This cannot be undone. If you just want to pause this tenant, use Deactivate instead.');">
            <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="slug" value="<?php echo h($t['slug']); ?>">
            <input type="text" name="confirmslug" placeholder="type slug to confirm">
            <button class="tm-btn tm-btn-danger" type="submit"><i class="fa fa-trash"></i> Delete</button>
          </form>
        </div>
      </div>
      <form method="post" id="tm-pwform-<?php echo h($t['slug']); ?>" class="tm-pwform" style="display:none;">
        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="action" value="resetpassword">
        <input type="hidden" name="slug" value="<?php echo h($t['slug']); ?>">
        <input type="text" name="username" placeholder="Username (default: admin)">
        <input type="password" name="newpass" placeholder="New password" required minlength="8">
        <button class="tm-btn tm-btn-primary" type="submit"><i class="fa fa-check"></i> Set new password</button>
        <button type="button" class="tm-btn tm-btn-secondary" onclick="tmTogglePwForm('<?php echo h($t['slug']); ?>')">
          <i class="fa fa-xmark"></i> Cancel
        </button>
      </form>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<script>
function tmTogglePw() {
  var input = document.getElementById('tm-pw');
  var icon = document.getElementById('tm-pw-icon');
  var show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  icon.className = show ? 'fa fa-eye-slash' : 'fa fa-eye';
}

function tmTogglePwForm(slug) {
  var form = document.getElementById('tm-pwform-' + slug);
  form.style.display = form.style.display === 'none' ? 'flex' : 'none';
}
</script>
</body></html>
