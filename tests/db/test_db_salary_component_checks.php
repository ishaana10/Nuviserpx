<?php
/** Salary components: real code/name, listed type, plain default amount, no repeated code; assignments need plain amounts and real dates. */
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
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO employee_list (id,tenant_id,employee_code,firstname,lastname,date_of_joining,salary,status,delete_flag) VALUES (10,1,'E1','A','B','2025-01-01',1000,1,0)");
$svc = new \App\Services\PayrollComponentService($c, new SystemSettings());
$st = fn(string $j) => json_decode($j, true)['status'] ?? '';
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM salary_components WHERE tenant_id = 1")->fetch_row()[0];
$ok = ['code' => 'TRANS', 'name' => 'Transport', 'type' => 'earning', 'default_amount' => '50'];
check('a good component is saved', $st($svc->saveComponent($ok)) === 'success' && $n() === 1);
check('a space-only code or name is refused', $st($svc->saveComponent(['code' => '  '] + $ok)) === 'failed' && $st($svc->saveComponent(['code' => 'X1', 'name' => '  '] + $ok)) === 'failed' && $n() === 1);
check('an unlisted type is refused', $st($svc->saveComponent(['code' => 'X2', 'type' => 'bonus'] + $ok)) === 'failed' && $n() === 1);
check('a default amount of 1e3 or text is refused', $st($svc->saveComponent(['code' => 'X3', 'default_amount' => '1e3'] + $ok)) === 'failed' && $st($svc->saveComponent(['code' => 'X4', 'default_amount' => 'lots'] + $ok)) === 'failed' && $n() === 1);
check('a negative default amount is refused', $st($svc->saveComponent(['code' => 'X5', 'default_amount' => '-5'] + $ok)) === 'failed' && $n() === 1);
check('the same code in other letters is refused', $st($svc->saveComponent(['code' => ' trans '] + $ok)) === 'failed' && $n() === 1);
check('a blank default amount means zero', $st($svc->saveComponent(['code' => 'X6', 'default_amount' => ''] + $ok)) === 'success' && $n() === 2);
$cid = (int)$c->query("SELECT id FROM salary_components WHERE code='TRANS'")->fetch_row()[0];
$as = ['employee_id' => 10, 'component_id' => $cid];
$an = fn() => (int)$c->query("SELECT COUNT(*) FROM employee_salary_components")->fetch_row()[0];
check('a good assignment is saved', $st($svc->assign($as + ['amount' => '40'])) === 'success' && $an() === 1);
check('an assignment amount of 1e3 is refused', $st($svc->assign($as + ['amount' => '1e3'])) === 'failed' && $an() === 1);
check('an assignment starting 31 April is refused', $st($svc->assign($as + ['start_date' => '2026-04-31'])) === 'failed' && $an() === 1);
exit($GLOBALS['nv_fail'] ? 1 : 0);
