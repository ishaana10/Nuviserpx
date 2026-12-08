<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Per-tenant notifications for the top-bar bell.
 *
 * A row belongs to one tenant. user_id set = personal to that user; NULL = visible to the tenant's admins.
 * Text is stored raw: whoever renders it escapes it. Every query filters on tenant_id.
 */
final class NotificationService
{
    private const SEVERITIES = ['info', 'success', 'warning', 'danger'];

    public function __construct(private \mysqli $conn)
    {
    }

    /** Adds a notification. Returns false when the (tenant, dedupe key) pair already exists or the insert fails. */
    public function notify(int $tenantId, ?int $userId, string $type, string $severity, string $title, string $message, ?string $link = null, ?string $dedupeKey = null): bool
    {
        if ($tenantId <= 0) {
            return false;
        }
        if (!in_array($severity, self::SEVERITIES, true)) {
            $severity = 'info';
        }
        $title = mb_substr($title, 0, 150);
        $type = mb_substr($type, 0, 40);
        $link = $link !== null ? mb_substr($link, 0, 255) : null;
        $dedupeKey = $dedupeKey !== null ? mb_substr($dedupeKey, 0, 120) : null;
        $st = $this->conn->prepare('INSERT IGNORE INTO notifications (tenant_id, user_id, type, severity, title, message, link, dedupe_key) VALUES (?,?,?,?,?,?,?,?)');
        if (!$st) {
            error_log('[notifications] ' . $this->conn->error);
            return false;
        }
        $st->bind_param('iissssss', $tenantId, $userId, $type, $severity, $title, $message, $link, $dedupeKey);
        $ok = $st->execute();
        return $ok && $st->affected_rows === 1;
    }

    /** @return array<int,array<string,mixed>> newest first; read = bool */
    public function latest(int $tenantId, int $userId, bool $isAdmin, int $limit = 10, int $offset = 0): array
    {
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $admin = (int)$isAdmin;
        $st = $this->conn->prepare(
            'SELECT id, type, severity, title, message, link, created_at, read_at FROM notifications
             WHERE tenant_id = ? AND audience = \'staff\' AND (user_id = ? OR (user_id IS NULL AND ? = 1)) AND NOT (type = \'login_admin\' AND dedupe_key LIKE ?)
             ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?'
        );
        $own = 'login:' . $userId . ':%';
        $st->bind_param('iiisii', $tenantId, $userId, $admin, $own, $limit, $offset);
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as &$r) {
            $r['read'] = $r['read_at'] !== null;
        }
        return $rows;
    }

    public function total(int $tenantId, int $userId, bool $isAdmin): int
    {
        $admin = (int)$isAdmin;
        $st = $this->conn->prepare('SELECT COUNT(*) FROM notifications WHERE tenant_id = ? AND audience = \'staff\' AND (user_id = ? OR (user_id IS NULL AND ? = 1)) AND NOT (type = \'login_admin\' AND dedupe_key LIKE ?)');
        $own = 'login:' . $userId . ':%';
        $st->bind_param('iiis', $tenantId, $userId, $admin, $own);
        $st->execute();
        return (int)$st->get_result()->fetch_row()[0];
    }

    public function unreadCount(int $tenantId, int $userId, bool $isAdmin): int
    {
        $admin = (int)$isAdmin;
        $st = $this->conn->prepare('SELECT COUNT(*) FROM notifications WHERE tenant_id = ? AND audience = \'staff\' AND read_at IS NULL AND (user_id = ? OR (user_id IS NULL AND ? = 1)) AND NOT (type = \'login_admin\' AND dedupe_key LIKE ?)');
        $own = 'login:' . $userId . ':%';
        $st->bind_param('iiis', $tenantId, $userId, $admin, $own);
        $st->execute();
        return (int)$st->get_result()->fetch_row()[0];
    }

    /** Marks one visible notification read. False when it is not visible to this user in this tenant (or already read). */
    public function markRead(int $tenantId, int $userId, bool $isAdmin, int $id): bool
    {
        $admin = (int)$isAdmin;
        $st = $this->conn->prepare('UPDATE notifications SET read_at = NOW() WHERE id = ? AND tenant_id = ? AND audience = \'staff\' AND read_at IS NULL AND (user_id = ? OR (user_id IS NULL AND ? = 1)) AND NOT (type = \'login_admin\' AND dedupe_key LIKE ?)');
        $own = 'login:' . $userId . ':%';
        $st->bind_param('iiiis', $id, $tenantId, $userId, $admin, $own);
        $st->execute();
        return $st->affected_rows === 1;
    }

    /** Marks every visible unread notification read; returns how many changed. */
    public function markAllRead(int $tenantId, int $userId, bool $isAdmin): int
    {
        $admin = (int)$isAdmin;
        $st = $this->conn->prepare('UPDATE notifications SET read_at = NOW() WHERE tenant_id = ? AND audience = \'staff\' AND read_at IS NULL AND (user_id = ? OR (user_id IS NULL AND ? = 1)) AND NOT (type = \'login_admin\' AND dedupe_key LIKE ?)');
        $own = 'login:' . $userId . ':%';
        $st->bind_param('iiis', $tenantId, $userId, $admin, $own);
        $st->execute();
        return max(0, $st->affected_rows);
    }

    /** Deletes read notifications older than $days days; returns how many were removed. */
    public function purge(int $tenantId, int $days = 90): int
    {
        $days = max(1, $days);
        $st = $this->conn->prepare('DELETE FROM notifications WHERE tenant_id = ? AND read_at IS NOT NULL AND created_at < (NOW() - INTERVAL ? DAY)');
        $st->bind_param('ii', $tenantId, $days);
        $st->execute();
        $n = max(0, $st->affected_rows);
        // Portal notices nobody opened for six months (inactive accounts) go too; staff unread rows stay.
        $st = $this->conn->prepare("DELETE FROM notifications WHERE tenant_id = ? AND audience IN ('customer','employee') AND read_at IS NULL AND created_at < (NOW() - INTERVAL 180 DAY)");
        $st->bind_param('i', $tenantId);
        $st->execute();
        return $n + max(0, $st->affected_rows);
    }

    /** True when this customer / employee has an active portal account (otherwise nobody could read the notice). */
    private function hasPortalAccount(string $audience, int $tenantId, int $recipientId): bool
    {
        $table = $audience === 'customer' ? 'customer_portal_users' : 'employee_portal_users';
        $col = $audience === 'customer' ? 'party_id' : 'employee_id';
        $st = $this->conn->prepare("SELECT 1 FROM `{$table}` WHERE tenant_id = ? AND `{$col}` = ? AND status = 1 LIMIT 1");
        if (!$st) {
            return false;
        }
        $st->bind_param('ii', $tenantId, $recipientId);
        $st->execute();
        return (bool)$st->get_result()->fetch_row();
    }


    // ---- portal (customer / employee) -----------------------------------------------------------------------

    private function portalAudience(string $audience): bool
    {
        return $audience === 'customer' || $audience === 'employee';
    }

    /** Adds a notification for one customer (recipient = party id) or employee (recipient = employee id). */
    public function notifyPortal(string $audience, int $tenantId, int $recipientId, string $type, string $severity, string $title, string $message, ?string $link = null, ?string $dedupeKey = null): bool
    {
        if (!$this->portalAudience($audience) || $tenantId <= 0 || $recipientId <= 0) {
            return false;
        }
        if (!in_array($severity, self::SEVERITIES, true)) {
            $severity = 'info';
        }
        $title = mb_substr($title, 0, 150);
        $type = mb_substr($type, 0, 40);
        $link = $link !== null ? mb_substr($link, 0, 255) : null;
        $dedupeKey = $dedupeKey !== null ? mb_substr($dedupeKey, 0, 120) : null;
        $st = $this->conn->prepare('INSERT IGNORE INTO notifications (tenant_id, audience, recipient_id, type, severity, title, message, link, dedupe_key) VALUES (?,?,?,?,?,?,?,?,?)');
        if (!$st) {
            error_log('[notifications] ' . $this->conn->error);
            return false;
        }
        $st->bind_param('isissssss', $tenantId, $audience, $recipientId, $type, $severity, $title, $message, $link, $dedupeKey);
        return $st->execute() && $st->affected_rows === 1;
    }

    /** @return array<int,array<string,mixed>> newest first; read = bool */
    public function portalLatest(string $audience, int $tenantId, int $recipientId, int $limit = 10, int $offset = 0): array
    {
        if (!$this->portalAudience($audience)) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $st = $this->conn->prepare(
            'SELECT id, type, severity, title, message, link, created_at, read_at FROM notifications
             WHERE tenant_id = ? AND audience = ? AND recipient_id = ?
             ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?'
        );
        $st->bind_param('isiii', $tenantId, $audience, $recipientId, $limit, $offset);
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as &$r) {
            $r['read'] = $r['read_at'] !== null;
        }
        return $rows;
    }

    public function portalUnreadCount(string $audience, int $tenantId, int $recipientId): int
    {
        if (!$this->portalAudience($audience)) {
            return 0;
        }
        $st = $this->conn->prepare('SELECT COUNT(*) FROM notifications WHERE tenant_id = ? AND audience = ? AND recipient_id = ? AND read_at IS NULL');
        $st->bind_param('isi', $tenantId, $audience, $recipientId);
        $st->execute();
        return (int)$st->get_result()->fetch_row()[0];
    }

    public function portalMarkRead(string $audience, int $tenantId, int $recipientId, int $id): bool
    {
        if (!$this->portalAudience($audience)) {
            return false;
        }
        $st = $this->conn->prepare('UPDATE notifications SET read_at = NOW() WHERE id = ? AND tenant_id = ? AND audience = ? AND recipient_id = ? AND read_at IS NULL');
        $st->bind_param('iisi', $id, $tenantId, $audience, $recipientId);
        $st->execute();
        return $st->affected_rows === 1;
    }

    public function portalMarkAllRead(string $audience, int $tenantId, int $recipientId): int
    {
        if (!$this->portalAudience($audience)) {
            return 0;
        }
        $st = $this->conn->prepare('UPDATE notifications SET read_at = NOW() WHERE tenant_id = ? AND audience = ? AND recipient_id = ? AND read_at IS NULL');
        $st->bind_param('isi', $tenantId, $audience, $recipientId);
        $st->execute();
        return max(0, $st->affected_rows);
    }


    // ---- portal events --------------------------------------------------------------------------------------
    // Links are relative to the portal folder and start with ./ (the bell only follows same-site ./ links).

    /** An invoice became visible to its customer (first time it leaves draft). One notice per invoice. */
    public function invoiceIssued(int $tenantId, int $partyId, int $invoiceId, string $invoiceNo, float $total): void
    {
        if (!$this->hasPortalAccount('customer', $tenantId, $partyId)) {
            return;
        }
        $this->notifyPortal('customer', $tenantId, $partyId, 'invoice_issued', 'info', "New invoice {$invoiceNo}", 'Total ' . number_format($total, 2) . '.', './index.php?invoice_id=' . $invoiceId, 'inv-issued:' . $invoiceId);
    }

    /** A receipt was recorded for the customer. One notice per receipt. */
    public function paymentReceived(int $tenantId, int $partyId, int $paymentId, string $paymentNo, float $amount, string $currency = ''): void
    {
        if (!$this->hasPortalAccount('customer', $tenantId, $partyId)) {
            return;
        }
        $paid = ($currency !== '' ? $currency . ' ' : '') . number_format($amount, 2);
        $this->notifyPortal('customer', $tenantId, $partyId, 'payment_received', 'success', 'Payment received', "We received your payment of {$paid} ({$paymentNo}). Thank you.", './index.php', 'pay-recv:' . $paymentId);
    }

    /** A leave request was approved or rejected (other statuses are ignored). */
    public function leaveDecided(int $tenantId, int $employeeId, int $leaveId, string $status, string $from, string $to): void
    {
        if ($status !== 'approved' && $status !== 'rejected') {
            return;
        }
        if (!$this->hasPortalAccount('employee', $tenantId, $employeeId)) {
            return;
        }
        $range = $from === $to ? $from : "{$from} to {$to}";
        $ok = $status === 'approved';
        $this->notifyPortal('employee', $tenantId, $employeeId, 'leave_' . $status, $ok ? 'success' : 'warning', $ok ? 'Leave approved' : 'Leave declined', "Your leave for {$range} was " . ($ok ? 'approved.' : 'declined.'), './employee_leave.php', "leave:{$leaveId}:{$status}");
    }

    /** Payslips for these payroll rows are now visible to their employees (posted rows only; held runs are skipped). */
    public function payslipsPosted(int $tenantId, array $payrollIds): void
    {
        $ids = array_values(array_filter(array_map('intval', $payrollIds), fn ($i) => $i > 0));
        if ($tenantId <= 0 || !$ids) {
            return;
        }
        $in = implode(',', $ids);
        $q = $this->conn->query("SELECT id, employee_id, salary_month FROM payroll_list WHERE tenant_id = " . (int)$tenantId . " AND status = 'posted' AND id IN ({$in})");
        while ($q && ($r = $q->fetch_assoc())) {
            if (!$this->hasPortalAccount('employee', $tenantId, (int)$r['employee_id'])) {
                continue;
            }
            $this->notifyPortal('employee', $tenantId, (int)$r['employee_id'], 'payslip_posted', 'info', 'New payslip', 'Your payslip for ' . (string)$r['salary_month'] . ' is ready.', './employee_payslips.php?id=' . (int)$r['id'], 'payslip:' . (int)$r['id']);
        }
    }

    /** Runs $fn with a service; a notification failure is logged and never reaches the caller. */
    public static function safely(\mysqli $conn, callable $fn): void
    {
        try {
            $fn(new self($conn));
        } catch (\Throwable $e) {
            error_log('[notifications] ' . $e->getMessage());
        }
    }

    // ---- events ---------------------------------------------------------------------------------------------

    /** A user signed in: one personal notice for them, one for the company admins. */
    public function loginSucceeded(int $tenantId, int $userId, string $username, string $ip): void
    {
        $when = date('d M Y H:i');
        // One notice per user, address and minute, so a double-submitted sign-in does not fill the bell twice.
        $key = 'login:' . $userId . ':' . mb_substr($ip, 0, 45) . ':' . date('YmdHi');
        $this->notify($tenantId, $userId, 'login', 'success', 'You signed in', "Signed in on {$when} from {$ip}.", null, $key);
        $this->notify($tenantId, null, 'login_admin', 'info', 'User signed in', "{$username} signed in on {$when} from {$ip}.", './?page=settings/audit_logs&module=Authentication', $key . ':a');
    }

    /**
     * A sign-in failed for a known account of this tenant (admins only). Pass the account's own id and username
     * (as stored), not what was typed: spelling variants that the database treats as the same account (case,
     * accents) then share one alert. Skipped when the account or tenant is unknown.
     */
    public function loginFailed(int $tenantId, int $userId, string $username, string $ip): void
    {
        if ($tenantId <= 0 || $userId <= 0) {
            return;
        }
        $when = date('d M Y H:i');
        // At most one alert per account per hour, so a password-guessing run cannot flood the table.
        $key = 'login-failed:' . $userId . ':' . date('Y-m-d H');
        $this->notify($tenantId, null, 'login_failed', 'warning', 'Failed sign-in attempt', "Failed sign-in for {$username} on {$when} from {$ip}.", './?page=settings/audit_logs&module=Authentication', $key);
    }

    /**
     * Raises the date-driven alerts for one tenant, at most once per day (the marker is a read row with user_id 0,
     * which no user can see). Overdue and due-within-3-days invoices, plan trouble; then purges old read rows.
     */
    public function runDailyChecks(int $tenantId): void
    {
        if ($tenantId <= 0) {
            return;
        }
        $today = date('Y-m-d');
        $st = $this->conn->prepare("INSERT IGNORE INTO notifications (tenant_id, user_id, type, severity, title, message, dedupe_key, read_at) VALUES (?, 0, 'system', 'info', 'daily check', 'marker', ?, NOW())");
        $key = 'daily-check:' . $today;
        $st->bind_param('is', $tenantId, $key);
        $st->execute();
        if ($st->affected_rows !== 1) {
            return;   // already done today (or another request is doing it right now)
        }

        $soon = date('Y-m-d', strtotime('+3 days'));
        $q = $this->conn->prepare(
            "SELECT i.id, i.invoice_no, i.due_date, i.balance, p.name AS party_name
             FROM invoice_list i LEFT JOIN party_list p ON p.id = i.party_id
             WHERE i.tenant_id = ? AND i.status IN ('unpaid','partially_paid') AND i.balance > 0 AND i.due_date IS NOT NULL AND i.due_date <= ?
             ORDER BY i.due_date ASC LIMIT 200"
        );
        $q->bind_param('is', $tenantId, $soon);
        $q->execute();
        $rows = $q->get_result();
        while ($rows && ($r = $rows->fetch_assoc())) {
            $id = (int)$r['id'];
            $who = (string)($r['party_name'] ?? 'a customer');
            $bal = number_format((float)$r['balance'], 2);
            $link = './?page=invoices/view&id=' . $id;
            // One alert per invoice and state (never one per day): it stays until read, and is not raised again.
            if ($r['due_date'] < $today) {
                $this->notify($tenantId, null, 'invoice_overdue', 'danger', "Invoice {$r['invoice_no']} is overdue", "{$who} owes {$bal}; it was due {$r['due_date']}.", $link, "inv-overdue:{$id}");
            } else {
                $this->notify($tenantId, null, 'invoice_due', 'warning', "Invoice {$r['invoice_no']} is due soon", "{$who} owes {$bal}, due {$r['due_date']}.", $link, "inv-due:{$id}:{$r['due_date']}");
            }
        }

        $t = $this->conn->prepare('SELECT plan_status FROM tenants WHERE id = ?');
        $t->bind_param('i', $tenantId);
        $t->execute();
        $plan = $t->get_result()->fetch_assoc();
        $status = (string)($plan['plan_status'] ?? '');
        if ($status === 'past_due' || $status === 'suspended') {
            $label = str_replace('_', ' ', $status);
            $this->notify($tenantId, null, 'plan', 'danger', "Plan {$label}", "Your plan is {$label}. Please settle the outstanding invoices to avoid interruption.", './?page=billing/my_plan', "plan:{$status}:" . date('Y-m'));
        }

        $this->purge($tenantId);
    }
}
