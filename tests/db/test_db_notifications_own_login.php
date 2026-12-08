<?php
// An admin who signs in sees one notice about it, not two; other admins still see the company-wide one.
require __DIR__ . '/_harness.php';
use App\Services\NotificationService;
[$c, $db] = nv_fresh_db();
$c->query('SET FOREIGN_KEY_CHECKS=0');
$n = new NotificationService($c);
$n->loginSucceeded(1, 7, 'sera', '10.0.0.5');
check('the admin who signed in sees one unread notice', $n->unreadCount(1, 7, true) === 1);
check('and it is the personal one', array_column($n->latest(1, 7, true), 'title') === ['You signed in']);
check('the total matches', $n->total(1, 7, true) === 1);
check('a different admin still sees the company-wide notice', $n->unreadCount(1, 8, true) === 1 && array_column($n->latest(1, 8, true), 'title') === ['User signed in']);
check('a user id that only starts with the same digit is not hidden (user 70 vs 7)', (function () use ($n) { $n->loginSucceeded(1, 70, 'tui', '10.0.0.6'); return $n->unreadCount(1, 7, true) === 2; })());
check('mark all read changes only what the admin could see', $n->markAllRead(1, 7, true) === 2);
exit($GLOBALS['nv_fail'] ? 1 : 0);
