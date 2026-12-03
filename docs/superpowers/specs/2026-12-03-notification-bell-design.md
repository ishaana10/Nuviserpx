# Notification bell - design (approved 2026-12-03)

## Intent
Admins and users learn about important events (logins, failed logins, unpaid/overdue invoices, plan and system alerts) from a bell in the top bar, without leaving the page. Server based, no third-party dependencies, isolated per tenant.

## Goals
- Bell with unread badge, dropdown of latest 10, mark one / mark all read, "All notifications" page.
- Login notification: personal to the user who logged in; company admins also see every user's logins and failed attempts.
- Unpaid/overdue invoice alerts for admins; plan past due/suspended; pending database updates for the developer tier.

## Non-goals / anti-goals
- No push service, WebSocket/SSE, cron requirement, or JS/PHP library.
- A tenant must never see another tenant's notifications.
- Must not slow page loads noticeably or spam duplicates.

## Approaches considered
1. Poll + generate on demand (chosen): 60 s polling; events write rows; overdue check runs lazily once a day per tenant. Works on shared hosting.
2. Cron-driven: needs cron on every host; silent failure if missing.
3. Live push (SSE/WebSocket): holds workers / needs a separate server; against "no dependencies".

## Design
- Migration `059_notifications.sql`: `notifications(id, tenant_id, user_id NULL, type, severity, title, message, link, dedupe_key, created_at, read_at)`; `user_id` set = personal, NULL = admins of the tenant. Unique (tenant_id, dedupe_key) for dedupe. Index (tenant_id, read_at, created_at).
- `App\Services\NotificationService`: `notify()`, `forUser()`, `unreadCount()`, `markRead()`, `markAllRead()`, `runDailyChecks()`, `purge()`. Every query filters by the session's `active_tenant_id()`.
- Hooks: `Login::login()` (success, failure, lockout).
- Endpoint `admin/notifications/api.php` (session + tenant checked); page `admin/notifications/index.php`; bell in `admin/inc/topBarNav.php`; vanilla JS polling every 60 s.
- Daily checks (lazy, once per tenant per day): invoices overdue or due within 3 days, plan past_due/suspended, pending migrations (developer).
- Retention: read notifications older than 90 days purged during the daily check.
- Tests: tenant isolation, dedupe, admin-only visibility.

## Left to the builder
Exact markup/styling to match the existing top bar; "admin" = users who can access `settings_manage` or super admin (builder's call, flagged in the plan).
