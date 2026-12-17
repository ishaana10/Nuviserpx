<?php
/**
 * Notification bell endpoint (staff session only).
 *   GET  ?action=list           -> {"unread":N,"items":[...]}   (also runs the once-a-day checks for the tenant)
 *   POST ?action=read&id=N      -> {"ok":bool}                  (CSRF token required)
 *   POST ?action=read_all       -> {"ok":true,"changed":N}      (CSRF token required)
 * The tenant always comes from the session; nothing about it is read from the request.
 */
require_once(__DIR__ . '/../../config.php');

header('Content-Type: application/json');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

$_settings->require_login('json');
if ((int)$_settings->userdata('login_type') !== 1) {   // customer-portal sessions are not staff
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Not available.']);
    exit;
}

$tenantId = (int)$_settings->active_tenant_id();
$userId = (int)$_settings->userdata('id');
$isAdmin = $_settings->is_super_admin() || $_settings->can_access('settings_manage');
$svc = new \App\Services\NotificationService($conn);
$action = (string)($_GET['action'] ?? 'list');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_settings->require_csrf('json');
    if ($action === 'read') {
        echo json_encode(['ok' => $svc->markRead($tenantId, $userId, $isAdmin, \App\Support\Input::int($_GET['id'] ?? $_POST['id'] ?? 0))]);
    } elseif ($action === 'read_all') {
        echo json_encode(['ok' => true, 'changed' => $svc->markAllRead($tenantId, $userId, $isAdmin)]);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
    }
    exit;
}

// Polling must not keep an abandoned tab signed in: PHP refreshes the session's idle clock whenever a request
// ends normally, so this read-only request discards the session without writing it (like session_ping.php).
session_abort();

try {
    $svc->runDailyChecks($tenantId);
} catch (\Throwable $e) {
    error_log('[notifications] ' . $e->getMessage());   // never break the bell because a check failed
}
echo json_encode([
    'ok' => true,
    'unread' => $svc->unreadCount($tenantId, $userId, $isAdmin),
    'items' => $svc->latest($tenantId, $userId, $isAdmin, 10),
]);
