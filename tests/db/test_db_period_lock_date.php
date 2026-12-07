<?php
/** The books can only be closed up to a real calendar day, typed as a plain date. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
}
[$c, $db] = nv_fresh_db();
$svc = new \App\Services\PeriodLockService($c, new SystemSettings());
$st = fn($d) => json_decode($svc->setLock($d, 'test'), true)['status'] ?? '';
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM period_locks WHERE tenant_id = 1")->fetch_row()[0];
$start = $n();

check('31 Feb is refused', $st('2026-02-31') === 'failed' && $n() === $start);
check('trailing junk is refused', $st('2026-01-31abc') === 'failed' && $st('2026-01-31 99') === 'failed' && $n() === $start);
check('a real past day is accepted', $st('2026-01-31') === 'success' && $n() === $start + 1);
check('the same day again says it is already closed', $st('2026-01-31') === 'failed');
check('a future day is refused', $st(date('Y-m-d', strtotime('+3 days'))) === 'failed');
check('blank reopens the books', $st('') === 'success');
exit($GLOBALS['nv_fail'] ? 1 : 0);
