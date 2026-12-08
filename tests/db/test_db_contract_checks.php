<?php
/** A contract needs a real title, a customer from this company, a plain amount above zero, real dates in order, and listed status/frequency/tax values. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return 1; }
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
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO party_list (id, tenant_id, name, type) VALUES (900, 2, 'Other Co', 'customer'), (901, 1, 'My Co', 'customer')");
$ct = \App\Core\Container::getInstance();
$s = new SystemSettings();
$ct->singleton(\mysqli::class, $c);
$ct->singleton(\SystemSettings::class, $s);
$svc = new \App\Services\ContractService($c, $s);
$ok = ['title' => 'Support plan', 'party_id' => '901', 'amount' => '250', 'billing_frequency' => 'monthly', 'start_date' => '2026-03-01', 'end_date' => '2027-02-28', 'status' => 'active', 'tax_rate' => '12.5', 'tax_type' => 'exclusive'];
$st = function (array $p) use ($svc) { $_POST = $p + ['title' => 'Support plan', 'party_id' => '901', 'amount' => '250', 'billing_frequency' => 'monthly', 'start_date' => '2026-03-01', 'status' => 'active']; return json_decode($svc->save_contract(), true)['status'] ?? ''; };
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM contracts")->fetch_row()[0];
check('a good contract is saved', $st($ok) === 'success' && $n() === 1);
check('a space-only title is refused', $st(['title' => '   ']) === 'failed' && $n() === 1);
check('a customer from another company is refused', $st(['party_id' => '900']) === 'failed' && $n() === 1);
check('an amount of 1e3 is refused', $st(['amount' => '1e3']) === 'failed' && $n() === 1);
check('an amount of zero is refused', $st(['amount' => '0']) === 'failed' && $n() === 1);
check('a missing start date is refused', $st(['start_date' => '']) === 'failed' && $n() === 1);
check('a start date of 31 April is refused', $st(['start_date' => '2026-04-31']) === 'failed' && $n() === 1);
check('an end date before the start is refused', $st(['end_date' => '2026-02-01']) === 'failed' && $n() === 1);
check('an end date of 30 Feb is refused', $st(['end_date' => '2027-02-30']) === 'failed' && $n() === 1);
check('an unlisted frequency is refused', $st(['billing_frequency' => 'weekly']) === 'failed' && $n() === 1);
check('an unlisted status is refused', $st(['status' => 'frozen']) === 'failed' && $n() === 1);
check('a tax rate of 150 is refused', $st(['tax_rate' => '150']) === 'failed' && $n() === 1);
check('editing a contract from another company is refused', $st(['id' => '9999']) === 'failed');
exit($GLOBALS['nv_fail'] ? 1 : 0);
