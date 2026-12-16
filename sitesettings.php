<?php
// Copies the look and home page of a site to other machines through git.
//
//   php sitesettings.php export     writes this site's settings to sitesettings/ (commit that folder)
//   php sitesettings.php import     applies sitesettings/ to this site (after git pull)
//
// Picks the site like every CLI script: TENANT unset = main site, TENANT=<slug> = that tenant.
// Every site at once: php tenants.php each sitesettings.php import
//
// What it copies:
//  - core settings that shape the home page: active theme, start page for users, site home contents, menus,
//    self-registration (so the "Create account" buttons show as on the source site);
//  - every setting of theme_eadtraining (site colour theme, landing page / login canvas, navbar, footer, ...)
//    and of theme_boost (primary and secondary colour);
//  - the theme's homepage sections (theme_eadtraining_banners) and pages (theme_eadtraining_pages);
//  - the uploaded files of those settings: theme images, homepage banner images, site logo, compact logo, favicon.
// Not copied: courses, users, payments and other data, users' own colour theme choice, and what the admin entered for the
// landing page (SITESETTINGS_OWN): every site keeps its own.
//
// import overwrites these settings on the target site and replaces its homepage sections and theme pages.
// import --keepcolours (used by tenants.php syncdesign) keeps the target site's own colour theme when its admin has
// picked one: the site colour theme, the primary colour and whether users may pick their own (SITESETTINGS_COLOURS).

define('CLI_SCRIPT', true);

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params(['help' => false, 'dir' => '', 'keepcolours' => false], ['h' => 'help']);
$action = $unrecognised[0] ?? '';
if ($options['help'] || !in_array($action, ['export', 'import'], true) || count($unrecognised) > 1) {
    echo "Copies the site's look and home page settings through git.\n" .
        "Usage: php sitesettings.php export|import [--dir=<folder>]   (TENANT=<slug> for a tenant)\n" .
        "--dir: folder to write to / read from instead of sitesettings/ (tenants.php syncdesign uses a temporary one).\n" .
        "--keepcolours (import): keep this site's own colour theme if its admin has picked one.\n";
    exit($options['help'] ? 0 : 1);
}

// The folder the settings are written to and read from: sitesettings/ (in git) unless --dir is given.
define('SITESETTINGS_DIR', $options['dir'] !== '' ? rtrim($options['dir'], '/\\') : __DIR__ . '/sitesettings');
define('SITESETTINGS_INGIT', $options['dir'] === '');

// Core settings ($CFG) that decide what the home page shows.
const SITESETTINGS_CORE = [
    'theme', 'defaulthomepage', 'frontpage', 'frontpageloggedin', 'frontpagecourselimit', 'custommenuitems',
    'customusermenuitems', 'logo', 'logocompact', 'favicon', 'coursecolor1', 'coursecolor2',
    // Self-registration, so the "Create account" buttons of the landing and login pages show as on the source site:
    // the signup method and the enabled authentication methods (users who sign up by email log in with "email").
    'registerauth', 'auth',
];
// Plugins whose settings are copied in full (except their version).
const SITESETTINGS_PLUGINS = ['theme_eadtraining', 'theme_boost'];
// Tables copied in full, with their ids (banner images are stored under the banner id).
const SITESETTINGS_TABLES = ['theme_eadtraining_banners', 'theme_eadtraining_pages'];
// The colour theme settings (theme_eadtraining/colortheme.php): import --keepcolours leaves them as they are on a site
// whose admin has picked a colour theme, so each tenant keeps its own colours.
const SITESETTINGS_COLOURS = ['theme_eadtraining' => ['colortheme', 'usercolortheme'], 'theme_boost' => ['brandcolor']];
// What the admin of each site entered for the landing page (theme_eadtraining/landingfaculty.php, landingstudents.php and
// courselevels.php). It names courses and users by the ids of that site, so it is neither exported nor imported.
const SITESETTINGS_OWN = ['landingtexts', 'landingtextshidden', 'landingsections', 'landingtabs', 'landingcards', 'landingfaq',
    'landingfaculty', 'landingstudents', 'courselevels'];
// Uploaded files in the system context: component => file areas (null = all of the component's areas).
const SITESETTINGS_FILES = ['theme_eadtraining' => null, 'core_admin' => ['logo', 'logocompact', 'favicon']];

$site = getenv('TENANT') ?: '(main site)';
echo "Site: {$site}  {$CFG->wwwroot}\n";

if ($action === 'export') {
    sitesettings_export();
} else {
    sitesettings_import();
}

/**
 * Writes the settings, tables and files to sitesettings/.
 */
function sitesettings_export(): void {
    global $DB, $CFG;

    $settings = ['core' => [], 'plugins' => []];
    foreach (SITESETTINGS_CORE as $name) {
        $value = get_config('core', $name);
        if ($value !== false) {
            $settings['core'][$name] = $value;
        }
    }
    foreach (SITESETTINGS_PLUGINS as $plugin) {
        $config = (array) get_config($plugin);
        unset($config['version']);
        if ($plugin === 'theme_eadtraining') {
            $config = array_diff_key($config, array_flip(SITESETTINGS_OWN));
        }
        ksort($config);
        $settings['plugins'][$plugin] = $config;
    }

    $tables = [];
    foreach (SITESETTINGS_TABLES as $table) {
        $tables[$table] = array_values(array_map(fn($r) => (array) $r, $DB->get_records($table, null, 'id')));
    }

    // Start from an empty folder, so files removed from the site disappear from git too.
    if (is_dir(SITESETTINGS_DIR)) {
        remove_dir(SITESETTINGS_DIR, true);
    }
    check_dir_exists(SITESETTINGS_DIR . '/files');

    $files = [];
    $fs = get_file_storage();
    $context = context_system::instance();
    foreach (SITESETTINGS_FILES as $component => $areas) {
        $records = $DB->get_records('files', ['contextid' => $context->id, 'component' => $component], 'id');
        foreach ($records as $record) {
            if ($record->filename === '.' || ($areas !== null && !in_array($record->filearea, $areas, true))) {
                continue;
            }
            $file = $fs->get_file_instance($record);
            $path = "{$component}/{$record->filearea}/{$record->itemid}{$record->filepath}{$record->filename}";
            check_dir_exists(dirname(SITESETTINGS_DIR . '/files/' . $path));
            $file->copy_content_to(SITESETTINGS_DIR . '/files/' . $path);
            $files[] = [
                'component' => $component, 'filearea' => $record->filearea, 'itemid' => (int) $record->itemid,
                'filepath' => $record->filepath, 'filename' => $record->filename, 'mimetype' => $record->mimetype,
                'author' => $record->author, 'license' => $record->license, 'path' => $path,
            ];
        }
    }

    // The courses the homepage sections point at, by short name: ids differ between sites (every tenant has its
    // own database), so import finds the course with the same short name on the target site.
    $courseids = [];
    foreach ($tables['theme_eadtraining_pages'] ?? [] as $row) {
        sitesettings_walk_courseids(json_decode((string) $row['info']), function (int $id) use (&$courseids) {
            $courseids[$id] = true;
            return $id;
        });
        sitesettings_map_course_links((string) $row['html'], function (int $id) use (&$courseids) {
            $courseids[$id] = true;
            return $id;
        });
    }
    unset($courseids[0], $courseids[SITEID]);
    $courses = $courseids
        ? $DB->get_records_list('course', 'id', array_keys($courseids), 'id', 'id, shortname')
        : [];
    $meta = [
        'wwwroot' => $CFG->wwwroot,
        'courses' => array_map(fn($c) => $c->shortname, $courses),
    ];

    $json = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    file_put_contents(SITESETTINGS_DIR . '/settings.json', json_encode($settings, $json) . "\n");
    file_put_contents(SITESETTINGS_DIR . '/tables.json', json_encode($tables, $json) . "\n");
    file_put_contents(SITESETTINGS_DIR . '/files.json', json_encode($files, $json) . "\n");
    file_put_contents(SITESETTINGS_DIR . '/courses.json', json_encode($meta, $json) . "\n");

    $count = array_sum(array_map('count', $settings['plugins'])) + count($settings['core']);
    echo "Exported {$count} settings, " . implode(', ', array_map(fn($t) => count($tables[$t]) . " $t", SITESETTINGS_TABLES)) .
        ", " . count($files) . " files to sitesettings/.\n" .
        "Site colour theme: " . ($settings['plugins']['theme_eadtraining']['colortheme'] ?? '(default)') .
        ", theme: " . ($settings['core']['theme'] ?? '(default)') . ".\n" .
        count($courses) . " courses picked in homepage sections (matched by short name on import).\n" .
        (SITESETTINGS_INGIT ? "Commit the sitesettings folder; other developers run: php sitesettings.php import\n" : '');
}

/**
 * Points the homepage sections at this site's courses: each course picked on the source site becomes the course
 * with the same short name here (left out when there is none), and links to the source site's address point here.
 *
 * @param array $rows theme_eadtraining_pages rows from tables.json
 * @param array $meta courses.json: source wwwroot and short name by course id
 * @return array
 */
function sitesettings_localise_pages(array $rows, array $meta): array {
    global $CFG, $DB;

    $local = [];
    $shortnames = array_values(array_unique($meta['courses'] ?? []));
    if ($shortnames) {
        foreach ($DB->get_records_list('course', 'shortname', $shortnames, 'id', 'id, shortname') as $course) {
            $local[$course->shortname] = (int) $course->id;
        }
    }
    $matched = $missing = [];
    $map = function (int $id) use ($meta, $local, &$matched, &$missing): int {
        if ($id <= 0) {
            return $id;
        }
        $shortname = $meta['courses'][$id] ?? null;
        if ($shortname !== null && isset($local[$shortname])) {
            $matched[$shortname] = true;
            return $local[$shortname];
        }
        $missing[$shortname ?? "id {$id}"] = true;
        return 0;
    };

    $source = rtrim((string) ($meta['wwwroot'] ?? ''), '/');
    $target = rtrim($CFG->wwwroot, '/');
    foreach ($rows as $i => $row) {
        foreach (['html', 'info'] as $field) {
            if ($source !== '' && $source !== $target && isset($row[$field])) {
                // JSON stores "/" as "\/", so the address is replaced in both spellings.
                $row[$field] = str_replace([$source, str_replace('/', '\/', $source)],
                    [$target, str_replace('/', '\/', $target)], (string) $row[$field]);
            }
        }
        $row['html'] = sitesettings_map_course_links((string) $row['html'], $map);
        $info = json_decode((string) $row['info']);
        if ($info !== null) {
            $row['info'] = json_encode(sitesettings_walk_courseids($info, $map), JSON_PRETTY_PRINT);
        }
        $rows[$i] = $row;
    }

    if ($matched) {
        echo "Homepage courses matched by short name: " . implode(', ', array_keys($matched)) . ".\n";
    }
    if ($missing) {
        echo "Not on this site, left out of the homepage: " . implode(', ', array_keys($missing)) . ".\n";
    }
    return $rows;
}

/**
 * Calls $map on every course id stored in a homepage section's settings ("courseid", a number or a list) and stores
 * what it returns.
 *
 * @param mixed $node The decoded info JSON, or part of it.
 * @param callable $map fn(int $id): int
 * @return mixed The node with the ids replaced.
 */
function sitesettings_walk_courseids($node, callable $map) {
    if (is_object($node) || is_array($node)) {
        foreach ($node as $key => $value) {
            if ($key === 'courseid' && is_array($value)) {
                $value = array_map(fn($id) => is_numeric($id) ? $map((int) $id) : $id, $value);
            } else if ($key === 'courseid' && is_numeric($value)) {
                $value = $map((int) $value);
            } else {
                $value = sitesettings_walk_courseids($value, $map);
            }
            if (is_object($node)) {
                $node->$key = $value;
            } else {
                $node[$key] = $value;
            }
        }
    }
    return $node;
}

/**
 * Calls $map on the course id of every course link in a section's HTML (course/view.php, course/info.php,
 * enrol/index.php ?id=N) and puts what it returns in place; a link whose course maps to 0 goes to the course list.
 *
 * @param string $html
 * @param callable $map fn(int $id): int
 * @return string
 */
function sitesettings_map_course_links(string $html, callable $map): string {
    return preg_replace_callback('#\b(course/view|course/info|enrol/index)\.php\?id=(\d+)#',
        function (array $m) use ($map) {
            $id = $map((int) $m[2]);
            return $id ? "{$m[1]}.php?id={$id}" : 'course/index.php';
        }, $html);
}

/**
 * Applies sitesettings/ to this site.
 */
function sitesettings_import(): void {
    global $DB;

    $read = function (string $name): array {
        $file = SITESETTINGS_DIR . "/{$name}";
        if (!is_readable($file)) {
            cli_error("Missing sitesettings/{$name}: run 'php sitesettings.php export' on the source site first.");
        }
        $data = json_decode(file_get_contents($file), true);
        if (!is_array($data)) {
            cli_error("sitesettings/{$name} is not valid JSON.");
        }
        return $data;
    };
    $settings = $read('settings.json');
    $tables = $read('tables.json');
    $files = $read('files.json');
    // Exports made before courses.json existed keep their course ids as they are.
    $meta = is_readable(SITESETTINGS_DIR . '/courses.json') ? $read('courses.json') : null;
    if ($meta !== null && isset($tables['theme_eadtraining_pages'])) {
        $tables['theme_eadtraining_pages'] = sitesettings_localise_pages($tables['theme_eadtraining_pages'], $meta);
    }

    $theme = $settings['core']['theme'] ?? null;
    if ($theme !== null && !is_dir(core_component::get_plugin_directory('theme', $theme) ?? '')) {
        cli_error("Theme '{$theme}' is not in this code base: git pull first.");
    }

    // --keepcolours: a site whose admin has picked a colour theme keeps it (a new site takes the source's).
    $keepcolours = !empty($GLOBALS['options']['keepcolours'])
        && (string) get_config('theme_eadtraining', 'colortheme') !== '';

    $transaction = $DB->start_delegated_transaction();

    foreach ($settings['core'] ?? [] as $name => $value) {
        set_config($name, $value);
    }
    foreach ($settings['plugins'] ?? [] as $plugin => $config) {
        foreach ($config as $name => $value) {
            // Exports made before SITESETTINGS_OWN existed can still hold these.
            if (($plugin === 'theme_eadtraining' && in_array($name, SITESETTINGS_OWN, true))
                    || ($keepcolours && in_array($name, SITESETTINGS_COLOURS[$plugin] ?? [], true))) {
                continue;
            }
            set_config($name, $value, $plugin);
        }
    }

    $dbman = $DB->get_manager();
    foreach ($tables as $table => $rows) {
        if (!in_array($table, SITESETTINGS_TABLES, true) || !$dbman->table_exists($table)) {
            echo "Skipped table {$table} (not on this site).\n";
            continue;
        }
        $DB->delete_records($table);
        foreach ($rows as $row) {
            $DB->import_record($table, $row);
        }
        $dbman->reset_sequence($table);
    }

    // Replace the copied file areas with the exported files.
    $fs = get_file_storage();
    $context = context_system::instance();
    foreach (SITESETTINGS_FILES as $component => $areas) {
        if ($areas === null) {
            $fs->delete_area_files($context->id, $component);
        } else {
            foreach ($areas as $area) {
                $fs->delete_area_files($context->id, $component, $area);
            }
        }
    }
    foreach ($files as $file) {
        $source = SITESETTINGS_DIR . '/files/' . $file['path'];
        if (!array_key_exists($file['component'], SITESETTINGS_FILES) || !is_readable($source)) {
            echo "Skipped file {$file['path']}.\n";
            continue;
        }
        $fs->create_file_from_pathname([
            'contextid' => $context->id, 'component' => $file['component'], 'filearea' => $file['filearea'],
            'itemid' => $file['itemid'], 'filepath' => $file['filepath'], 'filename' => $file['filename'],
            'mimetype' => $file['mimetype'], 'author' => $file['author'], 'license' => $file['license'],
        ], $source);
    }

    $transaction->allow_commit();

    theme_reset_all_caches();
    purge_all_caches();

    echo "Imported the settings, " . implode(', ', array_map(fn($t) => count($tables[$t] ?? []) . " $t", SITESETTINGS_TABLES)) .
        " and " . count($files) . " files. Caches purged.\n" .
        "Site colour theme: " . ((string) get_config('theme_eadtraining', 'colortheme') ?: '(default)') .
        ($keepcolours ? " (this site's own, kept)" : '') . ", theme: " . ($theme ?? '(unchanged)') . ".\n";
}
