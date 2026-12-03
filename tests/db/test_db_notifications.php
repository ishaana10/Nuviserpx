<?php
// Notifications: tenant isolation, admin-only rows, personal rows, dedupe, mark read, purge.
require __DIR__ . '/_harness.php';
use App\Services\NotificationService;

[$c, $db] = nv_fresh_db();
$n = new NotificationService($c);

check('table exists', $c->query("SHOW TABLES LIKE 'notifications'")->num_rows === 1);

// Tenant isolation
$n->notify(1, null, 'test', 'info', 'T1 admin', 'only tenant one');
check('tenant 1 admin sees it', $n->unreadCount(1, 10, true) === 1);
check('tenant 2 admin does not see it', $n->unreadCount(2, 10, true) === 0 && $n->latest(2, 10, true) === []);

// Admin-only vs personal
check('non-admin does not see admin row', $n->unreadCount(1, 10, false) === 0);
$n->notify(1, 10, 'login', 'success', 'Personal', 'for user 10');
check('owner sees personal row', $n->unreadCount(1, 10, false) === 1);
check('another user does not see it', $n->unreadCount(1, 11, false) === 0);
check('an admin who is not the owner does not see it either', $n->unreadCount(1, 11, true) === 1 /* only the admin row */);
check('owner as admin sees both', $n->unreadCount(1, 10, true) === 2);

// Dedupe
check('first dedupe insert succeeds', $n->notify(1, null, 'inv', 'warning', 'Overdue', 'x', null, 'inv:1:2026-12-03') === true);
check('second dedupe insert is refused', $n->notify(1, null, 'inv', 'warning', 'Overdue', 'x', null, 'inv:1:2026-12-03') === false);
check('same key in another tenant is allowed', $n->notify(2, null, 'inv', 'warning', 'Overdue', 'x', null, 'inv:1:2026-12-03') === true);
check('only one deduped row in tenant 1', (int)$c->query("SELECT COUNT(*) FROM notifications WHERE tenant_id=1 AND dedupe_key='inv:1:2026-12-03'")->fetch_row()[0] === 1);

// Mark read
$items = $n->latest(1, 10, true);
$id = (int)$items[0]['id'];
check('markRead on another tenant fails', $n->markRead(2, 10, true, $id) === false);
check('row stays unread after cross-tenant attempt', (int)$c->query("SELECT COUNT(*) FROM notifications WHERE id=$id AND read_at IS NULL")->fetch_row()[0] === 1);
check('non-admin cannot mark an admin row read', ($adminRow = (int)$c->query("SELECT id FROM notifications WHERE tenant_id=1 AND user_id IS NULL LIMIT 1")->fetch_row()[0]) > 0 && $n->markRead(1, 10, false, $adminRow) === false);
check('markRead on own visible row works', $n->markRead(1, 10, true, $id) === true);
check('markAllRead returns how many changed', $n->markAllRead(1, 10, true) === 2);
check('nothing unread afterwards', $n->unreadCount(1, 10, true) === 0);

// Purge: only read rows older than 90 days
$c->query("INSERT INTO notifications (tenant_id,user_id,type,severity,title,message,created_at,read_at) VALUES (1,NULL,'t','info','old read','m',NOW() - INTERVAL 100 DAY, NOW() - INTERVAL 99 DAY)");
$c->query("INSERT INTO notifications (tenant_id,user_id,type,severity,title,message,created_at) VALUES (1,NULL,'t','info','old unread','m',NOW() - INTERVAL 100 DAY)");
check('purge removes only the old read row', $n->purge(1, 90) === 1 && (int)$c->query("SELECT COUNT(*) FROM notifications WHERE title='old unread'")->fetch_row()[0] === 1);

// Text is stored verbatim (escaping is the view's job)
$n->notify(1, null, 'x', 'info', 'A<b>', "O'Brien <script>alert(1)</script>");
check('html is stored raw', (int)$c->query("SELECT COUNT(*) FROM notifications WHERE message LIKE '%<script>%'")->fetch_row()[0] === 1);

nv_done();
