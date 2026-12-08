<?php
// Super admin tenant control panel. Deliberately independent of every Moodle site's own login/database,
// so "super admin" is a real separate credential, not just a regular admin account on one particular site,
// and this keeps working even if a tenant's own database is broken.
session_name('tm_session');
session_start();

$root = realpath(__DIR__ . '/..');
$CFG = new stdClass(); // config-local.php assigns $CFG->dbtype etc.; those values are unused here.
require("$root/config-local.php");

function tm_csrf(): string {
    if (empty($_SESSION['tm_csrf'])) {
        $_SESSION['tm_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['tm_csrf'];
}

function tm_check_csrf(): bool {
    return isset($_POST['csrf']) && hash_equals($_SESSION['tm_csrf'] ?? '', (string)$_POST['csrf']);
}

function tm_run(string $root, string $phpbinary, array $args): array {
    $php = $phpbinary ?: PHP_BINARY;
    $cmd = implode(' ', array_map('escapeshellarg', [$php, "$root/tenants.php", ...$args]));
    $outfile = tempnam(sys_get_temp_dir(), 'tm_');
    $descriptors = [0 => ['file', 'NUL', 'r'], 1 => ['file', $outfile, 'w'], 2 => ['file', $outfile, 'a']];
    $proc = proc_open($cmd, $descriptors, $pipes, $root);
    $rc = proc_close($proc);
    $out = trim((string)file_get_contents($outfile));
    @unlink($outfile);
    return [$rc === 0, $out];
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
    switch ($action) {
        case 'create':
            $pass = (string)($_POST['adminpass'] ?? '');
            $name = trim((string)($_POST['fullname'] ?? '')) ?: $slug;
            [$ok, $out] = tm_run($root, $phpbinary, ['create', $slug, $pass, $name]);
            break;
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
        case 'syncdesign':
            // The main site's look and landing page, listing the tenant's own courses (empty slug: every tenant).
            [$ok, $out] = tm_run($root, $phpbinary, $slug !== '' ? ['syncdesign', $slug] : ['syncdesign']);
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
    $_SESSION['tm_notice'] = ['ok' => $ok, 'text' => $out];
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
            <input type="text" name="slug" required pattern="[a-z0-9]{1,30}" placeholder="admin">
            <div class="tm-hint"><i class="fa fa-circle-info"></i> A unique subdomain for this tenant (e.g., admin, client1).</div>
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
