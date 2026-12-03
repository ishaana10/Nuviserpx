<?php
/**
 * The Employee Portal builds a PortalSettings around the request's own database connection. Freeing it (every leave
 * request does, when its service goes out of scope) must not close that connection: Master closes it at the end of the
 * request, and a second close raised an Error that turned a correct answer into an HTTP 500.
 */
require __DIR__ . '/_harness.php';
if (!defined('base_url')) define('base_url', 'http://localhost/');
[$sv, $su, $sp] = nv_db_server();
[$c, $db] = nv_fresh_db();
foreach (['DB_SERVER' => $sv, 'DB_USERNAME' => $su, 'DB_PASSWORD' => $sp, 'DB_NAME' => $db] as $k => $v) { if (!defined($k)) define($k, $v); }

(function () use ($c) {
    $s = new \App\Support\PortalSettings($c, 1, 1);
    unset($s);
})();
check('connection still open after PortalSettings is freed', alive($c));

(function () use ($c) {
    $svc = new \App\Services\PortalLeaveService($c, 1, 1);
    $svc->preview(['leave_type' => 'paid', 'start_date' => date('Y-m-d', strtotime('+10 days')), 'end_date' => date('Y-m-d', strtotime('+12 days'))]);
})();
check('connection still open after a leave preview', alive($c));

// The base destructor must also never throw if the connection is already gone.
$d = new class extends DBConnection { public function __construct() {} };
$d->conn = new mysqli(...array_merge(nv_db_server(), [$db]));
$d->conn->close();
$threw = false;
try { $d->__destruct(); } catch (\Throwable $e) { $threw = true; }
check('closing an already closed connection does not throw', !$threw);

nv_done();

function alive(mysqli $c): bool { try { return @$c->ping() === true; } catch (\Throwable $e) { return false; } }
