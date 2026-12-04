# Setup on Windows (XAMPP)

Sets up a working copy of TIPPS Excel LMS (Moodle 5.3 with custom plugins and multi-tenancy) on Windows with
XAMPP. The examples use:

| Thing | Value |
|---|---|
| XAMPP | `C:\xampp` |
| Code | `C:\xampp\htdocs\tipps_excel` |
| Site URL | `http://localhost/tipps_excel` |
| Tenant URL | `http://<slug>.localhost/tipps_excel` |
| Main data folder | `C:\xampp\moodledata` |
| Tenant data folders | `C:\xampp\moodledata-tenants\<slug>` |
| Main database | `tipps_moodle` |
| Tenant databases | `tipps_<slug>` |
| DB user | `moodle` |

Replace them with your own values where they differ. For Ubuntu see [README_SETUP_UBUNTU.md](README_SETUP_UBUNTU.md).

1. [Requirements](#1-requirements)
2. [Install the tools](#2-install-the-tools)
3. [PHP settings](#3-php-settings)
4. [Get the code](#4-get-the-code)
5. [Data folders](#5-data-folders)
6. [Database](#6-database)
7. [Apache](#7-apache)
8. [config-local.php](#8-config-localphp)
9. [Install Moodle](#9-install-moodle)
10. [Tenants](#10-tenants)
11. [Cron](#11-cron)
12. [Everyday commands](#12-everyday-commands)
13. [Troubleshooting](#13-troubleshooting)

---

## 1. Requirements

| | Version |
|---|---|
| PHP | 8.3 or newer |
| Database | MariaDB 11.4 or newer (or MySQL 8.4+) |
| Web server | Apache 2.4 with `mod_rewrite` (comes with XAMPP) |
| Composer | 2.x |
| Git | any recent version |
| Node.js | only to rebuild JavaScript/CSS: the version in `.nvmrc` |

---

## 2. Install the tools

1. **XAMPP** with PHP 8.3 or newer: <https://www.apachefriends.org>. Install it to `C:\xampp`.
2. **MariaDB 11.4+.** XAMPP's own MariaDB is often older (10.4). Check it in a command prompt:

   ```
   C:\xampp\mysql\bin\mysqld.exe --version
   ```

   If it is older than 11.4, install MariaDB 11.4 from <https://mariadb.org/download/>. Either replace
   `C:\xampp\mysql` with it (stop XAMPP's MySQL first and keep a copy of the old `data` folder), or install it as
   a separate Windows service on port 3306 and leave XAMPP's MySQL stopped.
3. **Git for Windows**: <https://git-scm.com/download/win>.
4. **Composer**: <https://getcomposer.org/Composer-Setup.exe>. When it asks for PHP, pick
   `C:\xampp\php\php.exe`.
5. Optional, for developers: **Node.js** (the version in `.nvmrc`, e.g. through `nvm-windows`).

---

## 3. PHP settings

Open **XAMPP Control Panel → Apache → Config → PHP (php.ini)** and set:

```ini
max_input_vars = 5000
memory_limit = 256M
upload_max_filesize = 200M
post_max_size = 200M
max_execution_time = 300
```

Make sure these lines are **not** commented out (no `;` at the start):

```ini
extension=curl
extension=gd
extension=intl
extension=mbstring
extension=mysqli
extension=soap
extension=sodium
extension=zip
extension=fileinfo
extension=exif
```

Check from a command prompt:

```
C:\xampp\php\php.exe -v
C:\xampp\php\php.exe -i | findstr max_input_vars
```

---

## 4. Get the code

```
cd C:\xampp\htdocs
git clone https://github.com/sanjanasrao84-hue/tipps_excel.git tipps_excel
cd tipps_excel
composer install --no-dev
```

`vendor/` is not in git; Moodle needs it for its REST API. Use `composer install` without `--no-dev` if you
want to run PHPUnit or code style checks. Run it again after any `git pull` that changes `composer.lock`.

---

## 5. Data folders

Create them **outside** `htdocs` so they are never served:

```
mkdir C:\xampp\moodledata
mkdir C:\xampp\moodledata-tenants
```

---

## 6. Database

Start **Apache** and **MySQL** in the XAMPP Control Panel, then:

```
C:\xampp\mysql\bin\mysql.exe -u root -p
```

```sql
CREATE DATABASE tipps_moodle CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'moodle'@'localhost' IDENTIFIED BY 'ChangeMe#123';
GRANT ALL PRIVILEGES ON `tipps\_%`.* TO 'moodle'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

The user must be allowed to create `tipps_*` databases, because `tenants.php create` makes one per tenant.

Recommended MariaDB settings: in `C:\xampp\mysql\bin\my.ini`, under `[mysqld]`:

```ini
character-set-server = utf8mb4
collation-server = utf8mb4_unicode_ci
innodb_file_per_table = 1
max_allowed_packet = 256M
```

Restart MySQL after the change.

---

## 7. Apache

Moodle 5.x must serve only the `public/` folder. Create `C:\xampp\apache\conf\extra\httpd-moodle.conf`:

```apache
# tipps_excel (Moodle 5.3): serve only its public/ folder at /tipps_excel.
Alias /tipps_excel "C:/xampp/htdocs/tipps_excel/public"

<Directory "C:/xampp/htdocs/tipps_excel/public">
    Options FollowSymLinks
    AllowOverride None
    Require all granted
    DirectoryIndex index.php
    FallbackResource /tipps_excel/r.php
    # .php URLs that are not files also go to the Moodle router.
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule \.php$ /tipps_excel/r.php [L]
    # Never serve internal files.
    RedirectMatch 404 /\..*$
    RedirectMatch 404 (\/vendor\/|\/node_modules\/|composer\.json|\/readme|\/README|readme\.txt|\/upgrade\.txt|\/UPGRADING\.md|db\/install\.xml|\/fixtures\/|\/behat\/|phpunit\.xml|\.lock|environment\.xml)
</Directory>
```

At the end of `C:\xampp\apache\conf\httpd.conf` add:

```apache
Include conf/extra/httpd-moodle.conf
```

In the same file, check that `LoadModule rewrite_module modules/mod_rewrite.so` is not commented out.
Restart Apache in the XAMPP Control Panel.

---

## 8. config-local.php

`config.php` is in git and holds only the tenant logic. This machine's settings go into `config-local.php`,
which is **not** in git:

```
copy config-local.example.php config-local.php
notepad config-local.php
```

```php
$basedomain  = 'localhost';
$urlpattern  = 'http://%s/tipps_excel';
$tenantsroot = 'C:\\xampp\\moodledata-tenants';

$CFG->dbtype    = 'mariadb';
$CFG->dblibrary = 'native';
$CFG->dbhost    = 'localhost';
$CFG->dbuser    = 'moodle';
$CFG->dbpass    = 'ChangeMe#123';
$CFG->prefix    = 'mdl_';
// keep $CFG->dboptions from the example

$maindbname   = 'tipps_moodle';
$maindataroot = 'C:\\xampp\\moodledata';
```

Never commit `config-local.php`.

---

## 9. Install Moodle

### A. New empty site

From `C:\xampp\htdocs\tipps_excel`:

```
C:\xampp\php\php.exe admin\cli\install_database.php --agree-license --adminpass="Admin#Pass123" --fullname="Tipps Excel" --shortname="tippsexcel" --adminemail="admin@example.com"
```

### B. Copy of an existing site

1. Import its database dump:
   `C:\xampp\mysql\bin\mysql.exe -u root -p tipps_moodle < tipps_moodle.sql`
2. Copy its data folder into `C:\xampp\moodledata` (you can leave out `cache`, `localcache`, `sessions`, `temp`).
3. Upgrade and fix stored URLs:

   ```
   C:\xampp\php\php.exe admin\cli\upgrade.php --non-interactive
   C:\xampp\php\php.exe public\admin\tool\replace\cli\replace.php --search="<old URL>" --replace="http://localhost/tipps_excel" --shorten --non-interactive
   C:\xampp\php\php.exe admin\cli\purge_caches.php
   ```

### Then

Open <http://localhost/tipps_excel> and log in as `admin`. Check **Site administration → Notifications** and
**Site administration → Server → Environment** for warnings.

Optional demo data, **test sites only** (it deletes the site's courses and users first):
`C:\xampp\php\php.exe seed.php --reset`.

---

## 10. Tenants

Each tenant has its own database, data folder and subdomain. Browsers resolve `*.localhost` to your own PC,
so a tenant opens at `http://<slug>.localhost/tipps_excel` without any extra setup.

```
C:\xampp\php\php.exe tenants.php create acme "Acme#Pass123" "Acme Training"
```

Open <http://acme.localhost/tipps_excel> and log in as `admin` / `Acme#Pass123`.

If a tool cannot find the host, add `127.0.0.1 acme.localhost` to `C:\Windows\System32\drivers\etc\hosts`
(edit as administrator).

To run a CLI script for one tenant, set `TENANT`:

```powershell
# PowerShell
$env:TENANT="acme"; C:\xampp\php\php.exe admin\cli\purge_caches.php; $env:TENANT=""
```

```
:: cmd
set TENANT=acme
C:\xampp\php\php.exe admin\cli\purge_caches.php
set TENANT=
```

Without `TENANT`, scripts run on the main site. More in [TENANTS.md](TENANTS.md).

---

## 11. Cron

Moodle needs its cron every minute. In **Task Scheduler → Create Task**:

- **Triggers:** Daily, then *Repeat task every* **1 minute** *for a duration of* **Indefinitely**.
- **Actions:** Start a program
  - Program: `C:\xampp\php\php.exe`
  - Arguments: `tenants.php each admin/cli/cron.php --keep-alive=0`
  - Start in: `C:\xampp\htdocs\tipps_excel`
- **General:** *Run whether user is logged on or not*.

On a development PC you can skip this and run
`C:\xampp\php\php.exe admin\cli\cron.php` by hand when you need it.

---

## 12. Everyday commands

Run from `C:\xampp\htdocs\tipps_excel`. `php` below means `C:\xampp\php\php.exe`.

| Task | Command |
|---|---|
| Update the code | `git pull` then `composer install --no-dev` |
| Upgrade every site after an update | `php tenants.php each admin/cli/upgrade.php --non-interactive` |
| Purge caches on every site | `php tenants.php each admin/cli/purge_caches.php` |
| List tenants | `php tenants.php list` |
| Create a tenant | `php tenants.php create <slug> <adminpass> "Full name"` |
| Delete a tenant | `php tenants.php delete <slug>` |
| Rebuild JavaScript/CSS | `npm install`, then `npx grunt` |
| Run Jest tests | `npm test` |
| Code style | `vendor\bin\phpcs --standard=moodle <path>` |

Moving the site to Ubuntu: see [README_SETUP_UBUNTU.md](README_SETUP_UBUNTU.md). Copy the database dump and the data
folder together, create a new `config-local.php` there (the paths differ), and run the URL replace.

---

## 13. Troubleshooting

| Symptom | Cause / fix |
|---|---|
| `Missing config-local.php` | Create it from `config-local.example.php` (step 8). |
| `Unknown site` (404) | The host name doesn't match `$basedomain`, or the subdomain is not a tenant (`php tenants.php list`). |
| `Unknown tenant: x` from a CLI script | `TENANT=x` is still set. Clear it (`$env:TENANT=""`) for the main site. |
| `rootdirpublic` error | Apache points at the project root. The `Alias` must point at `...\tipps_excel\public` (step 7). |
| Pages without styles, 404 on `/r.php/...` | `FallbackResource` is missing, or `mod_rewrite` is not loaded (step 7). |
| "undefined" error box on the Dashboard; HTTP 500 from `/r.php/api/...` | `vendor\` is missing: run `composer install --no-dev`. |
| `max_input_vars` warning | Set `max_input_vars = 5000` in `php.ini` and restart Apache. |
| `Access denied ... CREATE DATABASE` on `tenants.php create` | The `GRANT ... ON tipps\_%` from step 6 is missing. |
| Database version too old | Install MariaDB 11.4+ (step 2). |
| Apache won't start (port 80 in use) | Another program (IIS, Skype, another web server) uses port 80. Stop it, or change `Listen` in `httpd.conf`. |
| Errors after `git pull` | Run the upgrade (step 12). Log: `C:\xampp\apache\logs\error.log`. |
