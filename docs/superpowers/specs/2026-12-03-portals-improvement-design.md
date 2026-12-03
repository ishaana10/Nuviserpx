# Customer and employee portal improvements - design (approved 2026-12-03)

## Intent
Make the customer portal and employee portal look and feel like the rest of the product (corporate navy/blue/gold, as the new staff login) and add the features the product owner picked: a notification bell for customers and employees, and payslip history with year totals for employees.

## Goals
- Sign-in flows (customer: login, register, forgot, reset; employee: sign-in/activate, forgot, reset) share one stylesheet with the staff login.
- Portal screens (customer dashboard/invoices/payments; employee Home, Leave, Payslips, Details, Password) get the same look; tenant `portal_primary_color` still colours accents when set.
- Notification bell in both portals. Customers: invoice issued to them, payment received. Employees: leave approved/declined, payslip posted.
- Employee payslips: year filter, year-to-date gross/net/deductions, and a year-to-date net card on Home.

## Non-goals
- No customer statements, ageing, search/filters, online payment (not picked).
- Employee "cancel pending leave" and the leave Calendar already exist: restyle only, no rebuild.
- No behaviour, field-name or endpoint changes to any sign-in form.
- No external fonts, CDNs or libraries.

## Anti-goals
- A customer or employee must never see another party's, another tenant's, or staff notifications; staff must never see portal notifications.
- A notification failure must never block a payment, invoice save, leave decision, payroll posting or sign-in.

## Approaches considered (notifications for portal users)
1. Extend `notifications` with `audience` ('staff'|'customer'|'employee', default 'staff') and `recipient_id` (party_id / employee_id): one table, one service. **Chosen.**
2. Separate tables per portal: duplicated code and tests.
3. Reuse `user_id` with sentinel ranges: fragile, mixes identities; rejected.

## Design
- Migration `060_notifications_portal.sql`: add `audience` varchar(10) NOT NULL DEFAULT 'staff', `recipient_id` int NULL; index (tenant_id, audience, recipient_id, read_at). Existing staff queries gain `audience = 'staff'`.
- `NotificationService`: `notifyPortal(string $audience, int $tenantId, int $recipientId, ...)`, `portalLatest/Unread/MarkRead/MarkAllRead(string $audience, int $tenantId, int $recipientId, ...)`; every query filters tenant, audience and recipient.
- Endpoint `portal/notifications_api.php?portal=customer|employee`: identity from the portal session only (`CustomerPortal::context`, `$_SESSION['employee_portal']` + `stillActive`); same list/read/read_all contract and CSRF rule as the staff endpoint; read-only list releases the session (`session_abort`).
- Events (all wrapped in try/catch, dedupe-keyed): invoice issued (`InvoiceService::saveInvoice`, when a customer-visible status is first reached), payment received (`PaymentService::savePayment`, posted), leave decision (`EmployeeService::updateLeaveStatus`), payslip posted (`PayrollApprovalService`).
- Look: new `dist/css/nuvis-auth.css` extracted from the staff login; staff login and the five portal pages link it; portal pages keep ids, names, endpoints and scripts. `nuvis-portal.css` and the customer dashboard styles restyled to the same tokens.
- Employee payslips: `EmployeePortalService::payslipYears()` and `yearTotals(year)` (posted payslips only, own employee, own tenant).

## Left to the builder
Exact hook placement inside each service method; markup details; which dashboard strings to adjust.
