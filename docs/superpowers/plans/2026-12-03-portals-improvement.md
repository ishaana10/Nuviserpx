# Portals Improvement Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Restyle the customer and employee portals to the Nuvis look and add portal notification bells plus employee payslip year totals.

**Architecture:** Extend the existing `notifications` table/service with an audience and recipient; add a portal endpoint identified only by the portal session; raise events from four existing services; one shared auth stylesheet; small employee payslip service additions.

**Tech Stack:** PHP 8 / mysqli, MariaDB migration, vanilla JS/CSS (no new dependencies).

**Spec:** `docs/superpowers/specs/2026-12-03-portals-improvement-design.md`

## Global Constraints

- No external fonts/CDN/libraries. Existing sign-in field names, ids, endpoints and scripts are unchanged.
- Every notification query filters `tenant_id`, `audience` and `recipient_id`; identity comes from the portal session, never the request.
- Staff queries only ever match `audience = 'staff'`.
- Notification code is wrapped so a failure cannot affect the business action (log and continue).
- Migration `database/migrations/060_notifications_portal.sql`, idempotent (`IF NOT EXISTS`).
- Tests: plain PHP `check()` scripts; DB tests via `tests/db/_harness.php`. Final browser check with Playwright against a seeded database.

## Review Focus

- Customer A must not see customer B's notifications (same tenant); employee must not see customer or staff rows; a staff admin must not see portal rows.
- A payment/invoice/leave/payroll action must still succeed when the notification insert fails.
- Re-saving an already-issued invoice, or re-posting a posted payslip, must not notify twice.
- Year totals must use only the employee's own posted payslips (not drafts or other employees'), and a year with no payslips shows zeros, not an error.
- Restyled sign-in pages must still submit (loader clears after a failed attempt, password toggle works).

---

### Task 1: Portal audience in notifications

**Files:** Create `database/migrations/060_notifications_portal.sql`; Modify `src/Services/NotificationService.php`, `tests/db/test_db_notifications.php`; Test `tests/db/test_db_notifications_portal.php`

**Interfaces:**
- Produces: `notifyPortal(string $audience, int $tenantId, int $recipientId, string $type, string $severity, string $title, string $message, ?string $link = null, ?string $dedupeKey = null): bool`; `portalLatest(string $audience, int $tenantId, int $recipientId, int $limit = 10): array`; `portalUnreadCount(...)`: int; `portalMarkRead(string $audience, int $tenantId, int $recipientId, int $id): bool`; `portalMarkAllRead(...)`: int. `$audience` is `'customer'` or `'employee'` (anything else returns false/empty/0). Existing staff methods now also require `audience = 'staff'`.

- [ ] **Step 1: Write failing tests** in `tests/db/test_db_notifications_portal.php`: customer 5 in tenant 1 sees only own rows; customer 6 (same tenant) sees none of them; employee 5 (same numeric id) sees none of customer 5's rows; tenant 2 customer 5 sees none; staff `latest()/unreadCount()` return 0 for portal rows and portal methods return 0 for staff rows (`user_id NULL`/personal); `portalMarkRead` on another recipient's id returns false; invalid audience returns false/empty; dedupe works per (tenant, key).
- [ ] **Step 2: Run** `NV_TEST_DB_REQUIRED=1 php tests/db/test_db_notifications_portal.php` → FAIL.
- [ ] **Step 3: Migration 060** adds `audience` (varchar(10) NOT NULL DEFAULT 'staff'), `recipient_id` (int NULL), index `(tenant_id, audience, recipient_id, read_at)`.
- [ ] **Step 4: Implement** the portal methods and add `AND audience = 'staff'` to every existing staff query (including `total`, `markRead`, `markAllRead`, `purge` stays tenant-wide).
- [ ] **Step 5: Run** the new test and `tests/db/test_db_notifications*.php` → all PASS.
- [ ] **Step 6: Commit** `feat(notifications): portal audience`.

### Task 2: Event hooks

**Files:** Modify `src/Services/InvoiceService.php`, `src/Services/PaymentService.php`, `src/Services/EmployeeService.php` (`updateLeaveStatus`), `src/Services/PayrollApprovalService.php`; Test `tests/db/test_db_notifications_portal_events.php`

**Interfaces:**
- Consumes: Task 1 `notifyPortal`.
- Produces: `NotificationService::invoiceIssued(int $tenantId, int $partyId, int $invoiceId, string $invoiceNo, float $total): void` (customer, link `portal/index.php?invoice_id=<id>`, dedupe `inv-issued:<id>`); `paymentReceived(int $tenantId, int $partyId, int $paymentId, string $paymentNo, float $amount): void` (dedupe `pay-recv:<id>`); `leaveDecided(int $tenantId, int $employeeId, int $leaveId, string $status, string $from, string $to): void` for `approved|rejected` (employee, link `portal/employee_leave.php`, dedupe `leave:<id>:<status>`); `payslipPosted(int $tenantId, int $employeeId, int $payrollId, string $month): void` (link `portal/employee_payslips.php?id=<id>`, dedupe `payslip:<id>`). Hooks call these inside try/catch.

- [ ] **Step 1: Write failing tests** (DB harness): direct calls of the four methods create one portal row each for the right audience/recipient, twice → still one; then scenario tests: saving a new invoice via `InvoiceService` with a customer-visible status notifies that party once and re-saving (edit) does not notify again; recording a posted payment notifies the party; `updateLeaveStatus($id,'approved'|'rejected')` notifies the employee, `'cancelled'`/`'pending'` do not; posting payroll (`PayrollApprovalService` approve path) notifies each posted employee once.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** the four methods in `NotificationService` and call them from the four services at the point the state first becomes customer/employee-visible; wrap each call so an exception is logged and swallowed. Add a test where the `notifications` table is renamed to prove the business action still succeeds.
- [ ] **Step 4: Run** the new test plus the existing invoice/payment/leave/payroll DB tests → PASS (compare against baseline failures on main).
- [ ] **Step 5: Commit** `feat(notifications): portal event hooks`.

### Task 3: Portal endpoint and bells

**Files:** Create `portal/notifications_api.php`, Modify `dist/js/nuvis-notifications.js`, `portal/index.php`, `portal/_employee_layout.php`; Test `tests/test_portal_notifications_wiring.php`

**Interfaces:**
- Consumes: Task 1 portal methods.
- Produces: `GET portal/notifications_api.php?portal=customer|employee&action=list` → `{"ok":true,"unread":N,"items":[...]}`; `POST ...&action=read&id=N` and `&action=read_all` (CSRF token required). Identity only from `CustomerPortal::context($conn)` / the employee session + `EmployeePortalService::stillActive`; 401 JSON otherwise. JS reads `window.NV_NOTIFY = {api, linkBase}` when set (staff default unchanged).

- [ ] **Step 1: Write failing wiring test** (file checks like `test_notifications_wiring.php`): endpoint exists, never reads recipient/tenant from `$_GET/$_POST`, requires CSRF for POST, uses `session_abort()` for list, returns 401 when no portal session; both portal headers contain the bell markup and set `NV_NOTIFY`; JS still renders with `textContent` only. Add an HTTP-level DB test using PHP's built-in server: customer A lists own, customer B sees none, no session → 401, employee session cannot call `portal=customer`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** endpoint, JS config support (staff behaviour unchanged), bell markup in `portal/index.php` header and `emp_header()`.
- [ ] **Step 4: Run** tests → PASS; browser check: raise a notification, bell shows count, click marks read.
- [ ] **Step 5: Commit** `feat(portals): notification bell`.

### Task 4: Shared auth look for portal sign-in pages

**Files:** Create `dist/css/nuvis-auth.css`; Modify `admin/login.php` (link the shared CSS instead of inline), `portal/login.php`, `portal/register.php`, `portal/forgot_password.php`, `portal/reset_password.php`, `portal/employee_login.php`; Test `tests/test_portal_auth_pages.php`

**Interfaces:** CSS classes from the staff login (`nv-shell`, `nv-brand`, `nv-formside`, `nv-form`, `nv-field`, `nv-input`, `nv-btn`, `nv-link`, ...) move unchanged into `nuvis-auth.css`; pages keep every form id/name/endpoint/script. Brand panel shows the company's logo/name from `PortalBranding`; `portal_primary_color`, when set, tints the action button.

- [ ] **Step 1: Write failing test**: each page links `nuvis-auth.css`; keeps its form ids (`portal-login-frm`, `portal-reg-frm`, `portal-forgot-frm`, `portal-reset-frm`, `emp-login-frm`, `activate-frm`), field names and endpoint strings (read from the pre-change file via `git show HEAD:path` and compare); labels tied by `for/id`; autocomplete attributes; no external URLs; `php -l` clean; staff login test still passes.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Extract** the staff login CSS into `nuvis-auth.css`, update `admin/login.php` to link it, then rebuild each portal page's markup around the shared classes.
- [ ] **Step 4: Run** tests → PASS; Playwright: desktop and mobile screenshots of every page, wrong-password loader clears, show-password works.
- [ ] **Step 5: Commit** `feat(portals): shared sign-in look`.

### Task 5: Portal screens restyle

**Files:** Modify `dist/css/nuvis-portal.css`, `portal/index.php` (inline styles), `portal/view_invoice.php`, `portal/_employee_layout.php` (header/side), employee page markup only where needed; Test `tests/test_portal_screens_style.php`

- [ ] **Step 1: Write failing test**: both portals use the shared tokens (navy/blue/gold values), keep `portal_primary_color` handling (`$portal_theme_color` still emitted), have visible `:focus-visible`, `prefers-reduced-motion`, a responsive breakpoint, and no external URLs; employee layout keeps its menu keys and sign-out link.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Restyle**: navy top bar and gold accent line, consistent cards/tables/badges/empty states and spacing; no changes to data or permissions.
- [ ] **Step 4: Run** tests → PASS; Playwright screenshots of customer dashboard (with an invoice and payment), customer invoice view, employee Home, Leave (list + Calendar tab), Payslips, Details at desktop and mobile; fix anything that collides or overflows.
- [ ] **Step 5: Commit** `feat(portals): restyle portal screens`.

### Task 6: Employee payslip year totals

**Files:** Modify `src/Services/EmployeePortalService.php`, `portal/employee_payslips.php`, `portal/employee.php`; Test `tests/db/test_db_portal_year_totals.php`

**Interfaces:**
- Produces: `payslipYears(int $tenantId, int $employeeId): array` (descending ints, posted payslips only); `yearTotals(int $tenantId, int $employeeId, int $year): array{gross:float,net:float,deductions:float,count:int}` (deductions = gross - net); `payslips(...)` gains optional `?int $year = null` filter.

- [ ] **Step 1: Write failing DB tests**: totals for a year sum only that employee's posted payslips in that tenant (a draft payslip, another employee, another tenant and another year are excluded); a year with none returns zeros; `payslipYears` lists only years that have posted payslips; `payslips(year)` filters; year input is validated (non-numeric/out-of-range falls back to the latest year).
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** service methods; payslips page gets a year selector and a totals strip; Home gets a "Year to date" net card.
- [ ] **Step 4: Run** → PASS; check page in browser.
- [ ] **Step 5: Commit** `feat(employee-portal): payslip year totals`.

### Task 7: Changelog, whole-branch review, push

- [ ] **Step 1:** Add a CHANGELOG entry (Unreleased) covering the notification bells, restyle and payslip totals; mention migration 060 and "Run Database Updates".
- [ ] **Step 2:** Run all new tests plus the login/portal/notification/invoice/payment/payroll/leave test files; compare any failures with `main` (known pre-existing: payroll scenario path, api parties).
- [ ] **Step 3:** Fresh whole-branch review (separate agent) with the Review Focus section; fix Critical/Important findings test-first; ledger Minors.
- [ ] **Step 4:** Push `portals-improve` and report.
