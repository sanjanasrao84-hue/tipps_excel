# Setup on Ubuntu

Sets up a working copy of TIPPS Excel LMS (Moodle 5.3 with custom plugins and multi-tenancy) on Ubuntu, for
development or testing. The examples use:

| Thing | Value |
|---|---|
| Code | `/var/www/tipps_excel` |
| Site URL | `http://tipps.localhost` |
| Tenant URL | `http://<slug>.tipps.localhost` |
| Main data folder | `/var/www/moodledata` |
| Tenant data folders | `/var/www/moodledata-tenants/<slug>` |
| Main database | `tipps_moodle` |
| Tenant databases | `tipps_<slug>` |
| DB user | `moodle` |

Replace them with your own values where they differ. For a **public server** with a real domain, HTTPS,
wildcard DNS and backups, follow [SERVER_SETUP.md](SERVER_SETUP.md); the steps are the same, with SSL and DNS
added. For Windows see [README_SETUP_WINDOWS.md](README_SETUP_WINDOWS.md).

1. [Requirements](#1-requirements)
2. [Install the tools](#2-install-the-tools)
3. [PHP and MariaDB settings](#3-php-and-mariadb-settings)
4. [Database](#4-database)
5. [Get the code](#5-get-the-code)
6. [Data folders](#6-data-folders)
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
| Ubuntu | 24.04 LTS or newer |
| PHP | 8.3 or newer |
| Database | MariaDB 11.4 or newer (or MySQL 8.4+) |
| Web server | Apache 2.4 with `mod_rewrite` |
| Composer | 2.x |
| Node.js | only to rebuild JavaScript/CSS: the version in `.nvmrc` |

---

## 2. Install the tools

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y git curl unzip apache2 composer
sudo a2enmod rewrite headers
sudo apt install -y php libapache2-mod-php php-cli \
  php-mysql php-curl php-gd php-intl php-mbstring php-soap php-xml php-zip php-bcmath php-opcache
php -v   # must show 8.3 or newer
```

MariaDB 11.4 (Ubuntu 24.04 ships 10.11, which is too old):

```bash
curl -LsS https://r.mariadb.com/downloads/mariadb_repo_setup | sudo bash -s -- --mariadb-server-version="mariadb-11.4"
sudo apt update
sudo apt install -y mariadb-server mariadb-client
sudo systemctl enable --now mariadb
mariadb --version                  # must show 11.4 or newer
sudo mariadb-secure-installation   # set a root password, remove anonymous users and the test DB
```

Optional, for developers: Node.js through `nvm` (`nvm install` in the project folder reads `.nvmrc`).

---

## 3. PHP and MariaDB settings

PHP settings for Moodle, for both the website and command-line scripts:

```bash
PHPV=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
sudo tee /etc/php/$PHPV/mods-available/moodle.ini > /dev/null <<'EOF'
memory_limit = 256M
upload_max_filesize = 200M
post_max_size = 200M
max_input_vars = 5000
max_execution_time = 300
opcache.enable = 1
EOF
sudo phpenmod moodle
php -i | grep max_input_vars   # should show 5000
```

MariaDB character set:

```bash
sudo tee /etc/mysql/mariadb.conf.d/90-moodle.cnf > /dev/null <<'EOF'
[mysqld]
character-set-server = utf8mb4
collation-server = utf8mb4_unicode_ci
innodb_file_per_table = 1
max_allowed_packet = 256M
EOF
sudo systemctl restart mariadb apache2
```

---

## 4. Database

```bash
sudo mariadb <<'EOF'
CREATE DATABASE tipps_moodle CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'moodle'@'localhost' IDENTIFIED BY 'ChangeMe#123';
GRANT ALL PRIVILEGES ON `tipps\_%`.* TO 'moodle'@'localhost';
FLUSH PRIVILEGES;
EOF
```

The user must be allowed to create `tipps_*` databases, because `tenants.php create` makes one per tenant.

---

## 5. Get the code

```bash
sudo git clone https://github.com/sanjanasrao84-hue/tipps_excel.git /var/www/tipps_excel
cd /var/www/tipps_excel
sudo composer install --no-dev --no-interaction
```

If the repository is private, GitHub asks for a username plus a personal access token as the password (or set
up an SSH deploy key). `vendor/` is not in git; Moodle needs it for its REST API. Run `composer install` again
after any `git pull` that changes `composer.lock`. Use it without `--no-dev` to run PHPUnit or code style checks.

On a development machine you may prefer to clone into your home folder and own the files yourself; then use
that path everywhere below instead of `/var/www/tipps_excel`, and make sure `www-data` can read it.

---

## 6. Data folders

The data folders must be **outside** the web root and writable by Apache (`www-data`):

```bash
sudo mkdir -p /var/www/moodledata /var/www/moodledata-tenants
sudo chown -R www-data:www-data /var/www/moodledata /var/www/moodledata-tenants
sudo chmod -R 2770 /var/www/moodledata /var/www/moodledata-tenants
```

---

## 7. Apache

Moodle 5.x must serve only the `public/` folder.

```bash
sudo nano /etc/apache2/sites-available/tipps.conf
```

```apache
<VirtualHost *:80>
    ServerName  tipps.localhost
    ServerAlias *.tipps.localhost

    # Only the public/ folder is reachable from the web.
    DocumentRoot /var/www/tipps_excel/public
    <Directory /var/www/tipps_excel/public>
        Options -Indexes +FollowSymLinks
        AllowOverride None
        Require all granted
        AcceptPathInfo On
        FallbackResource /r.php
        DirectoryIndex index.php
    </Directory>

    ErrorLog  ${APACHE_LOG_DIR}/tipps_error.log
    CustomLog ${APACHE_LOG_DIR}/tipps_access.log combined
</VirtualHost>
```

```bash
sudo a2ensite tipps
sudo apache2ctl configtest   # must say "Syntax OK"
sudo systemctl reload apache2
```

Browsers send `*.localhost` names to your own machine. For command-line tools (`curl`, ...), add them to
`/etc/hosts`:

```
127.0.0.1  tipps.localhost acme.tipps.localhost
```

---

## 8. config-local.php

`config.php` is in git and holds only the tenant logic. This machine's settings go into `config-local.php`,
which is **not** in git:

```bash
cd /var/www/tipps_excel
sudo cp config-local.example.php config-local.php
sudo nano config-local.php
```

```php
$basedomain  = 'tipps.localhost';
$urlpattern  = 'http://%s';
$tenantsroot = '/var/www/moodledata-tenants';

$CFG->dbtype    = 'mariadb';
$CFG->dblibrary = 'native';
$CFG->dbhost    = 'localhost';
$CFG->dbuser    = 'moodle';
$CFG->dbpass    = 'ChangeMe#123';
$CFG->prefix    = 'mdl_';
// keep $CFG->dboptions from the example

$maindbname   = 'tipps_moodle';
$maindataroot = '/var/www/moodledata';
```

Protect it, since it holds the DB password:

```bash
sudo chown root:www-data config-local.php
sudo chmod 640 config-local.php
```

Quick check (prints the database name and URL without connecting):

```bash
sudo -u www-data php -r 'define("CLI_SCRIPT",1);define("ABORT_AFTER_CONFIG",1);require "config.php";echo $CFG->dbname," ",$CFG->wwwroot,"\n";'
```

---

## 9. Install Moodle

Run every Moodle and tenant command as `www-data`, so the files it creates stay writable by the website.

### A. New empty site

```bash
cd /var/www/tipps_excel
sudo -u www-data php admin/cli/install_database.php --agree-license \
  --adminpass='Admin#Pass123' --fullname="Tipps Excel" --shortname="tippsexcel" --adminemail="admin@example.com"
```

### B. Copy of an existing site (e.g. from a Windows/XAMPP machine)

1. On the source machine, export the database:
   `mysqldump -u root -p --single-transaction --routines --default-character-set=utf8mb4 tipps_moodle > tipps_moodle.sql`
   (on XAMPP: `C:\xampp\mysql\bin\mysqldump.exe ...`).
2. Import it: `sudo mariadb tipps_moodle < tipps_moodle.sql`
3. Copy its data folder into `/var/www/moodledata` (you can leave out `cache`, `localcache`, `sessions`,
   `temp`), then repeat the `chown`/`chmod` from step 6.
4. Upgrade and fix stored URLs:

   ```bash
   sudo -u www-data php admin/cli/upgrade.php --non-interactive
   sudo -u www-data php public/admin/tool/replace/cli/replace.php \
     --search="http://localhost/tipps_excel" --replace="http://tipps.localhost" --shorten --non-interactive
   sudo -u www-data php admin/cli/purge_caches.php
   ```

### Then

Open <http://tipps.localhost> and log in as `admin`. Check **Site administration → Notifications** and
**Site administration → Server → Environment** for warnings.

Optional demo data, **test sites only** (it deletes the site's courses and users first):
`sudo -u www-data php seed.php --reset`.

---

## 10. Tenants

Each tenant has its own database, data folder and subdomain:

```bash
cd /var/www/tipps_excel
sudo -u www-data php tenants.php create acme 'Acme#Pass123' "Acme Training"
```

Open <http://acme.tipps.localhost> and log in as `admin` / `Acme#Pass123`.

- The slug is 1–30 lowercase letters/digits. It becomes the subdomain and the database name `tipps_acme`.
- It takes a few minutes (it runs the full Moodle installer). If it fails, it rolls back, so you can rerun it.
- Always run `tenants.php` as `www-data`. Run as root, it creates folders the website can't write to.

To run a CLI script for one tenant, set `TENANT` (unset = main site):

```bash
sudo -u www-data TENANT=acme php admin/cli/purge_caches.php
```

More in [TENANTS.md](TENANTS.md).

---

## 11. Cron

Moodle needs its cron every minute. This line runs it for the main site and every tenant:

```bash
sudo crontab -u www-data -e
```

```
* * * * * cd /var/www/tipps_excel && php tenants.php each admin/cli/cron.php --keep-alive=0 > /dev/null 2>&1
```

---

## 12. Everyday commands

Run from `/var/www/tipps_excel`.

| Task | Command |
|---|---|
| Update the code | `sudo git pull` then `sudo composer install --no-dev --no-interaction` |
| Upgrade every site after an update | `sudo -u www-data php tenants.php each admin/cli/upgrade.php --non-interactive` |
| Purge caches on every site | `sudo -u www-data php tenants.php each admin/cli/purge_caches.php` |
| List tenants | `sudo -u www-data php tenants.php list` |
| Create a tenant | `sudo -u www-data php tenants.php create <slug> <adminpass> "Full name"` |
| Delete a tenant | `sudo -u www-data php tenants.php delete <slug>` |
| Rebuild JavaScript/CSS | `npm install`, then `npx grunt` |
| Run Jest tests | `npm test` |
| Code style | `vendor/bin/phpcs --standard=moodle <path>` |

Notes when coming from Windows:

- Create a new `config-local.php` here; don't copy the Windows one (the paths differ).
- Linux file names are case-sensitive. A file referred to with different upper/lower case works on Windows
  but fails here with "file not found".
- The `samples/` scripts contain a Windows path: pass `--config=/var/www/tipps_excel/config.php`.

---

## 13. Troubleshooting

| Symptom | Cause / fix |
|---|---|
| `Missing config-local.php` | Create it from `config-local.example.php` (step 8). |
| `Unknown site` (404) | The host name doesn't match `$basedomain`, or the subdomain is not a tenant (`tenants.php list`). |
| `Unknown tenant: x` from a CLI script | `TENANT=x` is set but `/var/www/moodledata-tenants/x` doesn't exist. |
| `rootdirpublic` error | `DocumentRoot` points at the project root. It must be `.../tipps_excel/public` (step 7). |
| Pages without styles, 404 on `/r.php/...` | The vhost needs `FallbackResource /r.php`, and `mod_rewrite` must be on (`sudo a2enmod rewrite`). |
| "undefined" error box on the Dashboard; HTTP 500 from `/r.php/api/...` | `vendor/` is missing: run `composer install --no-dev`. |
| Data folder not writable | `sudo chown -R www-data:www-data /var/www/moodledata /var/www/moodledata-tenants` |
| `Access denied ... CREATE DATABASE` on `tenants.php create` | The `GRANT ... ON tipps\_%` from step 4 is missing. |
| Database version too old | Install MariaDB 11.4+ from the MariaDB repository (step 2). |
| `max_input_vars` warning | Step 3 was skipped, or Apache wasn't restarted after it. |
| Errors after `git pull` | Run the upgrade (step 12). Log: `/var/log/apache2/tipps_error.log`. |
