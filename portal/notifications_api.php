<?php
/**
 * Notification bell endpoint for the customer and employee portals.
 *   GET  ?portal=customer|employee&action=list       -> {"ok":true,"unread":N,"items":[...]}
 *   POST ?portal=...&action=read&id=N                -> {"ok":bool}               (CSRF token required)
 *   POST ?portal=...&action=read_all                 -> {"ok":true,"changed":N}   (CSRF token required)
 * Who is asking, and for which company, comes from the portal session only; nothing about identity is read from the request.
 */
require_once(__DIR__ . '/../config.php');

header('Content-Type: application/json');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

$who = \App\Support\PortalNotifyAuth::identity($conn, (string)($_GET['portal'] ?? ''));
if ($who === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'msg' => 'Please sign in again.']);
    exit;
}

$svc = new \App\Services\NotificationService($conn);
$action = (string)($_GET['action'] ?? 'list');
[$aud, $tenantId, $rid] = [$who['audience'], $who['tenant_id'], $who['recipient_id']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_settings->require_csrf('json');
    if ($who['preview']) {   // an administrator previewing a customer's portal looks, never changes
        echo json_encode(['ok' => false, 'msg' => 'Preview is read-only.']);
        exit;
    }
    if ($action === 'read') {
        echo json_encode(['ok' => $svc->portalMarkRead($aud, $tenantId, $rid, \App\Support\Input::int($_GET['id'] ?? $_POST['id'] ?? 0))]);
    } elseif ($action === 'read_all') {
        echo json_encode(['ok' => true, 'changed' => $svc->portalMarkAllRead($aud, $tenantId, $rid)]);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
    }
    exit;
}

// Polling must not keep an abandoned tab signed in: PHP refreshes the session's idle clock whenever a request
// ends normally, so this read-only request discards the session without writing it.
session_abort();

echo json_encode([
    'ok' => true,
    'unread' => $svc->portalUnreadCount($aud, $tenantId, $rid),
    'items' => $svc->portalLatest($aud, $tenantId, $rid, 10),
]);
