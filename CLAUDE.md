# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Moodle 5.3 site (`public/version.php`) with custom plugins added and a multi-tenant layer on top of it.
Almost all of `public/` is unmodified Moodle core. Change core files only when there is no other way, because
core updates overwrite them.

Moodle 5.x layout: the web root is `public/`, and the project root holds `config.php`, `admin/cli/`
(the CLI scripts), `lib/components.json` / `lib/plugins.json`, and the build tooling (Grunt, Jest,
composer). Point Apache's `DocumentRoot` at `public/`.

## Multi-tenancy (custom, not part of Moodle)

See `TENANTS.md` for the full operator guide.

- `config.php` is in git and holds only the tenant logic. It picks the database and dataroot from the web address:
  a tenant's domain → DB `tipps_<slug>` and dataroot `$tenantsroot/<slug>`. Domains are set per tenant in the Tenant
  Manager (Edit domains, saved in `$tenantsroot/.domains.json`, functions in `tenanthosts.php`); the first is the
  tenant's address (wwwroot), the others forward to it, and changing it rewrites stored links (`tenants.php setdomains`).
  `<slug>.<basedomain>` also works when `$basedomain` is set (local machines). `$mainhost` (e.g. the server's IP:port)
  → `$maindbname` / `$maindataroot`. A tenant counts as provisioned only if its dataroot directory exists.
  Any other host gets a 404. `siteerror.php` shows the message page for that, a deactivated tenant and no database.
- Machine-specific values (`$mainhost`, `$basedomain`, `$tenantdomains`, `$urlpattern`, `$tenantsroot`, DB credentials, main DB/dataroot)
  live in the untracked `config-local.php`. Copy `config-local.example.php` to create it. Never commit
  `config-local.php`.
- In CLI scripts, the `TENANT` env var picks the tenant. Unset means the main site
  (PowerShell: `$env:TENANT="acme"`).
- `tenants.php` (project root) manages tenants:
  ```
  php tenants.php create <slug> <adminpass> ["Full name"]   # CREATE DATABASE + install_database.php, rolls back on failure
  php tenants.php seed <slug> [XS|S|M] [userpass]           # tool_generator test data (test tenants only)
  php tenants.php syncdesign [slug]                         # main site's look + landing page -> every tenant (or one)
  php seedguidelines.php [--dry-run]                        # landing page guidelines for every seeded course; sets the page to
                                                            # the Practitioner's level, tenants: every level (--keeplevel: not)
  php seedtenants.php --dbadmin=root                        # 3 demo tenants (tipps, bizacademy, techskills): full
                                                            # cleanup, then seed.php --reset --teacherroles=practitioner,
                                                            # psychologist --category=..: 3 courses in one category,
                                                            # 10 students/practitioners/psychologists each in two courses,
                                                            # 3 plans (one per course) giving all three roles
                                                            # tipps: --teacherroles=practitioner,psychiatrist,
                                                            # 2 categories (2 + 1 courses), --plantypes: Single /
                                                            # Bundle / All access plans, each a pair of roles
  # create/delete accept --dbadmin=<user> [--dbadminpass=..] (or $dbadminuser in config-local.php) when the
  # Moodle DB account may not CREATE DATABASE (XAMPP: use root).
  php tenants.php colortheme <slug|main> [key]              # set a site's colour theme (sitecolours.php); no key lists
  php tenants.php prepare                                   # run by the first create: hidden 'blanktenant' that create copies (newtenant.php
                                                            # gives the copy its own name, password, keys); new secrets
                                                            # a plugin stores at install must be reset there too
  php tenants.php rename <old> <new> [--fullname=..]       # tenant to <new>.<basedomain>: data folder, database tipps_<new>
                                                            # (RENAME TABLE), links to the old address, site name
  php tenants.php relink <slug> <old address>               # after copying a tenant's database from another machine
                                                            # (exportdb.php --formysql for a MySQL server): its links point here
  php tenantcopy.php export <slug>                          # whole tenant as one file (database for MySQL, data folder,
  sudo php tenantcopy.php import <bundle.tar> [--replace]    # address); import on the server: backup, database, files,
                                                            # owner, relink, upgrade. The bundle holds user data: not in git
  php tenants.php list | delete <slug>
  php tenants.php each <cli script> [args]                  # run for main site + every tenant
  ```
- Every tenant has the main site's landing page design, listing only its own courses (its database holds only its
  own). `tenants.php syncdesign` (also run by `create`) exports the main site with `sitesettings.php export --dir=<tmp>`,
  imports it on each tenant (`--keepcolours`: a tenant whose admin has picked a colour theme keeps it; a new
  tenant starts with the main site's) and runs `landingcourses.php` there. On import, courses picked in landing page sections
  and course links are matched by short name (`courses.json` of the export); courses the tenant lacks are left out,
  and links to the source site's address are rewritten. `landingcourses.php` adds an automatic "All courses"
  section when the page has none. Rerun `syncdesign` after changing the main site's landing page.
- The landing page (`login/index.php` with the `teal-glass` login canvas: `theme_eadtraining/layout/login.php`, `classes/local/landing_*.php`,
  section models `_editor/model/tipps-*`) is the same code on every site. What an admin enters for it (Appearance > Landing page
  texts and faculty, Landing page students, Course levels) is data of that site, in `theme_eadtraining` config (`landing*`, `courselevels`).
  The TIPPS texts, samples, logo and Start Free Trial signup are built in for the TIPPS sites only, the main site and the
  tipps tenant (`landing_texts::SITES`, by `$CFG->tenantslug`, which `config.php` sets); every other site starts with
  `_editor/model/tipps-defaults.php` (`landing_texts::defaults()`).
  Plans (TIPPS sites): three cards, the channel (course Feeds, else a plan without a course) and one plan each for the
  `practitioner` and `psychologist` roles (`landing_plans::pick()`); other sites, or without a plan for each role: all plans.
  Psychotherapy hub (TIPPS sites): the courses of the Psychologist level plus those a plan on sale gives the `psychologist`
  role in, with topics and lowest price (`landing_rolecourses.php`). The Guidelines page likewise shows the guidelines of the
  `practitioner` role's courses, unless the admin chooses another level for it than Level 2.
  `sitesettings.php` / `syncdesign` never copy it (`SITESETTINGS_OWN`): add new landing page settings to that list.
  Only `sitesettings.php export|import --withlanding --dir=<folder>` does, to give one site another's landing page
  (people matched by email, courses by short name; `landing.json` holds emails, so never in git).
- After any code change that bumps a plugin `version.php`, upgrade every site:
  `php tenants.php each admin/cli/upgrade.php --non-interactive`. Purge caches with
  `php tenants.php each admin/cli/purge_caches.php`.

## Custom plugins

These are the plugins that are not in Moodle's standard list. Run the check below to regenerate the list,
because it may change:

```
php -r '$s=json_decode(file_get_contents("lib/plugins.json"),true)["standard"];$c=json_decode(file_get_contents("lib/components.json"),true);foreach($c["plugintypes"] as $t=>$d)foreach(glob("$d/*",GLOB_ONLYDIR) as $p)if(is_file("$p/version.php")&&!in_array(basename($p),$s[$t]??[]))echo "$t $p\n";'
```

- **Subscriptions and payments.**
  - `local_lmssub` holds the subscription plans, access checks, attempts and checkout. It depends on
    `enrol_lmssub` and implements the `core_payment` service provider in `classes/payment/`. The role subscribers
    get come from the plan (`local_lmssub_plan.roleids`, comma separated, one or more set on the plan form) or, when
    empty, from its plan type (`local_lmssub/role_<type>`, Student by default); see
    `access_engine::roles_for_plan()`. A single course plan can be sold without a course (`SCOPE_NOCOURSE`, "Without a course"
    on the plan form): its subscribers are enrolled in nothing. `plan.php` (public) shows a plan's details and leads to `checkout.php`; the landing page's Choose plan and Enroll now
    buttons open it, and login is asked for at the checkout: visitors get Create account, which keeps the plan (`plan_details::wanted()`) up to
    the payment and offers only the roles it is for, with no role request. Buyers join with the role of their account (`account_role`: signup choice and
    roles held), and only that one of the plan's roles; without a match the plan and checkout pages show "Role mismatch" and the gateways refuse to start
    a payment (`service_provider::check_buyer()`, never when confirming one). Plans without a course or with only Feeds are for everyone. The course settings page
    lists the plans that open the course, with Edit and Add links (`hook_callbacks::course_form()`, capability `manageplans`). `sync_user()` keeps the `enrol_lmssub` role assignments in line with them.
  - The payment gateways `paygw_lmspay` and `paygw_razorpay` support UPI.
  - `report_orgreports` reports on organisation sales and payments and reads the lmssub payment data.
- **Google Calendar.** `local_gcal` handles the OAuth connection. `block_gcal_upcoming` depends on it
  (it was renamed so it can sit next to core `block_calendar_upcoming`).
- **Themes.**
  - `theme_eadtraining` is a standalone theme (`parents = []`, its own renderers). It is not a Boost
    child. Some of its hook callbacks (`db/hooks.php`) run whatever theme is active.
    Colour themes (`classes/local/palettes.php`): the admin picks the site's (`colortheme.php`, compiled into the CSS);
    users may pick their own from `palettes::USER_CHOICES` (all five colour themes: light pastels, no blue, green, brown or dark shades; removed themes map to one of them through `palettes::REPLACED`) in the Colour theme section of their profile page
    (`output/core_user/myprofile_renderer.php`, which also lays out the profile as a section menu and one panel;
    saved by `mycolortheme.php`, preference `theme_eadtraining_colortheme`, setting `usercolortheme`). Every palette is compiled as `html[data-colortheme="key"]` CSS variables in `_glass.scss`, and
    `hook_callbacks::before_html_attributes` sets the attribute. Colours used at compile time (`$primary` in SCSS)
    stay the site's.
    Edit profile / Add a new user (`user/edit.php`, `user/editadvanced.php`): `amd/src/profile_form.js` (called by
    `form_layout.js`) moves the field rows into sections by topic (Account, Personal details = core's General, Education
    and work, the Admin only category) and hides sections left empty. Lists of field names there; rich text editors
    are never moved (it breaks them), so the sections are built around Description and User notes.
    Teachers' Dashboard: anyone with a Teacher / Non-editing teacher role in a course they are actively enrolled in
    (`classes/local/teaching.php`) sees only the courses they teach. They get the teaching overview in
    `output/glass_dashboard`, announcements from those courses only, and the learner course blocks are hidden
    (`core_renderer::block()`, except while editing). Hidden, not removed: their JavaScript still runs and needs
    their elements.
    Help icon in the navbar (`templates/navbar.mustache`) opens `help.php`, which renders `docs/help/<guide>.md` (project
    root, outside the web root) for the user's role only (`classes/local/helpdocs.php`: admin / faculty / student),
    split into section cards (`templates/helpdocs.mustache`, own stylesheet `style/helpdocs.css`,
    loaded by help.php so it needs no theme cache purge).
    Appearance (taken over from theme_modernui, `classes/local/appearance.php`): the admin sets font, corner radius,
    shadows and dark mode on the Appearance settings tab (`settings/appearance.php`); each user picks mode
    (light/dark/auto), colour theme, text size, spacing, reduce motion and high contrast in the panel opened by the
    palette button in the navbar (`templates/appearance.mustache`, `amd/src/appearance.js`, preferences
    `theme_eadtraining_*`). All applied at run time as attributes on `<html>` (`data-bs-theme`, `data-ui-*`) and
    `:root` variables, styled in `scss/moodle/_appearance.scss`, so no cache purge is needed. The glass Dashboard
    also shows a time-of-day greeting, a "Continue where you left off" card and a one-time completion celebration.
    Updates on Home: one without its own picture gets an illustration drawn by `updatecover.php` (`classes/local/update_cover.php`).
    The star on a card (`classes/local/important.php`, `amd/src/important.js`, web service `theme_eadtraining_set_important`) keeps a
    copy of the card per user in the table `theme_eadtraining_important`, listed on `starred.php` (star icon in the navbar).
    New tenants get this theme (`DEFAULT_TENANT_THEME` in `tenants.php`).
  - `theme_eadflix` is a child of `theme_eadtraining`.
  - `theme_modernui` is kept only as a backup: its features were merged into `theme_eadtraining` and no site
    should use it. Do not develop it further.
- **Other plugins.** `mod_customcert` (third-party, kept up to date from upstream), `mod_scheduler`, `mod_zoom`,
  `mod_zoomlink`, `block_allcourses`, `filter_vdocipher`.
- **VdoCipher.** `filter_vdocipher` (third-party) turns `[vdo id="..."]` into the player. `tiny_vdocipher` (ours, in
  `public/lib/editor/tiny/plugins/vdocipher`) adds an editor button: the web service
  `tiny_vdocipher_get_upload_credentials` creates the video with the filter's API key (`classes/api.php`, tagged with
  the site host) and the browser posts the file straight to VdoCipher's upload link (`amd/src/ui.js`), then inserts
  the shortcode. In the editor, shortcodes show as non-editable video cards (`amd/src/placeholder.js`: converted on
  BeforeSetContent, back to the shortcode on GetContent; titles from `tiny_vdocipher_get_videos`), so saved content
  is always the plain shortcode. Local change to the filter: `_` allowed in shortcode attributes (`no_annotate`,
  `cc_language`); keep it when updating the filter from upstream. Capability `tiny/vdocipher:upload`. `report_orgreports` reads video sizes and bandwidth from the API.
- **Gumlet (second video provider).** `filter_gumlet/provider` (`vdocipher` by default, or `gumlet`), a per-site setting on
  the filter's settings page, decides which editor button teachers get (`tiny_vdocipher` or `tiny_gumlet`, checked in
  their `plugininfo::is_enabled()`). Both filters always work, so videos already in courses keep playing.
  `filter_gumlet` (ours) turns `[gumlet id="..."]` into a signed player; all API calls, credentials and signing are in
  `classes/api.php`. Every lookup is checked against the configured workspace ID. Credentials are encrypted settings, or
  come from `$gumlettenants` / `$gumletaccount` in `config-local.php` (set as `$CFG->filter_gumlet_shared` by `config.php`)
  for tenants on a shared account. `tiny_gumlet` is modelled on `tiny_vdocipher`; the browser PUTs the file to a signed
  link. The super admin sets a tenant's provider and keys in `public/tenantmanager.php` (asked once a
  tenant is created, and the Edit video settings button): `tenants.php create --videofile` / `setvideo` move them to `<dataroot>/.video.json` and run
  `videofilters.php`; `config.php` then forces `filter_gumlet/provider` and `filter_vdocipher/csk` and sets
  `$CFG->filter_gumlet_shared`, so the tenant's admin cannot see or change them. No tables: the shortcode is the only link to a course. `report_orgreports` covers VdoCipher only.
- **Signup roles.** `local_rolerequest` adds the "I am signing up as" profile field (Student / Practitioner / Psychologist /
  Faculty / Admin / Other; `manager::CHOICES`, Student and Other only kept on the profile, Other counts as Student) to the
  signup form. Practitioner, Psychologist and Faculty create a pending Faculty request, Admin an Admin one (observer on `user_created`, self-signups only); site
  admins approve it on Users > Accounts > Role requests, which assigns the role mapped in its settings (defaults:
  Course creator, Manager) in the system context. Nothing is granted at signup.
  Site staff (`classes/staff_enrolment.php`): site admins and users with a Manager role on the site are enrolled
  (manual, course Manager role) in every course: on course creation, on getting the site Manager role, by the 2026122200
  upgrade and by `public/local/rolerequest/cli/enrolstaff.php`. Nobody is unenrolled.
  Page access by role (`pageaccess.php`, `classes/page_access.php`; Users > Accounts, admins and Managers): which of Home,
  Dashboard, My courses, Subscription plans, My subscriptions and the pages added there by address each role of the site
  sees, before and after joining a course. Switches save through `local_rolerequest_save_page_access`; a role never set sees all.
  Main site only (`page_access::available()`): tenants have no such page and show everything.
  `hook_callbacks::after_config` switches core's `enablemyhome` / `enabledashboard` / `enablemycourses` off for the request, so
  core hides and forwards those pages; the subscription pages forward there too.
- **Home: three separate kinds of news.** `theme_eadtraining\local\home_feed` shows them as tabs. *Featured Feed* (`local_editorial`, called the editorial feed in the code):
  news of the field (blog, video, picture, link, case study, text; shown like social media posts, two or three side by side, with the video, picture or link in the feed itself: `post::media()`, templates `local_editorial/social` (a form per type), `pack`, `home_post`), written by site administrators and the people they pick on Appearance > Who can write in the Featured Feed
  (`writers.php`, config `local_editorial/writers`, `post::can_write()`; they change only their own posts, `post::can_edit()`)
  and people with the system role Feed editor (`feededitor`, `editor_role.php`, made on install/upgrade, assignable by administrators only; every post,
  `post::can_edit_all()`; it has no capabilities and does not count as an account role or for page access), read by
  everyone, visitors too (landing page: `landing_updates.php`; `/local/editorial/index.php`), until a subscription plan includes
  the feed (tick box on the plan form, `local_lmssub_plan.feed`): from then only by live subscribers of such a plan, administrators
  and writers. `post::can_read()` is the one check for it (`access_engine::feed_sold()` / `has_feed()`; `published()`, `count()`, `get()`
  give nothing without it, `require_read()` stops the pages, Home asks `home_feed::reads_feed()`). `seedplans.php` ticks it for the Channel subscription and
  seeds Plan A, Plan C and test users: every combination for PG, Practitioner and Psychologist, the channel only for Students, an admin, a Manager and a
  Feed editor; `seedplans.php --check` tests the matrix, `feedflowtest.php` the way from payment to reading and writing, `plans.bat` is a menu for them. *Course updates*
  (`block_courseupdates`, course announcements): only the user's own courses. *System updates*: the site announcements forum;
  only administrators post (`system_updates::restrict_posting()` takes `mod/forum:addnews` from every role there), everyone
  logged in reads them, in a course or not, except people whose only course is Feeds (`system_updates::can_see()`, enforced on the forum's pages and files in its
  `hook_callbacks`). The same rule hides course updates too, wherever they show (`home_feed::sees_updates()`: Home tabs, Dashboard
  cards, starred updates; the two blocks and their `all.php`). `sortupdates.php` moves old site articles to the feed, `seedfeed.php` adds samples.
  Apart from that, `seedfeedscourse.php` makes the course Feeds (10 feeds, changed by administrators only), sold by the monthly
  plan "Channel subscription", and subscribes the site's student-only users to it. Its posts are not in the editorial feed.
  Feeds (found by its ID number `feeds-course`) does not count as a course: someone only in Feeds (`system_updates::only_feeds()`) has no
  course or system updates, and no Dashboard or My courses (`page_access::pages_for_user()`, tenants too).
- **Dashboard.** `block_course_announcements` collects the announcements (news forum posts) of the courses the session
  user is enrolled in (all courses for site admins), in `classes/local/announcements.php`. The AJAX web service
  `block_course_announcements_get_announcements` serves them, and `output/widget` + `amd/src/announcements.js` show them.
  `all.php` is the "View all" page. `theme_eadtraining` embeds the widget in its glass Dashboard overview
  (`output/glass_dashboard.php`) when the plugin is installed; other themes can add it as a block. It also lists the
  site announcements (front page news forum, "Site" badge), flags unread ones from forum read tracking
  (`forum_read`, two fixed queries per page) and highlights pinned ones. For every learner (not the teacher
  view) it is a full-width card before the Activity tracker and all statistics (`annfirst`): the first card for
  students, right after the greeting card for faculty and admins, whatever the role or installed plugins.
- **Activity tracker.** `block_activitytracker` shows the session user's stats, in tabs by role (`classes/local/tracker.php`,
  scopes in `scope.php`): My activity (`learner.php`: continue, recently accessed, time this week, completions,
  streaks, Mon–Sun chart, top courses, monthly recap modal) in their enrolled courses; My students (`teacher.php`,
  counts only) in courses they teach (Teacher-archetype role + active enrolment + `:viewstudents`); Overview
  (`overview.php`) where they have `:viewoverview` (Managers). Time spent is estimated from `logstore_standard_log`
  (`sessions.php`: new session after 30 minutes idle, +1 minute for a session's last entry). Data comes from the
  web service `block_activitytracker_get_stats` (application cache `stats`, 5 min TTL) and is rendered by
  `amd/src/tracker.js` (charts through core Chart API in JS). On a course page it covers that course only. Colours
  follow the theme (`--g-*` / `--bs-*` variables, no settings). `theme_eadtraining` embeds it on the glass Dashboard
  in place of its own "Continue where you left off" card, so it need not be added there as a block. Students (no
  `moodle/course:create`) see only the tracker and the feeds there. On the Dashboard the tracker has no My students
  tab: "Courses you teach" shows each course's student figures (`teacher::for_courses()`) and what the teacher last
  viewed in it (`lastviewed.php`: section + activity, linked). My students stays on course pages.

Follow standard Moodle plugin conventions:
- `version.php`: bump it on every DB or capability change.
- `db/install.xml` and `db/upgrade.php` for the database schema.
- `db/access.php` for capabilities.
- `lang/en/` for strings.
- `classes/` for autoloaded namespaced classes.
- `amd/src` for JS, built into `amd/build`.

## Sample content scripts

`samples/` holds one-off CLI scripts that build demo courses (psychiatry and health/stress content). They
`require` a hardcoded config path (`C:/xampp/htdocs/tipps_excel_lms/config.php`). Pass
`--config=<path to this repo's config.php>` (and set `TENANT` to target a tenant). Use `--replace` to recreate
an existing course.

## Commands

The PHP binary depends on the machine. `TENANTS.md` uses `D:\xampp-8.5\php\php.exe` on one dev machine, and on
this one it is XAMPP's PHP.

- JS/CSS build (Node version in `.nvmrc`; run `npm install` first):
  - `npx grunt` builds everything.
  - `npx grunt amd --root=public/local/lmssub` builds one plugin's AMD modules.
  - `npx grunt scss` builds the SCSS.
- Jest: `npm test`, or `npx jest <path>` to run a single test file.
- PHPUnit (needs `composer install` and the `$CFG->phpunit_*` settings in `config-local.php`):
  - `php public/admin/tool/phpunit/cli/init.php` sets up the test environment.
  - `vendor/bin/phpunit --filter <test_name> public/<plugin>/tests/<file>_test.php` runs a single test.
- Code style: `vendor/bin/phpcs --standard=moodle <path>` (config in `phpcs.xml.dist`). ESLint and stylelint
  run through Grunt.
