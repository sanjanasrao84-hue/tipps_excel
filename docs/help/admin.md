# Admin guide

For site administrators: accounts and role requests, subscription plans, payments, reports, the theme and the
integrations (Google Calendar, Zoom, VdoCipher).

1. [First steps on a new site](#1-first-steps-on-a-new-site)
2. [Users and role requests](#2-users-and-role-requests)
3. [Organisations and courses](#3-organisations-and-courses)
4. [Payments: accounts and gateways](#4-payments-accounts-and-gateways)
5. [Subscription plans](#5-subscription-plans)
6. [Subscribers](#6-subscribers)
7. [Payment attempts and UPI approvals](#7-payment-attempts-and-upi-approvals)
8. [Access checks and overrides](#8-access-checks-and-overrides)
9. [Organisation and Payment Reports](#9-organisation-and-payment-reports)
10. [Look and feel: theme](#10-look-and-feel-theme)
11. [Dashboard and blocks](#11-dashboard-and-blocks)
12. [Google Calendar](#12-google-calendar)
13. [Zoom, VdoCipher and certificates](#13-zoom-vdocipher-and-certificates)
14. [Routine checks](#14-routine-checks)
15. [Questions and problems](#15-questions-and-problems)

---

## 1. First steps on a new site

Work through these once, in this order:

1. **Site administration → General → Site home settings**: site full and short name.
2. **Site administration → Appearance → Themes → Ead Training - Colour theme**: pick the site colours (see *Look and feel: theme*).
3. **Site administration → Appearance → Themes → Ead Training - Advanced settings**: logo, favicon, footer text,
   login page (see *Look and feel: theme*).
4. **Site administration → Plugins → Local plugins → Role request settings**: which role approved Faculty and
   Admin signups get (see *Users and role requests*).
5. Create the **organisations** as top-level course categories, and the courses in them (see *Organisations and courses*).
6. **Payments**: create a payment account and turn on a gateway (see *Payments: accounts and gateways*).
7. **Site administration → Subscriptions**: settings, then the plans (see *Subscription plans*).
8. Optional integrations: Google Calendar, Zoom and VdoCipher (see *Google Calendar* and *Zoom, VdoCipher and certificates*).
9. **Site administration → Notifications** and **Server → Environment**: fix any warnings.

## 2. Users and role requests

### Self-signup and "I am signing up as"

People who create their own account choose **I am signing up as**: Student, Practitioner, Psychologist,
Faculty, Admin or Other.

- **Student** or **Other**: a normal account, nothing to approve.
- **Practitioner**, **Psychologist**, **Faculty** or **Admin** (the first two are faculty): the account starts as a student account and a **role request** is created. Admins get
  a notification **Role request: {name} wants the {role} role**. Nothing extra is granted until you approve.

The field is locked: users can't change it later. Accounts you create yourself or upload by CSV never create
requests.

### Approve or reject requests

**Site administration → Users → Accounts → Role requests (n)** (n = pending requests).

- The list shows user, email, requested role, date and status. **Email not confirmed** marks users who haven't
  confirmed their email yet: check those carefully.
- **Approve** gives the mapped role in the whole site and emails the user **Your {role} account has been approved**.
- **Reject** leaves a normal student account and emails the user.

### Which role is granted

**Site administration → Plugins → Local plugins → Role request settings**:

| Setting | Default | Effect |
|---|---|---|
| **Role for approved Faculty requests** | Course creator | Can create courses and becomes Teacher in them. |
| **Role for approved Admin requests** | Manager | Manages the whole site (users, courses, plans, reports). |

Only site administrators can open the requests page. To make someone a full site administrator, use
**Site administration → Users → Permissions → Site administrators**.

### Other user tasks

- Add users: **Users → Accounts → Add a new user** or **Upload users** (CSV).
- Make someone a teacher in one course: in the course, **Participants → Enrol users**, role **Teacher**.

## 3. Organisations and courses

An **organisation** in the reports is a **top-level course category**. Courses in its subcategories belong to it.

- Create or rename organisations: **Site administration → Courses → Manage courses and categories**. The
  category name is the organisation name shown in the reports.
- Give someone the reports of one organisation: assign them the **Manager** role in that category
  (**Assign roles** on the category).
- Each course has the custom field **Excluded from full subscription** (category **Subscriptions**). Tick it to
  keep a course out of every Full access plan.

## 4. Payments: accounts and gateways

Payments use Moodle's payment system.

1. **Site administration → General → Payments → Payment accounts → Create payment account**. Give it a name.
2. On the account, open the gateway and enable it:

**Razorpay**

| Field | Notes |
|---|---|
| **Brand name** | Shown to the learner when paying. |
| **Client ID**, **Secret** | From the Razorpay dashboard. |
| **Environment** | **Live**, **Sandbox**, or **Demo (simulated payments, no Razorpay)** for testing. |
| **Payment methods** | UPI, UPI QR code, Cards, Netbanking, Wallets, EMI, Cardless EMI, Pay Later. |
| **Your UPI ID**, **Name on the UPI ID** | For UPI / QR payments straight to your own UPI ID (needs manual approval, see *Payment attempts and UPI approvals*). |

**Online payment** (lmspay, shown as **Online payment (UPI / Card / Netbanking)**)

| Field | Notes |
|---|---|
| **Take payments with** | **Razorpay**, or **Model (no money is collected)** for testing. |
| **Razorpay Key ID**, **Razorpay Key Secret** | `rzp_test_...` for test, `rzp_live_...` for live. |
| **Name shown at checkout**, **Payment methods**, **Your UPI ID** | As above. |

Razorpay site-wide settings (**Site administration → Plugins → Payment gateways → Razorpay**), heading
**Subscription expiry**: **Send expiry messages**, **Warn days before expiry** (default 7,3,1), **Show expiry
banner**. These are for courses sold with core *Enrolment on payment*.

Test with Sandbox / Demo / Model first, then switch to Live.

## 5. Subscription plans

Everything is under **Site administration → Subscriptions**. Managers can use these pages too.

### Settings

| Setting | Notes |
|---|---|
| **Enable course subscriptions (Type 1)** | Single course and bundle plans. |
| **Enable full-LMS subscriptions (Type 2)** | Full access plans. |
| **Bundle discount (%)** | 0–90. |
| **Payment account** | **Automatic** uses the only enabled account; otherwise pick one. It must have Razorpay enabled. |
| **Roles for subscribers** | The default course role for each plan type (Student). Changing it moves existing subscribers on the next cron run. |

The **Subscription plans** menu item is shown to logged-in users as long as at least one plan type is enabled.

### Plans of one course

Open the course's **Settings** and go to **Subscription plans**. It lists every plan that opens the course, with its prices and
status. **Edit plan** changes a plan and **Add a plan for this course** makes a new one; both bring you back to the course.
Save your changes to the course first. A plan that also opens other courses says so: a change applies to all of them. Only
people who manage plans (administrators and Managers) see this section. **Excluded from full subscription** is in it too.

### Create a plan

**Plans → Add plan**:

1. **General**
   - **Plan name**, **Description**.
   - **Plan type**: Single course, Bundle of courses, or Full access (all courses). It can't be changed later.
   - **Roles for subscribers**: leave empty for the plan type's default (Student). Choosing a teaching role lets
     subscribers see other learners or edit the course: only do that on purpose.
   - **Available for purchase**.
   - **Includes the Featured Feed**: tick it to sell the Featured Feed with this plan. It can be a plan of its own
     (Single course, **Without a course**) or a plan with courses. See *Featured Feed and system updates* for who reads
     the feed then.
2. **What the plan covers**
   - Single course: exactly one course. Bundle: two or more courses.
   - Full access: **Categories included** (empty = all), **Include subcategories**, **Categories excluded**,
     **Courses excluded**. New courses in the included categories are covered automatically.
3. **Prices**: one row per **Duration option**: Monthly, Quarterly, Half-yearly, Yearly or Custom (number of
   days), with **Price (₹)**. **Add more duration options** for more rows.
4. **Policies**: **Device limit**, **Grace period (days)** (access continues for these days after expiry),
   **Allow auto-renew** (recorded only for now; device limit is not enforced yet either).
5. Save. **Preview courses covered** shows which courses the plan opens.

### Manage plans

The **Plans** table shows type, roles, prices, courses covered, active subscribers and status; a **Featured Feed** badge
marks the plans that include the feed. Actions: **Edit**,
**Preview courses covered**, **Subscribers**, **Activate / Deactivate**. A deactivated plan can't be bought or
renewed, but existing subscribers keep access until their end date.

## 6. Subscribers

**Site administration → Subscriptions → Subscribers**:

- Filter by status, plan, name or email.
- Columns: user, plan, access level, status, start, end, **Source** (Payment / Granted by admin).
- Actions:
  - **History**: what happened to the subscription.
  - **Extend**: add days.
  - **Cancel**: the user keeps access until the end date, then it stops.
  - **Revoke**: access stops immediately. This can't be undone.
- **Attempted payments**: users who clicked **Proceed to payment** but didn't finish. Good for follow-up calls.

**Grant subscription** gives a plan without payment (scholarships, staff, offline payments): choose the **User**,
**Plan**, a **Reason** (required) and the duration. If the user already has the plan, the days are added on top.

Statuses: Active, Grace period, Pending payment, Cancelled, Expired, Revoked. Expiry and grace periods are
processed by scheduled tasks, so cron must run.

## 7. Payment attempts and UPI approvals

**Payment attempts** (**Site administration → Subscriptions**, also linked in each course): every checkout that was
started, with its status: **Started, not paid**, **Paid**, **UPI payment to review**, **Paid (UPI approved)**,
**UPI payment rejected**.

- **Mark as subscriber**: gives the plan without recording a payment (for example when the user paid you another
  way).

**Approving UPI payments to your own UPI ID.** When a learner pays to your UPI ID and enters the UTR number, the
payment waits for you:

- Razorpay: **Site administration → Plugins → Payment gateways → UPI payments**.
- Online payment (lmspay): **Site administration → Plugins → Payment gateways → UPI payments to verify**.

For each payment, check the amount and the 12-digit UTR in your bank or UPI app, then:

- **Approve**: the subscription starts and the learner is notified.
- **Reject**: enter a **Reason (shown to the learner)**.

Check this page every day: learners have no access until you approve.

## 8. Access checks and overrides

- **Access checker**: pick users and courses to see **Has access** / **No access** and **Why**. Use it when a
  learner says a course is locked.
- **Access overrides**: for users or cohorts and courses, **Always allow** or **Always block**, with a reason.
  **Always block** wins over any subscription. Remove with **Delete selected**.

## 9. Organisation and Payment Reports

**Site administration → Reports → Organisation Reports** and **Payment Reports**.

| Who | Sees |
|---|---|
| Site admin / Manager (site) | **All organisations** and each organisation, including Sales and Payment Reports. |
| Manager of one organisation (category) | That organisation, with Sales and Payment Reports. |
| Teacher / Non-editing teacher | Only the courses they teach, no Sales. Only Teachers can export. |

**Organisation Reports** sections: **Overview**, **Sales**, **Bandwidth & Usage** (VdoCipher; bandwidth only for
All organisations), **School Activity**. Date ranges: Today, Last 7 Days, Last 30 Days, This Month, Last Month,
This Year, Custom Range. **Export**: CSV or PDF.

**Payment Reports**: every payment, with filters for status, payment method, course, subscription plan and
transaction ID.

## 10. Look and feel: theme

**Site colours**: **Site administration → Appearance → Themes → Ead Training - Colour theme**. Choose one of 14
colour themes (Clinical Teal is recommended for learning). The one in use is marked **In use**. Applying it also
sets the primary colour and clears the theme caches.

**Users' own colours**: **Let users choose their colour theme** (General settings tab, on by default) lets users
pick one of five themes in the **Colour theme** section of their profile.

**Ead Training - Advanced settings** (tabs):

| Tab | Main settings |
|---|---|
| **General settings** | Primary and secondary colour, **Navbar layout**, menu colour, sticky menu, logo, **Favicon**, background image. |
| **User Profile** | Default course background image. |
| **Accessibility** | Accessibility tools, VLibras. |
| **Course** | Course summary banner, auto-enter SCORM. |
| **Breadcrumb** | Show/hide breadcrumb parts. |
| **Footer Settings** | Footer colour, footer blocks, **Footer text** (organisation name, copyright, links). |
| **Login Settings** | **Login canvas theme**, login background image, login logo. |
| **Advanced settings** | Extra SCSS (for developers). |

**Landing page**: set **Login canvas theme** to **Glass landing page (site colour theme)**. The login page becomes
a landing page with **Get started**, **Log in** and **Create new account**; the login and signup forms open in a
window.

On the main site and the TIPPS tenant, the plans section shows three plans: the channel subscription, one plan for
Practitioners and one for Psychologists. The site picks, for each role, the plan that gives the fewest other roles; the oldest
one when several are alike. To show another plan, untick **Available for purchase** on the one shown. When one of the two roles has no plan,
all plans show. The **Subscription plans** page always lists them all.

The **Updates** menu link opens a page with the newest posts of the Featured Feed (up to 60). Course and system updates are
not on the public page. The
**Guidelines** link opens the guidelines page, which says **Coming Soon** while no guideline is shown.

### Featured Feed and system updates

**Home** shows three kinds of news, each on its own tab:

| Tab | What it is for | Who writes it | Who sees it |
|---|---|---|---|
| **Featured Feed** | Trends, blogs, videos, pictures, links, case studies, short texts | Site administrators, feed editors, and the people they allow | Everyone, visitors too. Once a plan has **Includes the Featured Feed** ticked: only subscribers of such a plan, administrators and the feed's writers |
| **Course updates** | News of a course | Faculty, on the course page | People in that course |
| **System updates** | Maintenance, new features, site notices | Site administrators | Everyone who is logged in |

To post news:

1. On **Home**, open **Featured Feed** and click **Write a feed**.
2. Choose the **Type** and enter a **Title**. A video or link also needs its **Web address**; a **Picture** post needs
   its picture and no text. Videos from YouTube, Vimeo or a video file play right in the feed.
3. Write the text. **Short text**, **Picture** and **Topics** are optional.
4. For a case study, tick **Patient privacy** once nobody can be recognised in it.
5. Choose **Published** or **Draft**, and click **Save changes**. A later **Show from** time schedules the post.

To change or delete posts: **Site administration → Appearance → Featured Feed**.

To let someone else write: **Site administration → Appearance → Who can write in the Featured Feed**. Choose a role, tick the
people of that role and save. They get the **Write a feed** button on Home and can change or delete only their own posts. To take
the permission away, click **Remove permission** next to their status, or untick them and save; **Everyone who can write now** in the same menu lists them all. Only site administrators can do this.

To let someone look after the whole feed, give them the role **Feed editor**: **Site administration → Users → Permissions → Assign
system roles → Feed editor**, then add the person. Feed editors write posts and change or delete every post, also those of others.
They cannot choose who writes or post system updates. Only site administrators can give this role; it is an addition, so a
student who gets it stays a student.

To post a system update: on **Home**, open **System updates** and click **Write a system update**. Enter the title and
the text, add a picture or topics if you like, and click **Publish**. Tabs above the form switch between a feed post and a system
update.

People whose only course is Feeds do not get the **Course updates** and **System updates** tabs, the announcements and updates cards
on the Dashboard, or the updates they starred earlier. They come back once the person is enrolled in another course.

With **Includes the Featured Feed** ticked on the Channel subscription only, and the plans adding up:

| Active plans | Featured Feed | Course updates | System updates |
|---|---|---|---|
| Channel subscription | Yes | No | No |
| A plan with courses | No | Yes, of its courses | Yes |
| Both | Yes | Yes, of its courses | Yes |

The **Feeds** course (Channel subscription) does not count as a course here. Someone who is only in Feeds gets **Home** with the
**Featured Feed**, and no **Dashboard** or **My courses**. **Subscription plans** and **My subscriptions** stay, so they can renew.

Also under Themes: **Theme Settings Center**, **Homepage sections** (banners on the home page) and
**Accessibility reports**.

After changing theme settings, if the change doesn't show: **Site administration → Development → Purge caches**.

## 11. Dashboard and blocks

- Every user sees the glass **Dashboard** (learning overview, progress, recent activity, announcements).
- Teachers automatically get the **Teachers' Dashboard** (their courses, students, links to participants and
  grades); the learner blocks are hidden for them.
- Blocks you can add (Dashboard, site home, course pages): **Course announcements**, **All courses**,
  **Upcoming events (Google Calendar)**, **Calendar (Google Calendar)** (Dashboard only).
- To set the default Dashboard for everyone: **Site administration → Appearance → Default Dashboard page**, then
  **Reset Dashboard for all users**.

## 12. Google Calendar

Lets users copy their academic dates (classes, deadlines, quizzes, course and organisation events) into a separate
calendar in their Google account.

**Setup** (**Site administration → Plugins → Local plugins → Google Calendar**, the steps are also on that page):

1. In Google Cloud Console, enable the **Google Calendar API** and create an **OAuth client ID** of type **Web
   application**, with the redirect URI shown on the settings page.
2. Create a Google service in **Site administration → Server → OAuth 2 services** with that client ID and secret.
3. Choose it in **OAuth 2 service**.

Other settings: **Calendar name** (default "{site short name} – Academic"), **Show users' own Google events**,
**Primary calendar** (use this calendar page instead of Moodle's), **Days back** (7), **Days ahead** (180).

Sync runs every 15 minutes and straight away when events or enrolments change. Organisation events: create them in
the calendar as category events. Managers can view the sync log.

## 13. Zoom, VdoCipher and certificates

- **Zoom meeting link**: needs no setup; teachers paste their own invite link.
- **Zoom meeting**: enter **Zoom account ID**, **Zoom client ID** and **Zoom client secret** (from a Zoom
  Server-to-Server OAuth app) in **Site administration → Plugins → Activity modules → Zoom meeting**.
- **VdoCipher**: **Site administration → Plugins → Filters → VdoCipher**: **API Secret Key** (64 characters),
  default size, player version and ID, watermark. Then turn the filter **On** in **Manage filters**. Teachers
  insert videos with `[vdo id="..."]`, or upload them with the **VdoCipher video** editor button (capability
  **tiny/vdocipher:upload**, given to Managers and Teachers). Uploads use the filter's API key and are tagged with
  the site's host name; a target folder and an extra tag can be set in **Site administration → Plugins → Text
  editors → TinyMCE editor → VdoCipher video upload**.
- **Video provider (VdoCipher or Gumlet)**: if the super admin set it up in the tenant manager, these settings are locked here and
  there is nothing to do. Otherwise: **Site administration → Plugins → Filters → Video hosting (Gumlet)**.
  **Video provider** decides which one teachers add new videos with; VdoCipher is the default. Videos already in
  courses keep playing with the provider they were added with, so keep its keys saved.
- **Gumlet**: on the same page choose **Gumlet** and save, then enter the **API key**, the **Workspace ID** and the
  **Signed URL secret** (switch **Signed URL** on in the Gumlet workspace's video protection settings). The top of the
  page shows whether the connection works. Use a separate workspace for each site: teachers see every video in it.
  **Watermark** shows the student's details over the video; **Organisation ID** and **DRM signing secret** are only
  for DRM protected videos. If the page says the account was set up by the server administrator, there are no keys to
  enter. Teachers need the capability **tiny/gumlet:upload**, given to Managers and Teachers.
- **Custom certificate**: teachers add and design certificates in their courses; anyone can check one on the
  **Verify certificate** page.

## 14. Routine checks

| How often | What |
|---|---|
| Daily | **UPI payments** to approve; **Role requests** to approve. |
| Weekly | **Attempted payments** (follow up), **Subscribers** in Grace period, **Payment Reports**. |
| After every update | **Site administration → Notifications** (runs the upgrade), then purge caches. |
| Always | Cron must run every minute: subscriptions expire, Google Calendar syncs and emails are sent by it. |

## 15. Questions and problems

| Problem | What to do |
|---|---|
| A learner paid but has no access | Check **UPI payments** (approve), then **Payment attempts**; use **Access checker** for the reason. |
| **Subscription plans** missing from the menu | Turn on at least one plan type in **Subscriptions → Settings**. |
| Checkout shows no payment method | No enabled payment account/gateway, or **Payment account** in Subscriptions settings points to the wrong one. |
| Faculty can't create courses | Their request is not approved, or **Role for approved Faculty requests** is empty. |
| Organisation name is wrong in reports | Rename the top-level course category. |
| Google Calendar says **not configured** | Finish the OAuth setup (see *Google Calendar*). |
| Subscriptions don't expire / no emails | Cron is not running. |
| Theme change not visible | Purge caches. |
