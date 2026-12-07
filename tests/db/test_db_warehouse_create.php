<?php
// Adding a warehouse: the name is required (spaces do not count), trimmed, and not a repeat of one the company already has.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
use App\Services\WarehouseStockService;
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$svc = new WarehouseStockService($c, new SystemSettings());
check('create exists', method_exists($svc, 'create'));
$j = fn($x) => json_decode($x, true);
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM warehouses WHERE tenant_id = 1")->fetch_row()[0];

check('a name of only spaces is refused', ($j($svc->create('   ', ''))['status'] ?? '') === 'failed' && $n() === 0);
check('an empty name is refused', ($j($svc->create('', ''))['status'] ?? '') === 'failed' && $n() === 0);
$r = $j($svc->create('  Suva Depot  ', ' Walu Bay '));
check('a good warehouse is created', ($r['status'] ?? '') === 'success' && $n() === 1);
check('the name and place are saved trimmed', $c->query("SELECT CONCAT(name,'|',location) FROM warehouses WHERE tenant_id=1")->fetch_row()[0] === 'Suva Depot|Walu Bay');
check('the same name again is refused', ($j($svc->create('Suva Depot', ''))['status'] ?? '') === 'failed' && $n() === 1);
check('a repeat in other letter case is refused', ($j($svc->create('suva depot', ''))['status'] ?? '') === 'failed' && $n() === 1);
check('the built-in main warehouse name is refused', ($j($svc->create('Main / Unassigned', ''))['status'] ?? '') === 'failed' && $n() === 1);
$c->query("INSERT INTO warehouses (tenant_id, name, location, status) VALUES (2, 'Lautoka Store', '', 1)");
check('another company may use a name this one does not have', ($j($svc->create('Lautoka Store', ''))['status'] ?? '') === 'success');
exit($GLOBALS['nv_fail'] ? 1 : 0);
