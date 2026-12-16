<?php
// The page people see when a site cannot be shown at all: deactivated tenant, unknown address, no database.
// Used by config.php and public/tenantmanager.php. It needs neither Moodle nor a database nor any other file.

/**
 * Shows a message page and stops.
 *
 * @param int $status HTTP status
 * @param string $title
 * @param string $text
 */
function site_error(int $status, string $title, string $text): never {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "$title. $text\n");
        exit(1);
    }
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    $title = htmlspecialchars($title, ENT_QUOTES);
    $text = htmlspecialchars($text, ENT_QUOTES);
    echo <<<HTML
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>$title</title>
<style>
:root { color-scheme: light dark; }
body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 20px; box-sizing: border-box;
    font-family: system-ui, sans-serif; background: linear-gradient(135deg, #faf7fd, #f3effc); color: #2b1f4a; }
main { max-width: 460px; padding: 40px 34px; text-align: center; background: #fff; border-radius: 22px;
    box-shadow: 0 12px 40px rgba(60, 40, 110, .12); }
svg { width: 56px; height: 56px; color: #7c3aed; }
h1 { margin: 16px 0 10px; font-size: 1.5rem; }
p { margin: 0; line-height: 1.6; color: #5d5674; }
@media (prefers-color-scheme: dark) {
    body { background: #17131f; color: #f1ecfb; }
    main { background: #221c2e; box-shadow: none; }
    p { color: #bdb4d1; }
    svg { color: #b794f6; }
}
</style></head><body><main>
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true">
<circle cx="12" cy="12" r="9.5"/><path d="M12 7.5v5.5M12 16.4v.1"/></svg>
<h1>$title</h1><p>$text</p>
</main></body></html>
HTML;
    exit;
}
