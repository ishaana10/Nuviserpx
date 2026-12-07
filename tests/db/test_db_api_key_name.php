<?php
/** An API key needs a real name (spaces do not count) and is saved with the name trimmed, so the key list always says which app it is for. */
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
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$svc = new \App\Services\RoleService($c, new SystemSettings());
$res = fn($j) => json_decode($j, true);
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM api_keys")->fetch_row()[0];

$r = $res($svc->saveApiKey(['name' => '   ', 'permissions' => ['read_products'], 'status' => 1]));
check('a name of only spaces is refused', ($r['status'] ?? '') === 'failed' && $n() === 0 && empty($r['api_key']));
$r = $res($svc->saveApiKey(['permissions' => ['read_products'], 'status' => 1]));
check('no name at all is refused', ($r['status'] ?? '') === 'failed' && $n() === 0);
$r = $res($svc->saveApiKey(['name' => '  Shop app  ', 'permissions' => ['read_products'], 'status' => 1]));
check('a real name is accepted', ($r['status'] ?? '') === 'success' && $n() === 1);
check('and saved trimmed', $c->query("SELECT name FROM api_keys")->fetch_row()[0] === 'Shop app');
$id = (int)$c->query("SELECT id FROM api_keys")->fetch_row()[0];
$r = $res($svc->saveApiKey(['id' => $id, 'name' => ' ', 'permissions' => ['read_products'], 'status' => 1]));
check('renaming a key to spaces is refused and keeps the old name', ($r['status'] ?? '') === 'failed' && $c->query("SELECT name FROM api_keys WHERE id=$id")->fetch_row()[0] === 'Shop app');
exit($GLOBALS['nv_fail'] ? 1 : 0);
