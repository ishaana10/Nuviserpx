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
             WHERE tenant_id = ? AND (user_id = ? OR (user_id IS NULL AND ? = 1))
             ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?'
        );
        $st->bind_param('iiiii', $tenantId, $userId, $admin, $limit, $offset);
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
        $st = $this->conn->prepare('SELECT COUNT(*) FROM notifications WHERE tenant_id = ? AND (user_id = ? OR (user_id IS NULL AND ? = 1))');
        $st->bind_param('iii', $tenantId, $userId, $admin);
        $st->execute();
        return (int)$st->get_result()->fetch_row()[0];
    }

    public function unreadCount(int $tenantId, int $userId, bool $isAdmin): int
    {
        $admin = (int)$isAdmin;
        $st = $this->conn->prepare('SELECT COUNT(*) FROM notifications WHERE tenant_id = ? AND read_at IS NULL AND (user_id = ? OR (user_id IS NULL AND ? = 1))');
        $st->bind_param('iii', $tenantId, $userId, $admin);
        $st->execute();
        return (int)$st->get_result()->fetch_row()[0];
    }

    /** Marks one visible notification read. False when it is not visible to this user in this tenant (or already read). */
    public function markRead(int $tenantId, int $userId, bool $isAdmin, int $id): bool
    {
        $admin = (int)$isAdmin;
        $st = $this->conn->prepare('UPDATE notifications SET read_at = NOW() WHERE id = ? AND tenant_id = ? AND read_at IS NULL AND (user_id = ? OR (user_id IS NULL AND ? = 1))');
        $st->bind_param('iiii', $id, $tenantId, $userId, $admin);
        $st->execute();
        return $st->affected_rows === 1;
    }

    /** Marks every visible unread notification read; returns how many changed. */
    public function markAllRead(int $tenantId, int $userId, bool $isAdmin): int
    {
        $admin = (int)$isAdmin;
        $st = $this->conn->prepare('UPDATE notifications SET read_at = NOW() WHERE tenant_id = ? AND read_at IS NULL AND (user_id = ? OR (user_id IS NULL AND ? = 1))');
        $st->bind_param('iii', $tenantId, $userId, $admin);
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
        return max(0, $st->affected_rows);
    }
}
