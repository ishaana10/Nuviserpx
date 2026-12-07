<?php
/** An exchange rate is a plain positive number on a real calendar day. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
    public function base_currency($t = null) { return 'FJD'; }
}
[$c, $db] = nv_fresh_db();
$c->query("DELETE FROM currencies WHERE tenant_id = 1 AND code IN ('XQZ')");
$c->query("INSERT INTO currencies (tenant_id, code, name, symbol, exchange_rate, is_default, status) VALUES (1,'XQZ','Test','x',2,0,1)");
$svc = new \App\Services\FxService($c, new SystemSettings());
$st = fn($p) => json_decode($svc->saveRate($p), true)['status'] ?? '';
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM exchange_rates WHERE tenant_id = 1")->fetch_row()[0];
$ok = ['currency_code' => 'XQZ', 'rate_date' => '2026-12-01', 'rate' => '2.25'];
$start = $n();

check('a good rate is saved', $st($ok) === 'success' && $n() === $start + 1);
check('1e3 and 0x10 are refused', $st(['rate' => '1e3'] + $ok) === 'failed' && $st(['rate' => '0x10'] + $ok) === 'failed');
check('thousands separators still work', \App\Services\FxService::cleanRate('1,250.5') === 1250.5);
check('zero, negative and text refused', $st(['rate' => '0'] + $ok) === 'failed' && $st(['rate' => '-1'] + $ok) === 'failed' && $st(['rate' => 'abc'] + $ok) === 'failed');
check('a day that does not exist is refused (31 Feb)', $st(['rate_date' => '2026-02-31'] + $ok) === 'failed' && $n() === $start + 1);
check('a second rate on another day is kept', $st(['rate_date' => '2026-12-02'] + $ok) === 'success' && $n() === $start + 2);
exit($GLOBALS['nv_fail'] ? 1 : 0);
