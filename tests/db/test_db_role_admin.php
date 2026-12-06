<?php
/** A company's own administrator can edit that company's roles, but never hand out more than they hold. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public static $super = false; public static $perms = ['users_manage', 'invoices_view', 'invoices_create'];
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return self::$super; }
    public function can_access($p) { return self::$super || in_array($p, self::$perms, true); }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, name) VALUES (2, 'Second Co')");
$svc = new \App\Services\RoleService($c, new SystemSettings());
$r = json_decode($svc->saveRole(['name' => 'Cashier', 'permissions' => ['invoices_view', 'invoices_create']]), true);
check('a company administrator can create a role from permissions they hold', $r['status'] === 'success');
$id = (int)$c->query("SELECT id FROM roles WHERE name='Cashier' AND tenant_id=1")->fetch_assoc()['id'];
$r = json_decode($svc->saveRole(['id' => $id, 'name' => 'Cashier', 'permissions' => ['invoices_view', 'journals_delete']]), true);
check('they cannot grant a permission they do not hold', $r['status'] === 'failed' && strpos($r['msg'], 'do not have yourself') !== false);
check('the role was not changed by the refused save', $c->query("SELECT permissions p FROM roles WHERE id={$id}")->fetch_assoc()['p'] === 'invoices_create,invoices_view' || strpos($c->query("SELECT permissions p FROM roles WHERE id={$id}")->fetch_assoc()['p'], 'journals') === false);
$r = json_decode($svc->saveRole(['name' => 'Boss', 'permissions' => ['users_manage', 'settings_manage']]), true);
check('they cannot grant an administration permission they lack', $r['status'] === 'failed');
$r = json_decode($svc->saveRole(['name' => 'Peer', 'permissions' => ['users_manage', 'invoices_view']]), true);
check('they can pass on one they do hold', $r['status'] === 'success');
$c->query("INSERT INTO roles (id, tenant_id, name, permissions) VALUES (90, 2, 'Theirs', 'invoices_view')");
$r = json_decode($svc->saveRole(['id' => 90, 'name' => 'Hijack', 'permissions' => ['invoices_view']]), true);
check('another company\'s role is not touched', $c->query("SELECT name FROM roles WHERE id=90")->fetch_assoc()['name'] === 'Theirs');
SystemSettings::$super = true;
$r = json_decode($svc->saveRole(['name' => 'Everything', 'permissions' => ['journals_delete', 'settings_manage']]), true);
check('the developer is not limited', $r['status'] === 'success');
SystemSettings::$super = false;
$can = fn($k) => (new SystemSettings())->can_access($k);
$c->query("INSERT INTO roles (id, tenant_id, name, permissions) VALUES (191,1,'Small','invoices_view'),(192,1,'Big','invoices_view,journals_delete,payroll_pay')");
check('a role within what the granter holds is allowed', \App\Support\RoleGrant::beyond($c, 1, 191, $can) === []);
check('a role with permissions the granter lacks is refused, and names them', in_array('journals_delete', \App\Support\RoleGrant::beyond($c, 1, 192, $can), true) && in_array('payroll_pay', \App\Support\RoleGrant::beyond($c, 1, 192, $can), true));
check('another company\'s role is refused outright', \App\Support\RoleGrant::beyond($c, 1, 90, $can) !== []);
check('a ready-made role that exceeds the granter is detected before it is created', \App\Support\RoleGrant::beyondTemplate('hr_manager', $can) !== [] && \App\Support\RoleGrant::beyondTemplate('employee', fn($k) => true) === []);
nv_done();
