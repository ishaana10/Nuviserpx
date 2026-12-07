<?php
/** A tax rate is a plain number (1e1 is a typo, not 10), and its name cannot repeat another by capitals or stray spaces. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : ($k === 'type' ? 1 : null); }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
}
[$c, $db] = nv_fresh_db();
$c->query("ALTER TABLE tax_codes MODIFY `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL");
$svc = new \App\Services\TaxService($c, new SystemSettings());
$st = fn($j) => json_decode($j, true)['status'] ?? '';
$T = '\App\Services\TaxService';

check('plain rates are accepted', $T::cleanRate('15') === 15.0 && $T::cleanRate(' 7.5 ') === 7.5 && $T::cleanRate('.5') === 0.5 && $T::cleanRate('0') === 0.0);
check('scientific notation is refused', $T::cleanRate('1e1') === null && $T::cleanRate('5E0') === null);
check('hex, signs and junk are refused', $T::cleanRate('0x10') === null && $T::cleanRate('+5') === null && $T::cleanRate('-1') === null && $T::cleanRate('101') === null && $T::cleanRate('abc') === null);

check('a new rate is accepted', $st($svc->saveCode(['name' => 'Hotel Levy', 'rate' => '10'])) === 'success');
check('same name in other capitals is refused', $st($svc->saveCode(['name' => 'hotel levy', 'rate' => '10'])) === 'failed');
check('same name with spaces is refused', $st($svc->saveCode(['name' => '  HOTEL LEVY ', 'rate' => '10'])) === 'failed');
$id = (int)$c->query("SELECT id FROM tax_codes WHERE name='Hotel Levy' AND tenant_id=1")->fetch_row()[0];
check('a rate can be saved again under its own name', $st($svc->saveCode(['id' => $id, 'name' => 'HOTEL LEVY', 'rate' => '12'])) === 'success');
exit($GLOBALS['nv_fail'] ? 1 : 0);
