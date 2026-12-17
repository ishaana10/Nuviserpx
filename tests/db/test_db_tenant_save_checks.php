<?php
/** Saving a company needs a real name and code (unique in any letters), a valid email, a listed status, and an id that exists. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return 1; }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$svc = new \App\Services\TenantService($c, new SystemSettings());
$j = fn($s) => json_decode($s, true);
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM tenants WHERE delete_flag = 0")->fetch_row()[0];
$admin = ['admin_firstname' => 'Ana', 'admin_lastname' => 'Tui', 'admin_email' => 'ana@acme.fj', 'admin_username' => 'anatui', 'admin_password' => 'Harbour#2026'];
$new = fn(array $o) => $j($svc->saveTenant($o + ['tenant_code' => 'ACME-01', 'name' => 'Acme Ltd', 'email' => 'info@acme.fj', 'status' => '1'] + $admin));
$base = $n();
check('a good company is saved', ($new([])['status'] ?? '') === 'success' && $n() === $base + 1);
$after = $n();
check('a space-only name is refused', ($new(['name' => '   ', 'tenant_code' => 'ACME-02', 'admin_username' => 'u2', 'admin_email' => 'u2@x.fj'])['status'] ?? '') === 'failed' && $n() === $after);
check('a space-only code is refused', ($new(['tenant_code' => '  ', 'admin_username' => 'u3', 'admin_email' => 'u3@x.fj'])['status'] ?? '') === 'failed' && $n() === $after);
check('a code with spaces or symbols is refused', ($new(['tenant_code' => 'AC ME<1>', 'admin_username' => 'u4', 'admin_email' => 'u4@x.fj'])['status'] ?? '') === 'failed' && $n() === $after);
check('the same code in other letters is refused', ($new(['tenant_code' => ' acme-01 ', 'admin_username' => 'u5', 'admin_email' => 'u5@x.fj'])['status'] ?? '') === 'failed' && $n() === $after);
check('a bad email is refused', ($new(['tenant_code' => 'ACME-03', 'email' => 'not-an-email', 'admin_username' => 'u6', 'admin_email' => 'u6@x.fj'])['status'] ?? '') === 'failed' && $n() === $after);
check('an unlisted status is refused', ($new(['tenant_code' => 'ACME-04', 'status' => '7', 'admin_username' => 'u7', 'admin_email' => 'u7@x.fj'])['status'] ?? '') === 'failed' && $n() === $after);
$id = (int)$c->query("SELECT id FROM tenants WHERE tenant_code='ACME-01'")->fetch_row()[0];
check('editing an existing company works', ($j($svc->saveTenant(['id' => $id, 'tenant_code' => 'ACME-01', 'name' => 'Acme Renamed', 'status' => '1']))['status'] ?? '') === 'success');
check('a company can be saved again with its own code (not a duplicate of itself)', ($j($svc->saveTenant(['id' => $id, 'tenant_code' => 'acme-01', 'name' => 'Acme Renamed', 'status' => '0']))['status'] ?? '') === 'success');
check('editing a company that does not exist is refused', ($j($svc->saveTenant(['id' => 99999, 'tenant_code' => 'GHOST', 'name' => 'Ghost', 'status' => '1']))['status'] ?? '') === 'failed');
check('deleting a company that does not exist is refused', ($j($svc->deleteTenant(99999))['status'] ?? '') === 'failed');

// Lists, over-long text and a missing id must not change or create anything.
$nameOf = fn(int $i) => (string)$c->query("SELECT name FROM tenants WHERE id = $i")->fetch_row()[0];
$one = $nameOf(1);
check('a list as the id does not edit company 1', ($j($svc->saveTenant(['id' => ['2'], 'tenant_code' => 'TNT-001', 'name' => 'Hijacked', 'status' => '1']))['status'] ?? '') === 'failed' && $nameOf(1) === $one);
check('a list as the name is refused', ($j($svc->saveTenant(['id' => $id, 'name' => ['x'], 'tenant_code' => 'ACME-01']))['status'] ?? '') === 'failed');
check('a list as the status is refused', ($j($svc->saveTenant(['id' => $id, 'tenant_code' => 'ACME-01', 'name' => 'Acme Renamed', 'status' => ['1']]))['status'] ?? '') === 'failed');
check('a list as the modules tick is refused', ($j($svc->saveTenant(['id' => $id, 'tenant_code' => 'ACME-01', 'name' => 'Acme Renamed', 'modules_submitted' => ['1']]))['status'] ?? '') === 'failed');
$owners = fn() => (int)$c->query("SELECT COUNT(*) FROM tenants WHERE is_platform_owner = 1")->fetch_row()[0];
$o0 = $owners();
check('a list as the billing owner tick is refused and changes nothing', ($j($svc->saveTenant(['id' => $id, 'tenant_code' => 'ACME-01', 'name' => 'Acme Renamed', 'owner_submitted' => '1', 'is_platform_owner' => ['1']]))['status'] ?? '') === 'failed' && $owners() === $o0);
check('an email over 150 characters is refused', ($j($svc->saveTenant(['id' => $id, 'tenant_code' => 'ACME-01', 'name' => 'Acme Renamed', 'email' => str_repeat('a', 145) . '@x.fj']))['status'] ?? '') === 'failed');
check('an address over 1000 characters is refused, not cut', ($j($svc->saveTenant(['id' => $id, 'tenant_code' => 'ACME-01', 'name' => 'Acme Renamed', 'address' => str_repeat('a', 1001)]))['status'] ?? '') === 'failed');
check('a name of exactly 150 characters saves', ($j($svc->saveTenant(['id' => $id, 'tenant_code' => 'ACME-01', 'name' => str_repeat('n', 150), 'status' => '1']))['status'] ?? '') === 'success');
check('a list as the id of a delete is not read as company 1', ($j($svc->deleteTenant(\App\Support\Input::int(['1'])))['status'] ?? '') === 'failed' && (int)$c->query("SELECT delete_flag FROM tenants WHERE id = 1")->fetch_row()[0] === 0);
exit($GLOBALS['nv_fail'] ? 1 : 0);
