---
name: no-database-access
description: Rules for any task in this project that would read, query, change, clean up, reset, seed or inspect database data (Moodle main site or tenants). Claude never touches the database itself; it writes or edits a script and the user runs it. Use before running any command that connects to MySQL/MariaDB or bootstraps Moodle with a DB connection, and whenever data has to be cleaned up.
---

# No database access

Claude must never access this project's databases: not the main site's database and not any tenant's (`tipps_<slug>`).
That holds even for read-only checks, and even when the user or a task seems to need it.

## Never run

- `mysql`, `mysqldump`, `mysqladmin`, phpMyAdmin, or any other SQL client.
- PHP code that connects to the database: `new mysqli(...)`, `new PDO(...)`, or `require config.php` without
  `ABORT_AFTER_CONFIG`.
- Moodle CLI scripts, which all connect to the database: `admin/cli/*.php` (upgrade, purge_caches, cfg, cron,
  install_database, ...), `public/admin/tool/*/cli/*.php`, `public/admin/tool/phpunit/cli/init.php`.
- `tenants.php` (`create`, `delete`, `seed`, `each`), the `samples/` scripts, `cleanup.php` and `seed.php`.

Reading the code, the schema (`db/install.xml`, `db/upgrade.php`) and the files in the repository is allowed.

## What to do instead

1. Write or change a script in the repository that does the job.
2. Run `php -l <script>` to check its syntax. That does not connect to the database.
3. Give the user the exact command to run, for example `! C:\xampp\php\php.exe cleanup.php`, and let them run it.
4. If the result matters for the next step, ask the user to paste the output.

When a code change needs an upgrade or a cache purge, say which command the user should run
(`php tenants.php each admin/cli/upgrade.php --non-interactive` or
`php tenants.php each admin/cli/purge_caches.php`). Don't run it.

## Adding demo data

`seed.php` (project root) adds a new batch of realistic data every time it runs: 10 students and 10 faculty with
real-looking Indian names, 3 courses from a catalogue of real subjects (2, 3 and 4 sections, one of every enabled
activity type, named for its topic), announcements, forum discussions, book chapters, glossary terms, quiz
questions, assignment submissions and grades, calendar events, subscription plans with different roles, paid
subscribers (core payments, lmspay and lmssub orders), pending and failed payment attempts, role requests, a
cohort, messages and starred courses. The admin joins the new courses (as teacher; `--adminrole=student|none`), gets them
starred and two messages, so the admin login shows the data too; the admin account itself is never changed. It draws everything from a fixed random seed (`--seed`,
default 20261203), so `php seed.php --reset` (cleanup.php first, then seed) gives every developer the same data
set with the same usernames. Keep it that way: use `mt_rand`/`array_rand`, never `random_int` or `random_string`.
Without `--reset` a run adds a further batch next to the old one. One site: `php seed.php [--password=...]`; every site:
`php tenants.php each seed.php`. To change what it adds, edit the script and tell the user to run it.

## Cleaning up data

`cleanup.php` (project root) wipes the current data of one site every time it runs. It removes all courses,
users (except site admins and guest), cohorts, messages, logs, payments, the lmssub plans and subscriptions, the
gateway orders, Google Calendar connections and role requests, then empties the file trash and caches. It keeps the
site settings, plugins, roles, payment accounts and the site admins.

- One site: `php cleanup.php` (asks for the database name) or `php cleanup.php --yes`. Set `TENANT=<slug>` for a
  tenant.
- Every site: `php tenants.php each cleanup.php --yes`.

When the user wants more or other data cleaned up, edit `cleanup.php`. Use Moodle's APIs (`delete_course`,
`delete_user`, `core_course_category::delete_full`, `cohort_delete_cohort`) so related records and files go
too, and empty a plugin's data tables only after checking its `db/install.xml`. When you add a plugin with data
tables, add those tables to the list in `cleanup.php`. Then tell the user to run it. Never run it yourself.

## Removing only the demo data

`unseed.php` (project root) removes only what the seeding scripts added and keeps real data: seed.php's users
(email `<username>@example.com`), courses (catalogue code + month, e.g. `PSY101-202612`), their plans, payments,
subscriptions, role requests, messages, cohorts and site events; `tenants.php seed`'s `tool_generator_*` users and
`testcourse_*` courses; the `samples/` courses and Level 2 activities; then empty seeding categories.
`php unseed.php --dry-run` lists it, `php unseed.php --yes` removes it; every site: `php tenants.php each unseed.php --yes`.
When a seeding script starts creating something new, add how to recognise it to `unseed.php`. Never run it yourself.
