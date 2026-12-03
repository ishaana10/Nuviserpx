<?php
// Fixes found while click-testing the demo as owner / finance / HR / salesperson.
require __DIR__ . '/_harness.php';
[$c] = nv_fresh_db();
$n = new App\Services\NotificationService($c);

// 1. A double-submitted sign-in must not fill the bell twice.
$n->loginSucceeded(1, 5, 'demo', '10.0.0.1');
$n->loginSucceeded(1, 5, 'demo', '10.0.0.1');
$rows = (int)$c->query("SELECT COUNT(*) FROM notifications WHERE type IN ('login','login_admin')")->fetch_row()[0];
check('same user, same address, same minute: two notices, not four', $rows === 2);
$n->loginSucceeded(1, 5, 'demo', '10.0.0.2');
$rows = (int)$c->query("SELECT COUNT(*) FROM notifications WHERE type IN ('login','login_admin')")->fetch_row()[0];
check('a sign-in from another address is still announced', $rows === 4);

// 2. A receipt saved without allocations says so instead of claiming it was allocated.
check('nothing allocated: the message names the unapplied amount', strpos(App\Services\PaymentService::unallocatedNote(500.0, []), '500.00') !== false);
check('partly allocated: the message names what is left', strpos(App\Services\PaymentService::unallocatedNote(500.0, [1 => 300.0]), '200.00') !== false);
check('fully allocated: no note', App\Services\PaymentService::unallocatedNote(500.0, [1 => 500.0]) === '');

nv_done();
