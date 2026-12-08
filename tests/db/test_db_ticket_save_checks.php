<?php
/** A support ticket needs a real subject, a listed priority and status, and a customer / assignee from the same company. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : ($k === 'type' ? 1 : null); }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
}
$_SESSION['userdata'] = ['id' => 1, 'type' => 1, 'login_type' => 1];
[$c, $db] = nv_fresh_db();
[$sv, $su, $sp] = nv_db_server();
foreach (['DB_SERVER' => $sv, 'DB_USERNAME' => $su, 'DB_PASSWORD' => $sp, 'DB_NAME' => $db] as $k => $v) { if (!defined($k)) define($k, $v); }
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO users (id, firstname, lastname, username, password, tenant_id) VALUES (7,'Out','Sider','o','x',2)");
$c->query("INSERT INTO party_list (id, tenant_id, name, type) VALUES (900, 2, 'Other Co', 'customer'), (901, 1, 'My Co', 'customer')");
$s = new SystemSettings();
$ct = \App\Core\Container::getInstance();
$ct->singleton(\mysqli::class, $c);
$ct->singleton(\SystemSettings::class, $s);
$svc = new \App\Services\HelpdeskService($c, $s);
$st = function (array $p) use ($svc) { $_POST = $p; return json_decode($svc->save_ticket(), true)['status'] ?? ''; };
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM tickets WHERE tenant_id = 1")->fetch_row()[0];
$ok = ['subject' => 'Printer down', 'priority' => 'high', 'status' => 'new'];

check('a good ticket is saved', $st($ok) === 'success' && $n() === 1);
check('a space-only subject is refused', $st(['subject' => '   '] + $ok) === 'failed' && $n() === 1);
check('an unlisted priority or status is refused', $st(['priority' => 'whenever'] + $ok) === 'failed' && $st(['status' => 'done-ish'] + $ok) === 'failed' && $n() === 1);
check('a customer from another company is refused', $st(['party_id' => '900'] + $ok) === 'failed' && $n() === 1);
check('an assignee from another company is refused', $st(['assigned_to' => '7'] + $ok) === 'failed' && $n() === 1);
check('own customer and assignee are fine', $st(['party_id' => '901', 'assigned_to' => '1'] + $ok) === 'success' && $n() === 2);
check('editing a ticket that is not ours is refused', $st(['id' => '9999'] + $ok) === 'failed');
exit($GLOBALS['nv_fail'] ? 1 : 0);
