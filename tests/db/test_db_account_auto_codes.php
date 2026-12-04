<?php
/** Accounts created without a code always get a unique one, even when the band's top end is already in use. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : ($k === 'type' ? 1 : null); }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
    public function currency_tag() { return 'FJD'; }
    public function can_access($p) { return true; }
}
$_SESSION['userdata'] = ['id' => 1, 'type' => 1, 'login_type' => 1];
[$c, $db] = nv_fresh_db();
[$sv, $su, $sp] = nv_db_server();
foreach (['DB_SERVER' => $sv, 'DB_USERNAME' => $su, 'DB_PASSWORD' => $sp, 'DB_NAME' => $db] as $k => $v) { if (!defined($k)) define($k, $v); }
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("DELETE FROM account_list WHERE tenant_id = 1");
\App\Services\ChartProvisioner::provision($c, 1);
$svc = new \App\Services\AccountService($c, new SystemSettings());
foreach (['Alpha Expense', 'Beta Expense', 'Gamma Expense', 'Delta Expense'] as $n) {
    $r = json_decode($svc->saveAccount(['name' => $n, 'type' => 'Expense', 'status' => 1]), true);
    check("$n is created", ($r['status'] ?? '') === 'success');
}
$dups = $c->query("SELECT code, COUNT(*) n FROM account_list WHERE tenant_id = 1 AND delete_flag = 0 AND code <> '' GROUP BY code HAVING n > 1")->num_rows;
$dl = []; $q2 = $c->query("SELECT code, GROUP_CONCAT(name) n FROM account_list WHERE tenant_id = 1 AND delete_flag = 0 AND code <> '' GROUP BY code HAVING COUNT(*) > 1"); while ($r = $q2->fetch_row()) { $dl[] = $r[0] . "=" . $r[1]; }
check("no two accounts share a code" . ($dl ? " (" . implode("; ", $dl) . ")" : ""), $dups === 0);
$codes = [];
$q = $c->query("SELECT code FROM account_list WHERE tenant_id = 1 AND name LIKE '% Expense' AND name IN ('Alpha Expense','Beta Expense','Gamma Expense','Delta Expense')");
while ($r = $q->fetch_row()) { $codes[] = (int)$r[0]; }
check('the new codes stay inside the expense band', count($codes) === 4 && min($codes) >= 5000 && max($codes) <= 5998);
nv_done();
