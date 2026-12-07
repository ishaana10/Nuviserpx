<?php
/** A role needs a real name (spaces do not count), saved trimmed, and cannot repeat one this company already has. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function can_access($p) { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
$svc = new \App\Services\RoleService($c, new SystemSettings());
$res = fn($j) => json_decode($j, true);
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM roles WHERE tenant_id = 1")->fetch_row()[0];
$start = $n();

check('a name of only spaces is refused', ($res($svc->saveRole(['name' => '   ', 'permissions' => []]))['status'] ?? '') === 'failed' && $n() === $start);
check('no name at all is refused', ($res($svc->saveRole(['permissions' => []]))['status'] ?? '') === 'failed' && $n() === $start);
check('a real name is accepted', ($res($svc->saveRole(['name' => '  Cashier  ', 'permissions' => []]))['status'] ?? '') === 'success' && $n() === $start + 1);
check('and saved trimmed', $c->query("SELECT COUNT(*) FROM roles WHERE name='Cashier' AND tenant_id=1")->fetch_row()[0] == 1);
check('the same name again is refused', ($res($svc->saveRole(['name' => 'Cashier', 'permissions' => []]))['status'] ?? '') === 'failed' && $n() === $start + 1);
check('and so is the same name with spaces around it', ($res($svc->saveRole(['name' => ' cashier ', 'permissions' => []]))['status'] ?? '') === 'failed' && $n() === $start + 1);
$id = (int)$c->query("SELECT id FROM roles WHERE name='Cashier' AND tenant_id=1")->fetch_row()[0];
check('renaming a role to spaces is refused and keeps its name', ($res($svc->saveRole(['id' => $id, 'name' => ' ', 'permissions' => []]))['status'] ?? '') === 'failed' && $c->query("SELECT name FROM roles WHERE id=$id")->fetch_row()[0] === 'Cashier');
exit($GLOBALS['nv_fail'] ? 1 : 0);
