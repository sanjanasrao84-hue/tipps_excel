# Multi-tenant setup

One codebase serves many clients (tenants). Each tenant has its own database and data folder and is
picked by subdomain:

| URL | Database | Data folder |
|---|---|---|
| `http://localhost/tipps_excel` (main site) | `tipps_moodle` | `D:\xampp-8.5\tippsmoodledata` |
| `http://<slug>.localhost/tipps_excel` | `tipps_<slug>` | `D:\xampp-8.5\tenants\<slug>` |

**Own domains (server):** each tenant can have its own domain(s), e.g. `tippsexcel.com`, set by the super admin in the
Tenant Manager (Create: Domain; then Edit domains). The first domain is the site's address; the others (`www.`) forward to
it. Changing the address also rewrites the links stored in its courses. The main site is then opened only at `$mainhost`
(e.g. `https://<server IP>:8443`), and the Tenant Manager works on every domain: `<any tenant domain>/tenantmanager.php`.
Each domain's DNS must point to the server and have a certificate (Cloudflare for SaaS, or Let's Encrypt). Leave
`$basedomain` out of `config-local.php` there; `$tenantdomains` gives tenants default domains until saved in the manager.

How it works: `config.php` reads the tenant's domain or the subdomain (or the `TENANT` environment variable for CLI scripts)
and points Moodle at that tenant's database and data folder. A tenant exists when its data folder exists;
any other subdomain gets a 404. `config-local.php` (not in git) holds the settings to change per machine:
`$basedomain`, `$urlpattern` and `$tenantsroot`.

All commands below run from the project root (`D:\xampp-8.5\htdocs\tipps_excel`). On this machine use
`D:\xampp-8.5\php\php.exe` in place of `php`.

## Create a tenant

```
php tenants.php create <slug> <adminpass> "Site full name"
```

- `<slug>`: 1–30 lowercase letters/digits, e.g. `acme`. It becomes the subdomain and the database name.
- Takes a few minutes (it runs the full Moodle installer).
- If it fails, the database and folder are removed again, so you can rerun the same command.

Example:

```
php tenants.php create acme "Acme#Pass123" "Acme Training"
```

Then open `http://acme.localhost/tipps_excel` and log in as `admin` / `Acme#Pass123`.
On first login Moodle asks the admin to fill in an email address.

## Seed test data

```
php tenants.php seed <slug> [XS|S|M] [userpass]
```

Fills a tenant with generated courses, users, enrolments and activities using Moodle's built-in
generator (`admin/tool/generator`). Use it on **test tenants only**: the data can't be removed
separately — delete the tenant instead.

| Size | Courses | Approx. data | Approx. time |
|---|---|---|---|
| XS (default) | 3 | 10 MB | 30 s |
| S | 8 | 50 MB | 2 min |
| M | 73 | 200 MB | 10 min |

Test users are `tool_generator_000001`, `tool_generator_000002`, … with password `userpass`
(default `Test#Pass123`). The data set is fixed, so every seeded tenant gets the same content.

Example — a full test tenant from scratch:

```
php tenants.php create demo "Demo#Pass123" "Demo Client"
php tenants.php seed demo S
```

## Other commands

```
php tenants.php list                      # list tenants
php tenants.php delete <slug> [--yes]     # drop database + data folder (asks you to type the slug, unless --yes)
php tenants.php deactivate <slug>         # block the tenant's site without touching its data (reversible)
php tenants.php activate <slug>           # un-block a deactivated tenant
php tenants.php each <cli script> [args]  # run a Moodle CLI script for the main site and every tenant
```

## Super Admin Tenant Manager (web UI)

A web page that wraps the `create` / `delete` / `activate` / `deactivate` commands above, for anyone who'd
rather click than use the CLI:

```
http://<basedomain>/<urlpattern suffix>/tenantmanager.php     e.g. http://localhost/lms/tenantmanager.php
```

It is **not** Moodle's own login and has no relation to any tenant's admin account — it's a completely
separate credential stored only in `config-local.php` (`$superadminuser`, `$superadminpasshash`), checked
with a plain PHP session, no database connection at all. That's deliberate: it keeps working even if a
tenant's database is broken, and a tenant's own admin has no path to it (different login, different
credentials, nothing shared).

To change the password:

```
php -r "echo password_hash('new-password', PASSWORD_DEFAULT);"
```

and paste the result into `$superadminpasshash` in `config-local.php`.

`each` is how you maintain all sites at once:

```
php tenants.php each admin/cli/upgrade.php --non-interactive   # after every code update
php tenants.php each admin/cli/cron.php --keep-alive=0          # schedule every minute
php tenants.php each admin/cli/purge_caches.php
```

To run any Moodle CLI script for one tenant, set `TENANT` (PowerShell: `$env:TENANT="acme"`;
cmd: `set TENANT=acme`; Linux: `TENANT=acme php ...`). Unset means the main site.

## Fast tenant creation

The first `create` (from the tenant manager or the command line) first makes a hidden, deactivated tenant `blanktenant`, which
takes as long as a full installation; `php tenants.php prepare` does only that, ahead of time. Every `create` copies its database and files instead of installing Moodle, upgrades the copy if needed and
gives it its own name, admin password, address and security keys (`newtenant.php`). If the copy fails, `create` does the full
installation. `each admin/cli/upgrade.php` and `each admin/cli/purge_caches.php` include the blank tenant; other `each`
scripts and `list` leave it out. To make it anew: `php tenants.php delete blanktenant`; the next `create` does it.

## Video provider per tenant (VdoCipher or Gumlet)

The super admin chooses it in the tenant manager (`tenantmanager.php`), which asks for it once the tenant is created
(it can be skipped) and has an **Edit video settings** button for each tenant. The keys are entered there too. They are stored in `.video.json` in the tenant's data folder; `config.php`
applies them over the site's own settings, so the tenant's admin cannot see or change them. The same from the command line:
`php tenants.php setvideo <slug> <json file>`.

For the main site, and tenants not set up there yet, the site's admin chooses it on the site: **Site administration → Plugins → Filters → Video hosting
(Gumlet)**. The choice and the keys are stored in that tenant's database, so other tenants are not affected.

To let several tenants use one Gumlet account, give each a workspace of its own in that account and list them in
`config-local.php` (`$gumletaccount` and `$gumlettenants`, see `config-local.example.php`). Their admins then only
choose the provider and never see the keys. These values win over anything entered on the tenant's settings page.
Tenants in one account share Gumlet's limit of 1,000 API requests an hour.

Gumlet keys entered on a site are encrypted with the key in its data folder (`secret/`): back up the database and the
data folder together.

## Local testing

Browsers resolve `*.localhost` to your own machine, so `http://<slug>.localhost/tipps_excel` works with
no setup. If a tool can't find the host, add a line per tenant to `C:\Windows\System32\drivers\etc\hosts`
(edit as administrator): `127.0.0.1 acme.localhost`.

Each subdomain has its own login cookie, so you can be logged in to several tenants at once.

## Production checklist

- DNS: wildcard record `*.yourdomain.com` → server IP.
- SSL: wildcard certificate (Let's Encrypt needs DNS validation for wildcards).
- Apache: one VirtualHost with `ServerAlias *.yourdomain.com` and `DocumentRoot` set to `<project>/public`.
- `config-local.php`: `$basedomain = 'yourdomain.com'`, `$urlpattern = 'https://%s'`, `$tenantsroot` outside the web root.
- Database: a dedicated user that may create databases, not `root` with an empty password.
- Cron: `php tenants.php each admin/cli/cron.php --keep-alive=0` every minute. Tenants run one after another;
  with many tenants a pass can take longer than a minute.
- Backups: each tenant's database (`tipps_<slug>`) plus its data folder.

Full server installation (Apache, PHP, MariaDB, import, SSL, tenants): see [SERVER_SETUP.md](SERVER_SETUP.md).
