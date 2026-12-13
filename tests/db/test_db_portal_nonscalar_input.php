<?php
// Public customer-portal forms must answer "failed" (not crash with a 500) when a field arrives as a list, e.g. email[]=a.
require __DIR__ . '/_harness.php';
define('base_url', 'http://portal.test/');
class SystemSettings { public function active_tenant_id() { return 1; } }
[$c, $db] = nv_fresh_db();
$svc = new \App\Services\CustomerPortalService($c, new SystemSettings());
$run = function (string $m, array $p) use ($svc) {
    $_POST = $p;
    try { return json_decode($svc->$m(), true)['status'] ?? 'no-status'; } catch (\Throwable $e) { return 'CRASH ' . get_class($e); }
};
check('login with email as a list is refused', $run('customer_login', ['email' => ['a'], 'password' => 'b']) === 'failed');
check('login with password as a list is refused', $run('customer_login', ['email' => 'nobody@example.com', 'password' => ['b']]) === 'failed');
check('activation with token as a list is refused', $run('customer_register', ['token' => ['x'], 'password' => 'Passw0rd1', 'confirm_password' => 'Passw0rd1']) === 'failed');
check('activation with password as a list is refused', $run('customer_register', ['token' => 'x', 'password' => ['Passw0rd1']]) === 'failed');
check('activation with confirmation as a list is refused', $run('customer_register', ['token' => 'x', 'password' => 'Passw0rd1', 'confirm_password' => ['Passw0rd1']]) === 'failed');
check('reset with password as a list is refused', $run('customer_reset_password', ['token' => 'x', 'password' => ['Passw0rd1'], 'confirm_password' => 'Passw0rd1']) === 'failed');
check('forgot with email as a list is refused', $run('customer_forgot_password', ['email' => ['a@b.co']]) === 'failed');
exit($GLOBALS['nv_fail'] ? 1 : 0);
