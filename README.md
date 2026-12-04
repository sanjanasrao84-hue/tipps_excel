# TIPPS Excel LMS

A Moodle 5.3 site with custom plugins (subscriptions and payments, Google Calendar, organisation reports,
the `eadtraining` theme, ...) and a multi-tenant layer: one codebase serves many sites, each with its own
database and data folder, picked by subdomain.

## Setup

| Guide | For |
|---|---|
| [README_SETUP_WINDOWS.md](README_SETUP_WINDOWS.md) | A working copy on Windows with XAMPP |
| [README_SETUP_UBUNTU.md](README_SETUP_UBUNTU.md) | A working copy on Ubuntu (development or testing) |
| [SERVER_SETUP.md](SERVER_SETUP.md) | A public Ubuntu server with a domain, HTTPS, wildcard subdomains and backups |
| [TENANTS.md](TENANTS.md) | Creating and managing tenants |
| [CLAUDE.md](CLAUDE.md) | Code layout and the custom plugins |

## How the project is laid out

| Path | What it is |
|---|---|
| `public/` | The web root. Apache serves **only** this folder. Almost all of it is unmodified Moodle core. |
| `config.php` | In git. Holds only the tenant logic (picks database and data folder from the subdomain). |
| `config-local.php` | **Not in git.** This machine's domain, paths and database password. Created from `config-local.example.php`. |
| `admin/cli/` | Moodle command-line scripts (upgrade, cron, purge caches, ...). |
| `tenants.php` | Creates, lists, deletes tenants and runs a CLI script on every site. |
| `seed.php`, `cleanup.php` | Fill a test site with demo data / wipe its data. |
| `vendor/` | Composer libraries. Not in git: created by `composer install`. |

| URL | Database | Data folder |
|---|---|---|
| `<basedomain>` (main site) | `$maindbname` | `$maindataroot` |
| `<slug>.<basedomain>` (tenant) | `tipps_<slug>` | `$tenantsroot/<slug>` |

In command-line scripts the `TENANT` environment variable picks the tenant; unset means the main site.
