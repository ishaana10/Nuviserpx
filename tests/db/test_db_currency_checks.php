<?php
/** A currency needs a real code (3 letters), name and symbol, a positive plain-number rate, and a code this company does not already have. */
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
$svc = new \App\Services\CurrencyService($c, new SystemSettings());
$save = function (array $p) use ($svc) { $_POST = $p; return json_decode($svc->save_currency(), true)['status'] ?? ''; };
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM currencies WHERE tenant_id = 1")->fetch_row()[0];
$start = $n();
$ok = ['code' => 'xqz', 'name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => '2.2'];

check('spaces-only name refused', $save(['name' => '  '] + $ok) === 'failed' && $n() === $start);
check('spaces-only symbol refused', $save(['symbol' => ' '] + $ok) === 'failed' && $n() === $start);
check('a code that is not 3 letters refused', $save(['code' => 'US1'] + $ok) === 'failed' && $save(['code' => 'DOLLAR'] + $ok) === 'failed' && $n() === $start);
check('rate 0 refused, not silently turned into 1', $save(['exchange_rate' => '0'] + $ok) === 'failed' && $n() === $start);
check('negative, text and 1e3 rates refused', $save(['exchange_rate' => '-2'] + $ok) === 'failed' && $save(['exchange_rate' => 'abc'] + $ok) === 'failed' && $save(['exchange_rate' => '1e3'] + $ok) === 'failed' && $n() === $start);
check('a valid currency is saved, code upper-cased', $save($ok) === 'success' && $n() === $start + 1 && $c->query("SELECT COUNT(*) FROM currencies WHERE code='XQZ' AND tenant_id=1")->fetch_row()[0] == 1);
check('the same code again is refused (any case, spaces)', $save([' XQZ ', 'name' => 'Other'] + ['code' => ' xqz '] + $ok) === 'failed' && $n() === $start + 1);
$id = (int)$c->query("SELECT id FROM currencies WHERE code='XQZ' AND tenant_id=1")->fetch_row()[0];
check('editing a currency under its own code still works', $save(['id' => (string)$id, 'exchange_rate' => '2.25'] + $ok) === 'success');
check('a blank rate still defaults to 1', $save(['code' => 'XQY', 'name' => 'Test Two', 'symbol' => 'E', 'exchange_rate' => '']) === 'success');
exit($GLOBALS['nv_fail'] ? 1 : 0);
