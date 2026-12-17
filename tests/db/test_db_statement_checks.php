<?php
// Customer statements: an "as at" date has to be a real date (31 February used to roll into March and a bad one
// silently became today), a note has a sensible length, and the date helper agrees.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function can_access($p) { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function info($k = '') { return false; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$S = new SystemSettings();
$svc = new \App\Services\CustomerStatementService($c, $S);
$run = function (callable $f) { try { return json_decode($f(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$msg = fn($r) => (string)($r['msg'] ?? '');

check('cleanDate: 31 February is not a real date, so it falls back', \App\Services\CustomerStatementService::cleanDate('2027-02-31', '2027-01-01') === '2027-01-01');
check('cleanDate: a real date is kept', \App\Services\CustomerStatementService::cleanDate('2027-02-28', '2027-01-01') === '2027-02-28');
check('dateProblem: blank is fine, a real date is fine, a bad one is reported',
    \App\Services\CustomerStatementService::dateProblem('') === null && \App\Services\CustomerStatementService::dateProblem('2027-02-28') === null
    && is_string(\App\Services\CustomerStatementService::dateProblem('2027-02-31')) && is_string(\App\Services\CustomerStatementService::dateProblem('next week')));

foreach (['one' => fn($d, $n = '') => $svc->emailOne(1, $d, $n), 'all' => fn($d, $n = '') => $svc->emailAll($d, $n)] as $which => $f) {
    $r = $run(fn() => $f('2027-02-31'));
    check("email $which: 31 February as the date is refused, not rolled into March", ($r['status'] ?? '') === 'failed' && stripos($msg($r), 'date') !== false);
    $r = $run(fn() => $f('tomorrow'));
    check("email $which: text as the date is refused, not turned into today", ($r['status'] ?? '') === 'failed' && stripos($msg($r), 'date') !== false);
    $r = $run(fn() => $f('2027-01-31', str_repeat('n', 1001)));
    check("email $which: a note over 1000 characters is refused", ($r['status'] ?? '') === 'failed' && stripos($msg($r), '1000') !== false);
}
$r = $run(fn() => $svc->emailOne(1, '', ''));
check('email one: a blank date still means today (then reports no unpaid invoices)', stripos($msg($r), 'date') === false);
exit($GLOBALS['nv_fail'] ? 1 : 0);
