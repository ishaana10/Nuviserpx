# Notification Bell Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A server-based, tenant-isolated notification bell with login, failed-login, overdue-invoice and plan/system alerts.

**Architecture:** One `notifications` table and one `App\Services\NotificationService`. Events write rows (login hooks) or are raised by a lazy once-a-day-per-tenant check. A session-guarded JSON endpoint feeds a vanilla-JS bell in the top bar that polls every 60 s.

**Tech Stack:** PHP 8 / mysqli (existing), MariaDB migration, vanilla JS, Bootstrap/AdminLTE already in the app. No new dependencies.

**Spec:** `docs/superpowers/specs/2026-12-03-notification-bell-design.md`

## Global Constraints

- No third-party libraries, push services, WebSocket/SSE, or cron requirement.
- Every query on `notifications` filters by `tenant_id` (from `$_settings->active_tenant_id()`); a tenant never sees another's rows.
- Admin visibility = `$_settings->is_super_admin() || $_settings->can_access('settings_manage')`.
- `user_id` set = personal; `NULL` = company admins. Unique `(tenant_id, dedupe_key)` prevents duplicates.
- Read notifications older than 90 days are purged during the daily check.
- Migration is `database/migrations/059_notifications.sql`, idempotent (`IF NOT EXISTS`), same style as 057.
- Tests are plain PHP scripts (`check($name, $bool)`), DB tests use `tests/db/_harness.php` (`nv_fresh_db()`).

## Review Focus

- Notification text containing HTML/quotes (usernames, customer names) must be escaped when rendered (stored raw, escaped on output).
- A failed login for an unknown username must not create a row with a null/empty tenant or leak across tenants (use the tenant resolved from the session, else skip).
- Daily check run twice in a day, or by two concurrent requests, must not duplicate alerts.
- Invoices that are paid, cancelled or draft must not alert; zero-balance partial invoices must not alert.
- A user with no notifications, or a deleted/disabled user's old personal rows, must render an empty state, not an error.

---

### Task 1: Table and NotificationService

**Files:**
- Create: `database/migrations/059_notifications.sql`, `src/Services/NotificationService.php`
- Test: `tests/db/test_db_notifications.php`

**Interfaces:**
- Produces: `new NotificationService(\mysqli $conn)`;
  `notify(int $tenantId, ?int $userId, string $type, string $severity, string $title, string $message, ?string $link = null, ?string $dedupeKey = null): bool` (false if deduped);
  `latest(int $tenantId, int $userId, bool $isAdmin, int $limit = 10): array`;
  `unreadCount(int $tenantId, int $userId, bool $isAdmin): int`;
  `markRead(int $tenantId, int $userId, bool $isAdmin, int $id): bool`;
  `markAllRead(int $tenantId, int $userId, bool $isAdmin): int`;
  `purge(int $tenantId, int $days = 90): int`.
  A row is visible to a user when `tenant_id` matches and (`user_id = $userId` or (`user_id IS NULL` and `$isAdmin`)). Severity is one of `info|success|warning|danger`.

- [ ] **Step 1: Write failing tests** in `tests/db/test_db_notifications.php` using `nv_fresh_db()`: tenant 1 notification is invisible to tenant 2 (`latest`/`unreadCount` = 0); `user_id = NULL` row is visible to admin but not to a non-admin; personal row visible to its owner only; second `notify()` with same `dedupe_key` returns false and leaves one row; `markRead` on another tenant's id returns false and leaves it unread; `markAllRead` returns the count changed; `purge` deletes only read rows older than 90 days.
- [ ] **Step 2: Run** `php tests/db/test_db_notifications.php` → FAIL (class not found).
- [ ] **Step 3: Write migration 059** creating `notifications(id bigint PK AI, tenant_id int NOT NULL, user_id int NULL, type varchar(40), severity varchar(10), title varchar(150), message text, link varchar(255) NULL, dedupe_key varchar(120) NULL, created_at datetime DEFAULT current_timestamp, read_at datetime NULL)` with `UNIQUE (tenant_id, dedupe_key)` and `INDEX (tenant_id, read_at, created_at)`.
- [ ] **Step 4: Implement `NotificationService`** with prepared statements, per the signatures above; `notify` uses `INSERT IGNORE` and returns `affected_rows === 1`. Store raw text; never HTML.
- [ ] **Step 5: Run** the test → all PASS.
- [ ] **Step 6: Commit** `git add database src tests && git commit -m "feat(notifications): table and service"`

### Task 2: Event hooks and daily checks

**Files:**
- Modify: `classes/Login.php` (inside `login()`: success path after `log_audit("User Login", ...)`, failure path after `log_audit("Failed Login Attempt", ...)`, and the `$wait > 0` lockout branch)
- Modify: `src/Services/NotificationService.php`
- Test: `tests/db/test_db_notifications_events.php`

**Interfaces:**
- Consumes: Task 1 API.
- Produces: `NotificationService::loginSucceeded(int $tenantId, int $userId, string $username, string $ip): void` (one personal row for the user, one admin row `user_id NULL`; no dedupe); `loginFailed(int $tenantId, string $username, string $ip): void` (admin row, severity `warning`; `$tenantId` is the tenant of the matched user, else the call is skipped); `runDailyChecks(int $tenantId): void` — runs at most once per tenant per day via `dedupe_key = 'daily-check:Y-m-d'` and raises: overdue invoices (`status` not paid/cancelled/draft, `balance > 0`, `due_date < today`) and due within 3 days, one row per invoice per day with `dedupe_key = 'inv-overdue:<id>:<Y-m-d>'` or `'inv-due:<id>:<Y-m-d>'`, link `./?page=invoices/view&id=<id>`; tenant plan `past_due`/`suspended` (`danger`); then `purge($tenantId)`.

- [ ] **Step 1: Write failing tests**: `loginSucceeded` creates exactly two rows (personal + admin); `loginFailed` creates one admin-only row and skips when tenant is 0; `runDailyChecks` twice in the same day creates each invoice alert once; paid, cancelled, draft and zero-balance invoices produce none; another tenant's overdue invoice produces nothing for this tenant; message text containing `<script>` is stored verbatim.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** the three methods; invoice query is tenant-scoped with a prepared statement. Wrap hook calls in `Login.php` in `try/catch (\Throwable)` that logs and continues, so a notification failure can never block sign-in.
- [ ] **Step 4: Run** → PASS; also run `php tests/db/test_db_connection_gate.php` to confirm nothing else broke.
- [ ] **Step 5: Commit** `git commit -am "feat(notifications): login hooks and daily checks"`

### Task 3: Endpoint, bell and list page

**Files:**
- Create: `admin/notifications/api.php`, `admin/notifications/index.php`, `dist/js/nuvis-notifications.js`
- Modify: `admin/inc/topBarNav.php` (bell `<li>` before the plan badge/personalise items in the right navbar), `admin/inc/footer.php` (load the script after `nuvis-session.js`)
- Test: `tests/test_notifications_wiring.php`

**Interfaces:**
- Consumes: Task 1/2 service.
- Produces: `GET admin/notifications/api.php?action=list` → `{"unread":int,"items":[{id,title,message,link,severity,created_at,read}]}`; `POST ?action=read&id=N` and `?action=read_all` → `{"ok":bool}`. 401 JSON when not signed in. `list` calls `runDailyChecks` (cheap, guarded by its own dedupe) for the active tenant. The POSTs require the app's existing CSRF/session convention (follow what `admin/invoices/invoice_pdf.php` and other POST endpoints do).

- [ ] **Step 1: Write failing wiring test** (file-content checks in the style of `test_invoice_pdf.php`): api.php requires config, rejects unsigned users with 401, passes `active_tenant_id()` and `is_super_admin()`/`can_access('settings_manage')` to the service, never reads a `tenant_id` from `$_GET/$_POST`; topBarNav contains the bell and footer loads `nuvis-notifications.js`; the JS escapes text (uses `textContent`, no `innerHTML` with message data).
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** the endpoint, the bell markup (`fa-bell`, badge hidden at 0, dropdown with latest 10, "Mark all read", "All notifications" link to `./?page=notifications`), the 60 s poll (pauses when the tab is hidden), and `index.php` list page (paged 25, unread highlighted, click marks read and follows `link`). Empty state text: "No notifications".
- [ ] **Step 4: Run** the wiring test → PASS; `php -l` on every new PHP file.
- [ ] **Step 5: Manual check** in the running app (or report that it could not be run): log in → bell shows a login notification; badge clears on mark-all-read; a second tenant's admin does not see it.
- [ ] **Step 6: Commit** `git add -A && git commit -m "feat(notifications): bell, endpoint and list page"`

### Task 4: Developer alert, changelog, push

**Files:**
- Modify: `src/Services/NotificationService.php` (`runDailyChecks`: for super admins' home tenant only, a `danger` "database updates pending" row when `MigrationRunner::latestFile` is newer than `latestApplied()`), `CHANGELOG.md`
- Test: extend `tests/db/test_db_notifications_events.php`

- [ ] **Step 1: Add failing test**: with the latest migration row deleted from `schema_migrations`, `runDailyChecks` raises one pending-updates row; with it present, none.
- [ ] **Step 2: Implement** and run all new tests → PASS.
- [ ] **Step 3: Add a CHANGELOG entry** under the current unreleased heading describing the bell, in the style of existing entries.
- [ ] **Step 4: Commit and push** branch `notification-bell` (`git -c push.negotiate=true push -u origin notification-bell`).
