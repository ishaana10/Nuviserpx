<?php
/** Payroll runs need real dates, a known pay frequency and plain non-negative amounts; rules need a real effective date. */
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
    public function info($k = '') { return ''; }
    public function payroll_rules_raw() { return null; }
}
$_SESSION['userdata'] = ['id' => 1, 'type' => 1, 'login_type' => 1];
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("DELETE FROM account_list WHERE tenant_id = 1");
\App\Services\ChartProvisioner::provision($c, 1);
$c->query("INSERT INTO employee_list (id,tenant_id,employee_code,firstname,lastname,email,date_of_joining,salary,annual_salary,tin,fnpf_no,tax_code,is_resident,status,delete_flag) VALUES (1,1,'E1','Ana','Tui','a@x.fj','2025-01-01',5000,60000,'123','F1','P',1,1,0)");
$ps = new \App\Services\PayrollService($c, new SystemSettings());
$st = fn(array $o) => json_decode($ps->savePayroll($o + ['employee_id' => 1, 'pay_date' => '2026-03-31', 'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'pay_frequency' => 'Monthly', 'salary_month' => 'March 2026']), true)['status'] ?? '';
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM payroll_list")->fetch_row()[0];
check('a bad pay date is refused', $st(['pay_date' => '2026-04-31']) === 'failed' && $n() === 0);
check('a bad period end is refused', $st(['period_end' => '2026-02-30']) === 'failed' && $n() === 0);
check('a period that ends before it starts is refused', $st(['period_start' => '2026-03-20', 'period_end' => '2026-03-10']) === 'failed' && $n() === 0);
check('an unknown pay frequency is refused', $st(['pay_frequency' => 'Yearly-ish']) === 'failed' && $n() === 0);
check('an overtime amount of 1e3 is refused', $st(['overtime' => '1e3']) === 'failed' && $n() === 0);
check('negative deductions are refused', $st(['deductions' => '-500']) === 'failed' && $n() === 0);
check('text hours are refused', $st(['overtime_1_5_hours' => 'ten']) === 'failed' && $n() === 0);
check('a good run is saved', $st([]) === 'success' && $n() === 1);
$rj = json_encode(['x' => 1]);
check('rules effective 31 Feb are refused', json_decode($ps->saveRules(['effective_from' => '2026-02-31', 'rules_json' => $rj]), true)['msg'] === 'Enter the date these rules take effect from.');
$before = $n();
check('a batch with a bad pay date is refused', json_decode($ps->savePayrollBatch(['employee_ids' => [1], 'pay_date' => '2026-04-31', 'period_start' => '2026-04-01', 'period_end' => '2026-04-30', 'pay_frequency' => 'Monthly']), true)['status'] === 'failed' && $n() === $before);
exit($GLOBALS['nv_fail'] ? 1 : 0);
