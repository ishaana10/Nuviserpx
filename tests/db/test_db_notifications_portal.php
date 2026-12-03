<?php
// Portal notifications: customer/employee audiences are isolated from each other, from staff, and across tenants.
require __DIR__ . '/_harness.php';
use App\Services\NotificationService;

[$c, $db] = nv_fresh_db();
$n = new NotificationService($c);

check('audience column exists', $c->query("SHOW COLUMNS FROM notifications LIKE 'audience'")->num_rows === 1);
check('recipient_id column exists', $c->query("SHOW COLUMNS FROM notifications LIKE 'recipient_id'")->num_rows === 1);

check('customer notice created', $n->notifyPortal('customer', 1, 5, 'invoice', 'info', 'Invoice A', 'msg', 'portal/index.php', 'k1') === true);
check('own unread count', $n->portalUnreadCount('customer', 1, 5) === 1);
check('own latest has the row', count($n->portalLatest('customer', 1, 5)) === 1 && $n->portalLatest('customer', 1, 5)[0]['title'] === 'Invoice A');
check('other customer (same tenant) sees none', $n->portalUnreadCount('customer', 1, 6) === 0 && $n->portalLatest('customer', 1, 6) === []);
check('employee with same numeric id sees none', $n->portalUnreadCount('employee', 1, 5) === 0 && $n->portalLatest('employee', 1, 5) === []);
check('other tenant same id sees none', $n->portalUnreadCount('customer', 2, 5) === 0);
check('staff admin sees none', $n->unreadCount(1, 10, true) === 0 && $n->latest(1, 10, true) === [] && $n->total(1, 10, true) === 0);
check('staff user with id 5 sees none', $n->unreadCount(1, 5, false) === 0);

$n->notify(1, null, 'x', 'info', 'Staff admin', 'm');
$n->notify(1, 5, 'x', 'info', 'Staff personal', 'm');
check('portal sees no staff rows', $n->portalUnreadCount('customer', 1, 5) === 1 && $n->portalUnreadCount('employee', 1, 5) === 0);
check('staff counts exclude portal rows', $n->unreadCount(1, 5, true) === 2);

check('invalid audience refused', $n->notifyPortal('staff', 1, 5, 't', 'info', 'x', 'm') === false && $n->notifyPortal('bogus', 1, 5, 't', 'info', 'x', 'm') === false);
check('invalid audience reads empty', $n->portalLatest('staff', 1, 5) === [] && $n->portalUnreadCount('staff', 1, 5) === 0);
check('recipient 0 refused', $n->notifyPortal('customer', 1, 0, 't', 'info', 'x', 'm') === false);

check('dedupe second insert refused', $n->notifyPortal('customer', 1, 5, 'invoice', 'info', 'Invoice A', 'msg', null, 'k1') === false);

$id = (int)$n->portalLatest('customer', 1, 5)[0]['id'];
check('other recipient cannot mark read', $n->portalMarkRead('customer', 1, 6, $id) === false);
check('other audience cannot mark read', $n->portalMarkRead('employee', 1, 5, $id) === false);
check('other tenant cannot mark read', $n->portalMarkRead('customer', 2, 5, $id) === false);
check('staff markRead cannot touch portal row', $n->markRead(1, 5, true, $id) === false);
check('row still unread', $n->portalUnreadCount('customer', 1, 5) === 1);
check('owner marks read', $n->portalMarkRead('customer', 1, 5, $id) === true && $n->portalUnreadCount('customer', 1, 5) === 0);

$n->notifyPortal('customer', 1, 5, 'p', 'info', 'P1', 'm', null, 'k2');
$n->notifyPortal('customer', 1, 6, 'p', 'info', 'P2', 'm', null, 'k3');
check('markAll affects only the owner', $n->portalMarkAllRead('customer', 1, 5) === 1 && $n->portalUnreadCount('customer', 1, 6) === 1);
check('staff markAllRead does not touch portal rows', $n->markAllRead(1, 5, true) === 2 && $n->portalUnreadCount('customer', 1, 6) === 1);

nv_done();
