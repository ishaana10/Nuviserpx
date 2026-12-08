<?php
/** A CRM opportunity needs a real title, a plain non-negative amount, a real date and (when given) a customer of this company. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : ($k === 'type' ? 1 : null); }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
    public function can_access($p) { return true; }
}
[$c, $db] = nv_fresh_db();
[$sv, $su, $sp] = nv_db_server();
foreach (['DB_SERVER' => $sv, 'DB_USERNAME' => $su, 'DB_PASSWORD' => $sp, 'DB_NAME' => $db] as $k => $v) { if (!defined($k)) define($k, $v); }
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$svc = new \App\Services\CrmService($c, new SystemSettings());
$st = fn($p) => json_decode($svc->saveOpportunity($p), true)['status'] ?? '';
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM crm_opportunities WHERE tenant_id = 1")->fetch_row()[0];
$ok = ['title' => 'Big deal', 'amount' => '1500', 'stage' => 'qualification', 'expected_close_date' => '2027-01-15'];
$start = $n();

check('a good deal is saved', $st($ok) === 'success' && $n() === $start + 1);
check('a space-only title is refused', $st(['title' => '   '] + $ok) === 'failed' && $n() === $start + 1);
check('negative, text and 1e3 amounts are refused', $st(['amount' => '-5'] + $ok) === 'failed' && $st(['amount' => 'abc'] + $ok) === 'failed' && $st(['amount' => '1e3'] + $ok) === 'failed' && $n() === $start + 1);
check('amounts with thousands separators and a blank amount are fine', $st(['amount' => '1,250.50'] + $ok) === 'success' && $st(['amount' => ''] + $ok) === 'success');
check('an impossible close date is refused', $st(['expected_close_date' => '2027-02-31'] + $ok) === 'failed' && $st(['expected_close_date' => 'tomorrow'] + $ok) === 'failed');
check('a blank close date is fine', $st(['expected_close_date' => ''] + $ok) === 'success');
$c->query("INSERT INTO party_list (id, tenant_id, name, type) VALUES (900, 2, 'Other Co', 'customer')");
check('a customer from another company is refused', $st(['party_id' => '900'] + $ok) === 'failed');
exit($GLOBALS['nv_fail'] ? 1 : 0);
