# SettleJe – Phase 1: Login & Sign Up Module

Student Runner and Essential Item Delivery Management System (UUM).
Phase 1 covers: Login, Customer Registration, Runner Registration, Forgot Password interface, session authentication, role-based access control and logout. Dashboards are placeholders only.

**Stack:** PHP 8+ (PDO) · MySQL (XAMPP) · HTML/CSS/JS (no external CDN needed) · existing `settleje_db` database.

---

## 1. Authentication-related database structure (existing schema, unchanged)

| Role | Table | ID | Login columns | Status column |
|---|---|---|---|---|
| Admin | `admins` | `admin_id` | `email` (UNIQUE), `password_hash` | `account_status` ENUM(Active, Inactive), default Active |
| Customer | `customers` | `customer_id` | `email` (UNIQUE), `password_hash` | `account_status`, default Active |
| Runner | `runners` | `runner_id` | `email` (UNIQUE), `password_hash` | `account_status` default Active; `availability` default Offline |

Registration inserts only these existing columns:
- customers: `name, student_id, email, phone_number, password_hash, gender` (gender optional/NULL)
- runners: `name, student_id, email, phone_number, password_hash`
- `account_status`, `availability`, `created_at`, `updated_at` use database defaults (new runners are Offline; no subscription records are created).

**Limitations / inconsistencies found**
1. No password-reset token/expiry storage exists, so real "Forgot Password" cannot be implemented without a schema change (see section 6).
2. The seeded admin has a placeholder hash that can never log in (section 4).
3. Email uniqueness is per table, so one email may exist in two roles. Login therefore uses the selected role to choose the table.
4. The default `account_status` is Active, so new customers/runners can log in immediately (no admin approval step exists in the schema).

**Authentication flow:** selected role → whitelisted table → `SELECT ... WHERE email = ?` (prepared statement) → `password_verify()` → `account_status = 'Active'` → `session_regenerate_id()` → session stores `id, name, email, role` → redirect to the role dashboard.

---

## 2. Project structure

```
settleje/
├── config/        app.php (BASE_URL), database.php (PDO), .htaccess (deny web access)
├── includes/      session.php, auth.php, role_check.php, validation.php,
│                  header.php, footer.php, auth_brand.php,
│                  register_page.php, dashboard_placeholder.php
├── assets/        css/style.css, js/script.js, images/settleje-logo.svg
├── auth/          login.php, customer_register.php, runner_register.php,
│                  forgot_password.php, logout.php
├── admin/dashboard.php      customer/dashboard.php      runner/dashboard.php
├── tools/generate_hash.php  (CLI only – admin password hash generator)
├── index.php
└── README.md
```

---

## 3. XAMPP installation

1. Open XAMPP Control Panel → **Start Apache** and **Start MySQL**.
2. Open `http://localhost/phpmyadmin` → **Import** → choose `settleje_database.sql` → **Go**.
   The SQL file **already contains** `CREATE DATABASE settleje_db`, all 11 tables and seed data (admin + delivery fees), so you do not need to create the database first. Do not edit the SQL file.
3. Copy the `settleje` folder into `C:\xampp\htdocs\` (so `index.php` is at `C:\xampp\htdocs\settleje\index.php`).
4. Check `config/database.php` (defaults: host `localhost`, DB `settleje_db`, user `root`, empty password). If your folder is not named `settleje`, change `BASE_URL` in `config/app.php`.
5. Set the admin password (section 4).
6. Open `http://localhost/settleje/`.
7. Sign up a customer at `/settleje/auth/customer_register.php` and a runner at `/settleje/auth/runner_register.php`.
8. Log in with each role (admin, customer, runner) and confirm each reaches its own dashboard.

For HTTPS hosting set `APP_ENV` to `production`; the session cookie automatically becomes `Secure` when HTTPS is detected.

---

## 4. Initial Admin account

The seeded admin (`admin_id = 1`, email `admin@settleje.example`) has `password_hash = 'REPLACE_WITH_PHP_PASSWORD_HASH_OUTPUT'`. That is not a valid hash, so `password_verify()` always fails. This is intentional: there is no default password, and nothing is hard-coded in PHP.

**Generate a hash**
```
C:\xampp\php\php.exe C:\xampp\htdocs\settleje\tools\generate_hash.php
```
Type your password when prompted; the tool prints the hash and a ready-made `UPDATE` statement.

**Update the record in phpMyAdmin**
1. Open `settleje_db` → `admins` → **Browse** → **Edit** on row 1 (or run the `UPDATE` in the **SQL** tab).
2. Paste the hash (starts with `$2y$`) into `password_hash` → **Go**.
3. Log in with role **Admin**, email `admin@settleje.example` (change the email in the same row if you wish) and your password.

---

## 5. Security implemented

- `password_hash(PASSWORD_DEFAULT)` / `password_verify()`; no plain-text passwords.
- PDO prepared statements everywhere, emulation disabled; table names come only from a whitelist.
- Generic "Invalid email or password." for wrong email *or* password (no role-table enumeration); a dummy hash is computed for unknown emails to even out timing. "Your account is inactive." is shown only after the correct password.
- Output escaping with `htmlspecialchars` (`e()`).
- CSRF tokens on every form, including logout (POST only).
- Session: `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS, strict mode, ID regenerated on login and logout, session destroyed and cookie removed on logout.
- Server-side RBAC via `require_role()` on every dashboard: not logged in → redirect to login; wrong role → HTTP 403. Protected pages send `no-store` cache headers.
- DB errors are logged (`error_log`) and users see only a safe message. `config/`, `includes/` and `tools/` are blocked from direct web access by `.htaccess`.

---

## 6. Forgot Password (Phase 1 = interface only)

The page validates the email and role but **does not send email and does not claim to**; it tells the user to contact the administrator. For real recovery later you need:
1. A way to store a hashed, single-use, expiring reset token (the current schema has no such table/columns – this needs an approved schema change).
2. A configured mail service (SMTP, e.g. PHPMailer with a real SMTP account) and a `reset_password.php` page that validates the token.
3. Rate limiting and generic "if the account exists, an email was sent" wording.

---

## 7. Testing procedures (use the real MySQL database)

Replace passwords as needed. Check results in phpMyAdmin where stated.

| # | Test | Steps | Expected result |
|---|---|---|---|
| 1 | Customer registration | Open customer sign-up; fill valid data (e.g. ID `A123456`, pass `Settle123`); submit | Redirect to login with success message. New row in `customers`; `password_hash` starts `$2y$`; `account_status` = Active |
| 2 | Runner registration | Same on runner sign-up | Row in `runners`; `availability` = Offline; **no** rows added to `runner_subscriptions` |
| 3 | Customer login | Role Customer + customer credentials | Customer dashboard shows your name/ID |
| 4 | Runner login | Role Runner + runner credentials | Runner dashboard |
| 5 | Admin login | Role Admin + admin credentials (after section 4) | Admin dashboard |
| 6 | Incorrect password | Valid email, wrong password | "Invalid email or password." Same message for an unknown email |
| 7 | Empty fields | Submit empty login/registration forms | Client-side messages; disable JS to confirm server messages ("Please enter your email." etc.) |
| 8 | Duplicate email | Register a second customer with an existing customer email | "This email is already registered." No new row |
| 9 | Duplicate student ID | Re-use an existing student ID in the same table | "This student ID is already registered." The same ID in the *runners* table is allowed (uniqueness is per table) |
| 10 | Inactive account | In phpMyAdmin set a customer's `account_status` to Inactive; log in with correct password | "Your account is inactive." Wrong password still gives the generic message |
| 11 | Dashboard redirection | Log in as each role | Admin → `/admin/dashboard.php`, Customer → `/customer/dashboard.php`, Runner → `/runner/dashboard.php` |
| 12 | Unauthorised access | While logged out open `/settleje/admin/dashboard.php` → redirected to login. Logged in as customer open `/settleje/runner/dashboard.php` and `/settleje/admin/dashboard.php` | HTTP 403 "Access denied" page |
| 13 | Session persistence | Log in, refresh, open other pages, close/reopen tab (same browser session) | Still logged in; visiting `/auth/login.php` redirects to your dashboard |
| 14 | Logout | Click **Log out**, then press browser Back | Login page with "You have been logged out."; Back does not show protected content; dashboard URL redirects to login |
| 15 | DB connection failure | Stop MySQL in XAMPP (or set a wrong `DB_PASS`), then try login and registration | "Unable to connect to the database." and no PHP errors on screen. Restore afterwards |

Also try an invalid role by editing the `role` radio value in browser dev tools: expect "Please select a valid account role."

---

## 8. Notes for the next phases

- Protect new pages with `require_role('customer' | 'runner' | 'admin')` from `includes/role_check.php`; use `current_user()['id']` for ownership checks.
- Reuse `db()`, `e()`, `url()`, `csrf_field()` / `csrf_verify()`, `flash_*()` and the CSS classes in `style.css`.
- Phase 2 Customer · Phase 3 Runner · Phase 4 Admin · Phase 5 Integration & testing.

> Verification note: this code was written and reviewed without a PHP/MySQL runtime available, so run the tests above on your XAMPP setup and report any error text you see.

---

# Phase 4 – Admin Module: Customer Management

Adds `admin/customers/*` (list, view, edit, activate/deactivate). The database schema is **unchanged**; no tables or columns were added.

## New files
| File | Purpose |
|---|---|
| `admin/customers/index.php` | Statistics cards, search, filters, table, pagination |
| `admin/customers/view.php` | Customer details page |
| `admin/customers/edit.php` | Edit name, student ID, email, phone, gender |
| `admin/customers/update_status.php` | POST-only Activate / Deactivate |
| `includes/admin_layout.php` | Admin shell: sidebar, top bar, breadcrumb, flash message |
| `includes/customer_admin.php` | Queries, filters, validation (reuses `db()`, `e()`, `url()`, `csrf_*`, `flash_*`) |
| `assets/css/admin.css` | Admin styles (uses the existing colour variables) |
| `assets/js/admin.js` | Mobile sidebar, filter auto-submit, confirmation modal |

## Modified existing files (additive only)
| File | Change | Why |
|---|---|---|
| `includes/header.php` | Loads extra stylesheets listed in `$extraCss` (empty for existing pages) | Admin pages need `admin.css` |
| `includes/footer.php` | Loads extra scripts listed in `$extraJs` (empty for existing pages) | Admin pages need `admin.js` |
| `admin/dashboard.php` | Placeholder replaced by the admin layout + link to Customer Management | Gives the admin a way to reach the new module. Still protected by `require_role('admin')` |

Login, registration and logout files were **not** modified.

## Behaviour
- Every admin page calls `require_role('admin')`; all POST actions verify the CSRF token; all queries are PDO prepared statements; output is escaped with `e()`; `password_hash` is never selected or shown.
- Search matches name, customer ID, student ID, email and phone (LIKE, `%` and `_` typed by the admin are matched literally). Filters (status, gender, registered this/last month) combine with search. Month boundaries are calculated by MySQL (`CURDATE()`), so they use the same clock as `created_at`.
- 10 rows per page, newest first. The numbering (No.) continues across pages.
- Edit checks duplicate email / student ID while excluding the customer being edited. `customer_id`, `password_hash`, `created_at` and `account_status` cannot be changed there. `updated_at` is maintained by the database.
- Deactivate sets `account_status = 'Inactive'`; the existing login already rejects non-Active accounts ("Your account is inactive."). Customers are never deleted.
- **Limitation:** the existing authentication checks `account_status` only at login, so a customer who is already logged in stays logged in until they log out or the session ends. Blocking active sessions would require a change to `require_login()`; this was left untouched as instructed.

## Testing on XAMPP
1. Copy the new/modified files over your existing project (same folders).
2. Log in as Admin → sidebar **Customer Management** (or the button on the dashboard).
3. Register a few customers at `auth/customer_register.php` (more than 10 to see pagination).
4. Check: statistics change after registering/deactivating; search by each field; each filter and combinations; **Reset Filters**; Previous/Next.
5. **View**, then **Edit**: try an existing email / student ID (should be rejected), an invalid email, then a valid change (details page shows the success message and a new "Last Updated").
6. **Deactivate** → confirm dialog → log out → try logging in as that customer (should say "Your account is inactive.") → **Activate** → login works again.
7. Log in as a customer or runner and open `/settleje/admin/customers/index.php` → "Access denied" (403). Logged out → redirected to login.
8. Resize the browser to phone width: the sidebar becomes a slide-in menu and the table becomes cards.

## Runner Subscription (RM10 / 30 days)
- Run `add_runner_subscription.sql` ONCE in phpMyAdmin (after `add_subscription_fee_settings.sql`). Never re-import `settleje_database.sql`.
- New runners are created `Inactive` with a Pending/Unpaid subscription. Only an Admin approval (Admin > Subscription Fee Management) makes the subscription and the account Active.
- Admin must first enter the bank details / DuitNow QR under "Payment Instructions for Runners" on the same page; nothing is pre-filled.
- Date convention: start = approval day, end = start + 29 days (30 days, both days included); expired when today > end date (Malaysia time).
- Expiry runs on every authenticated request; optionally also schedule `php tools/expire_subscriptions.php`.
- Payment proofs and the QR are stored in `uploads/subscription/` (closed by `uploads/.htaccess`) and served only through PHP after a permission check.

## Item cost and total payment (Chatbox)
- No SQL needed. `orders.item_cost > 0` means "price submitted"; a pending revision is the newest server-written `[[sys:revision]]` marker message in the order chat. `orders.total_amount` stays the database's generated column and is never written by the code.
- Runner (Chatbox): after accepting and buying the items, enters the actual item cost (> RM0.00, max RM9999.99). The customer instantly gets an "Order Payment Update" card (PRICE UPDATED) with Item Cost, Delivery Fee and Total Payment, read from the database.
- Customer: no "Confirm price" button. One extra action, **Request Price Revision**: payment is paused for both sides until the runner submits the item cost again (as many times as needed). A submitted price can only be changed after such a request, and never once the payment is Paid.
- Payment rules: no payment instructions, proof, confirmation or rejection before the price exists or while a revision is open; the Cash payment row is created (Pending, final total) when the price is submitted, no longer when the runner accepts; a changed total moves an unpaid payment to the new amount and discards the old proof.
- Runner income is unchanged: `SUM(orders.delivery_fee)` only.
- New file: `includes/order_cost.php`.

## Order completion (after "Confirm Received")
- No SQL needed. Confirm Received (Order Tracking list or detail) completes a Delivered order as before, then opens `customer/order_completed.php?order=ID` (own, Completed orders only; read-only, safe to refresh) with order, runner, errand and payment details.
- Buttons: **Go to Order History** (existing page) and **Report Issue / Give Feedback** (opens `customer/feedback.php?order=ID`).

## Order feedback (optional)
- Run `add_feedback_order.sql` ONCE in phpMyAdmin (adds the nullable `feedback.order_id`, a unique key and a foreign key; existing rows are untouched). Never re-import `settleje_database.sql`.
- `customer/feedback.php` only accepts the logged-in customer's own **Completed** orders. The order and runner are read from the database by order id; the form holds only the optional rating (1-5) and the comment. The runner is read through `orders.runner_id` (the existing `feedback` rule keeps `runner_id` NULL on customer feedback).
- One feedback per order, nothing is stored unless the customer submits, and the order status is never changed. The sidebar **Feedback** item opens `customer/feedback_orders.php`: a read-only list of the customer's own Completed orders (SENT / NOT YET, "Give feedback" / "View my feedback") that links to the same order feedback page.

## Customer Dashboard Quick Access & Notifications

**Run once in phpMyAdmin:** `add_notice_reads.sql` (adds ONE new table, `customer_notice_reads`; nothing existing is changed or dropped). Without it the pages still work, but every notice counts as unread and clicking cannot save.

- **Quick Access** (Customer Dashboard): Track My Orders, Order History and Feedback are working tiles. Their destinations come from the same list as the sidebar (`customer_nav_items()`).
- **Where notices come from:** unchanged. `cust_dash_notifications()` still builds the same notices (same text) from the customer's orders; each one now also has a stable `key` (account, pending, delivered, progress, rejected).
- **Read / unread:** `includes/customer_notices.php`. A notice is READ only if `customer_notice_reads` holds a row for (customer, key) whose `notice_hash` equals the hash of the notice's CURRENT text. Clicking a notice (`customer/notice_read.php`, POST + CSRF, customer id from the session) saves only that notice. Opening a page or the panel writes nothing. If the situation changes (1 pending order becomes 2) the text changes and that notice is unread again.
- **Same bell on every customer page:** `customer_page_start()` in `includes/customer_layout.php` now reads the unread count from the database itself, so every Customer Module page (including future ones) shows the same number. The bell links to `customer/dashboard.php#notifications` from any page. No page was edited for this.
- **JavaScript:** `assets/js/notices.js` updates the list and the bell without reloading; without JavaScript the same button posts normally and redirects to the notification section.
- **View All Orders** (Recent Orders panel on the Customer Dashboard) is now a working button that opens `customer/order_history.php`.

## System Report (Customer, Runner and Admin)

**Run once in phpMyAdmin:** `add_system_reports.sql` (adds ONE new table, `system_reports`; nothing existing is changed or dropped). Do not re-import `settleje_database.sql`.

- **Customer / Runner:** sidebar **System Report** (`customer/system_report.php`, `runner/system_report.php`). Customer/Runner ID, name and telephone are read from the logged-in account (read only). The user writes an issue description (10-2000 characters) and uploads a proof (PDF, DOC, DOCX, JPG, JPEG, PNG, max 5 MB). The file name and an image preview are shown before submitting. After submitting, the report is **read only** (no edit / delete / replace anywhere in the code); the report page (`system_report_view.php?report=N`) shows ID (SR-0001), submission time, description, proof, status badge, the admin's explanation(s) and last updated time.
- **Statuses:** `Submitted` -> `Under Review` -> `Resolved` only.
- **Admin:** sidebar **System Report Management** (`admin/system-reports/`): summary cards, filter tabs (All / Customer / Runner / Submitted / Under Review / Resolved), search by Report ID, User ID or name, details page with the proof, and two actions: **Mark as Under Review** and **Mark as Resolved**. An explanation is required for both (enforced on the server). The original description and proof are never changed.
- **Table design:** `submitted_by_role` (Customer / Runner) with exactly one of `customer_id` / `runner_id` set (CHECK + foreign keys). Name and phone are copied at submission. Review and resolution explanations, admin ids and times are separate columns. `updated_at` changes only when an admin acts.
- **Uploads:** stored in `uploads/system_report/<random>/<random>.<ext>` (blocked from direct access by `uploads/.htaccess`) and served only by permission-checked pages (`*/system_report_file.php`, `admin/system-reports/file.php`). The extension, the real file content (signature / structure) and the size are all checked on the server; disguised names such as `x.php.jpg` are refused.
- **Notifications (no second notification system):** calculated from the report row, like the existing notices. A new report is unread for the admin (bell in the admin top bar, count next to the sidebar item, list on the System Report Management page) until an admin opens it. When the status becomes Under Review or Resolved the submitter gets an unread, clickable notice (customer / runner dashboard + bell) that opens the report; opening it marks it read, and a later status change makes it unread again. The runner bell now shows the same count on every runner page (before, only on the dashboard).

## Runner notifications: unread count and read/unread (fix)

- Run `add_runner_notice_reads.sql` ONCE in phpMyAdmin (database `settleje_db`). It only adds the table `runner_notice_reads`. Do not re-import `settleje_database.sql`.
- Runner notices are still computed live (message text and generation unchanged). Read state is saved per runner in `runner_notice_reads` (runner_id + md5 of the notice text). A notice is read only if a row matches its current text; a changed text is a new unread notice.
- The bell and the Dashboard summary show the real unread count. Opening the Dashboard, the panel or clicking the bell never marks anything read.
- Clicking one notice POSTs to `runner/notice_read.php` (login, runner role, CSRF). The runner id comes only from the session; the notice id must be one of that runner's own current notices, otherwise 404 and nothing is stored. System Report notices are read by opening the report.
- The page updates the count in place (`assets/js/notices.js`); without JavaScript the form posts and redirects back. If saving fails the count is not reduced.

## Runner Feedback page (read only)

- Sidebar item "Feedback" (after Income Reports) opens `runner/feedback.php`; each row has a View link to `runner/feedback_view.php?feedback=ID`.
- No database change. It reuses the existing `feedback` table (feedback_id, order_id, customer_id, rating, comments, created_at, submitted_by_role) joined to `orders` and `customers` (name only). The table has no category column, so none is shown.
- A customer's feedback row has `runner_id` NULL, so the runner is always taken from `orders.runner_id` = the logged-in runner (session). Another runner's or a missing feedback id gives the same 404 page.
- Read only: both pages are GET only with no form or button, and the code contains SELECT statements only. Customer feedback pages and submission code are unchanged.

## System Report: two pages (Customer and Runner)

- **My System Report** (`customer/system_report.php`, `runner/system_report.php`): the sidebar "System Report" item opens this list. The heading and the "+ Create New Report" button share one row (button on the right; they stay on one row on phones). It lists only the logged-in user's own reports. There is no form here.
- **Report a System Problem** (`customer/system_report_new.php`, `runner/system_report_new.php`): the existing form, reached only through the button (not a sidebar item). Cancel / the "Back" link return to My System Report; opening or cancelling creates no record. After a successful submit the user is redirected to My System Report with a success message and the new report in the list.
- Submission logic, validation, file security, statuses, admin pages and notifications are unchanged (`includes/system_report.php`). No database change.

## Admin Dashboard (Phase 4)

- `admin/dashboard.php` + `includes/admin_dashboard.php` (read only, admin only). No database change.
- Cards: customers (`customers`), runners (`runners.account_status`, `runners.availability`), orders (`orders.order_status`), Total Subscription Fee (`runner_subscriptions`).
- **Total Subscription Fee** = SUM(`amount`) of rows with `payment_status='Paid'` AND `proof_status='Approved'` AND `verified_at IS NOT NULL` AND `subscription_status<>'Cancelled'`. One row = one monthly payment (a renewal is a new row), so nothing is counted twice. Pending = proof `Submitted` and subscription `Pending` (same rule as the sidebar badge).
- Pending Admin Action: System Reports waiting for action (`system_reports.report_status='Submitted'`; Under Review / Resolved are not listed) and runner subscription proofs awaiting verification. Empty groups show "No pending actions". (Order Cancellation and Feedback Ticket were removed at the owner's request.)
- Order Overview (left of Pending Admin Action): a status bar (Completed / Pending / Cancelled / Other stages, same numbers as the Campus Errands card) and a bar chart of orders placed per day for the last 7 days (`orders.order_datetime`), drawn as plain SVG/HTML (no chart library, no internet needed) with a "View as table" fallback.
- "New registrations this month" is used instead of "this semester": no semester dates exist in the system.
- Generate Reports / Review Feedback are shown disabled ("Soon") because the Reports and Feedback Management modules do not exist yet.
- `admin_page_start()` got two optional last parameters (`$customHead`, `$moreCss`; defaults change nothing) so the dashboard can draw its own header and load `assets/css/admin_dashboard.css`.
- UI fix: the Admin layout now adds `?v=<file time>` to its CSS/JS links (the Customer and Runner layouts already did). Without it a browser holding an old cached `admin.css` showed the new dashboard as unstyled plain HTML. If a browser still shows old styles after extracting the ZIP, press Ctrl+F5 once.
- Layout: header card, four cards in one row, Pending Admin Action as a right-hand panel under the cards (cards go 2 per row below 1280px and 1 per row below 560px).

## Admin Dashboard – visual upgrade
- Page background is now the same as the other pages (the mint override was removed from `assets/css/admin_dashboard.css`).
- Header is a green gradient banner; each summary card has its own accent colour and a mini visual (6-month bars, completion ring, Active/Online meters).
- Order Overview: status donut (total in the centre) and 7-day gradient bar chart with an average line. Display only: no query or figure was changed; new queries only feed the mini charts. Animations are disabled when the visitor prefers reduced motion.

## Admin – Feedback Management (read only)
- Pages: `admin/feedback/index.php` (list, search by order ID / customer / runner, rating filter, date sort) and `admin/feedback/view.php` (full details). Code: `includes/admin_feedback.php`, style: `assets/css/admin_feedback.css`.
- Uses the existing `feedback` table only. Customer feedback has `runner_id = NULL`, so the runner is found through `feedback.order_id -> orders.runner_id -> runners`. Only `submitted_by_role = 'Customer'` rows with an order are shown.
- Strictly read only: SELECT statements only, no forms/buttons, and both pages answer GET/HEAD only (any POST gets HTTP 405).
- The "Reports" item was removed from the admin sidebar (nothing else was deleted). Dashboard "Review Feedback" now links here.
- No database change.

## Runner Dashboard – new layout
Same layout pattern as the customer dashboard (hero banner, stat cards, Quick Access, panels, Notifications + My Account). Information and queries are unchanged. Files: `runner/dashboard.php`, `assets/css/runner.css`, four extra icons in `includes/runner_layout.php`. No database change.

## Login – automatic role detection
- One login form (email + password). `authenticate_any()` in `includes/auth.php` looks the email up in `admins`, `customers` and `runners` (whitelisted tables), verifies the password with `password_verify()` and takes the role from the table that matched. A role sent by the browser is ignored.
- If the same email exists in more than one table, login is refused with a message to contact the administrator (nothing is guessed). Fix: change the email of one of the accounts in Customer/Runner Management or the database.
- Sign up (`register_account()`) now also refuses an email that already belongs to another account type, so duplicates cannot be created. Sign up pages and fields are unchanged.
- Inactive customers/admins are still blocked; inactive runners can still log in (to reach Subscription), as before.
- No database change.

## Login page – visual upgrade
Design only (no logic change): `auth/login.php` adds a `login-page` body class, a small icon badge and loads `assets/css/login.css`, which is scoped to `body.login-page`, so the Sign Up pages and everything else look exactly as before.

## Phase 5: Responsive design and mobile optimisation
- Phones (<= 900px): the sidebar is a slide-in drawer opened by the hamburger button; it closes with the Close button, a tap outside, Escape, or by choosing a link. Same behaviour for Customer, Runner and Admin. Desktop layout is unchanged.
- Customer Order History and Feedback Orders tables become stacked cards on phones/small tablets (no sideways scrolling); `data-label` attributes added to their cells.
- Larger touch targets (>= 40px) for the menu, close and icon buttons on phones; page-level horizontal scroll prevented.
- No database, PHP logic or workflow changes.
Files: assets/css/admin.css, assets/css/customer.css, customer/order_history.php, customer/feedback_orders.php, README.md.
