<?php
/** A key made with chosen scopes keeps exactly those scopes; it never turns into full access by accident. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public static $super = true;
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return self::$super; }
    public function can_access($p) { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$svc = new \App\Services\RoleService($c, new SystemSettings());
$res = fn($j) => json_decode($j, true);
$perm = fn($name) => ($r = $c->query("SELECT permissions p FROM api_keys WHERE name='$name'")->fetch_assoc()) ? $r['p'] : null;

$r = $res($svc->saveApiKey(['name' => 'readonly', 'permissions' => ['read_products', 'read_invoices'], 'status' => 1]));
check('a key made with two scopes is saved', $r['status'] === 'success' && !empty($r['api_key']));
check('and stores those two scopes, not an empty list', $perm('readonly') === 'read_products,read_invoices');

$r = $res($svc->saveApiKey(['name' => 'mixed', 'permissions' => ['read_products', 'drop_all_tables', 'write_invoices'], 'status' => 1]));
check('an unknown scope is dropped and the valid ones kept', $r['status'] === 'success' && $perm('mixed') === 'read_products,write_invoices');

$before = (int)$c->query("SELECT COUNT(*) FROM api_keys")->fetch_row()[0];
$r = $res($svc->saveApiKey(['name' => 'nothing', 'permissions' => [], 'status' => 1]));
check('a key with no scope chosen is refused, not saved as full access', $r['status'] === 'failed' && (int)$c->query("SELECT COUNT(*) FROM api_keys")->fetch_row()[0] === $before);
$r = $res($svc->saveApiKey(['name' => 'junk', 'permissions' => ['nonsense'], 'status' => 1]));
check('a key whose only scopes are unknown is refused too', $r['status'] === 'failed' && $perm('junk') === null);

$r = $res($svc->saveApiKey(['name' => 'full', 'permissions' => ['*'], 'status' => 1]));
check('a super administrator can issue full access, stored explicitly as *', $r['status'] === 'success' && $perm('full') === '*');

$r = $res($svc->saveApiKey(['name' => 'both', 'permissions' => ['*', 'read_products'], 'status' => 1]));
check('full access ticked with other scopes is just full access', $perm('both') === '*');

\SystemSettings::$super = false;
$r = $res($svc->saveApiKey(['name' => 'sneaky', 'permissions' => ['*'], 'status' => 1]));
check('a company administrator cannot issue full access', $r['status'] === 'failed' && $perm('sneaky') === null);
$r = $res($svc->saveApiKey(['name' => 'companyscoped', 'permissions' => ['read_parties'], 'status' => 1]));
check('but can issue a scoped key', $r['status'] === 'success' && $perm('companyscoped') === 'read_parties');

$id = (int)$c->query("SELECT id FROM api_keys WHERE name='readonly'")->fetch_row()[0];
$r = $res($svc->saveApiKey(['id' => $id, 'name' => 'readonly', 'permissions' => ['read_payments'], 'status' => 1]));
check('editing a key changes its scopes', $r['status'] === 'success' && $perm('readonly') === 'read_payments');
$r = $res($svc->saveApiKey(['id' => $id, 'name' => 'readonly', 'permissions' => [], 'status' => 1]));
check('editing a key down to nothing is refused and the old scopes stay', $r['status'] === 'failed' && $perm('readonly') === 'read_payments');
nv_done();
