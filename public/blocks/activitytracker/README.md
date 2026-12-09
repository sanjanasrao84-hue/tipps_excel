# Activity tracker (block_activitytracker)

Shows each user's learning activity in the courses they are enrolled in, with extra tabs by role:

| Tab | Who | Covers |
|---|---|---|
| My activity | anyone with an active enrolment | continue where you left off, recently accessed, time spent this week, activities completed, current and best streak, Mon–Sun chart, top courses, monthly recap |
| My students (course pages) | Teacher-archetype roles (Teacher, Non-editing teacher, Practitioner, Psychologist, Psychiatrist) in courses they teach | students, active this week, inactive 7+ days, completions this week, course completions (counts only) |
| Overview | `block/activitytracker:viewoverview` (Manager; site admins) | active users this week and today, enrolled users, completions, active users per day, most active courses |

On theme_eadtraining's Dashboard, the student figures and what the teacher last viewed (section and content, linked) show under each course in "Courses you teach" instead of a My students tab; students see only the tracker and the feeds.

On a course page the block covers that course only. There, the top list ranks the course's activities instead of courses.

## Install

1. The plugin lives in `public/blocks/activitytracker` (Moodle 5.x layout).
2. Upgrade every site: `php tenants.php each admin/cli/upgrade.php --non-interactive`.
3. **theme_eadtraining**: nothing more. The glass Dashboard embeds the tracker in place of its own "Continue where you left off" card. Do not add the block to the Dashboard as well, or it will show twice.
4. **Other themes, and course pages**: turn editing on, then Add a block > Activity tracker. To add it to every user's Dashboard, go to Site administration > Appearance > Default Dashboard page, add it there, then click Reset Dashboard for all users.

## How the figures are computed

- **Time spent**: the user's `logstore_standard_log` entries in their courses, grouped into sessions. A new session starts after 30 minutes without activity. Within a session, the time up to the next entry counts toward the entry before it. The last entry of a session counts one minute. The figures are estimates (`classes/local/sessions.php`).
- **Streak**: consecutive days with at least one log entry in the user's courses, in the user's timezone. Today counts as soon as there is activity. Without activity today yet, the streak still runs up to yesterday. The best streak looks back about 400 days.
- **Completed activities**: `course_modules_completion` with the state complete or complete-pass. **Course progress**: the completion API (`core_completion\progress`).
- Actions done while logged in as another user are not counted.
- Results are cached for 5 minutes per user, course and language (cache `block_activitytracker/stats`).

## Extending

To add a stat:

1. Compute it in the view's class under `classes/local/`: `learner.php`, `teacher.php` or `overview.php`. Use the DB API with placeholders. `scope::course_condition()` builds the course filter, and `period` gives the user's today, week and month boundaries.
2. Add it to that class's `export()`.
3. Declare it in `classes/external/get_stats.php` (`*_structure()`). The web service validates its response against this structure.
4. Show it in the view's template (`templates/learner.mustache`, `teacher.mustache` or `overview.mustache`), and add its strings to `lang/en/block_activitytracker.php`.
5. If you change `amd/src/tracker.js`, rebuild it: `npx grunt amd --root=public/blocks/activitytracker` (Node 22).

To add a new tab, add its key to `tracker::VIEWS`, build its data in `tracker::build()`, and add a panel to `templates/content.mustache` and a `tab_<key>` string.

A chart is a `core\chart_*` object sent as JSON. Put it in a `<div data-region="bat-chart" data-chart="<key>">`, and return it from `chartJson()` in `tracker.js`. The JS colours it with the theme's accent colour and draws it when its tab is first shown.
