<?php
// Paying out a staff loan or advance posts Dr Staff Loans Receivable, Cr Bank, and cancelling it reverses that.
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
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("DELETE FROM account_list WHERE tenant_id = 1");
\App\Services\ChartProvisioner::provision($c, 1);
$bank = (int)$c->query("SELECT id FROM account_list WHERE tenant_id = 1 AND code = '1010'")->fetch_row()[0];
$c->query("INSERT INTO employee_list (id, tenant_id, employee_code, firstname, lastname, email) VALUES (10,1,'E10','Sera','Naidu','s@x.fj')");
$svc = new \App\Services\PayrollLoanService($c, new SystemSettings());
$res = fn($j) => json_decode($j, true);
$r = $res($svc->issue(['employee_id' => 10, 'kind' => 'loan', 'description' => 'Laptop', 'principal' => 300, 'installment' => 100, 'start_date' => date('Y-m-d'), 'bank_account_id' => $bank]));
check('a loan can be paid out: ' . ($r['msg'] ?? ''), ($r['status'] ?? '') === 'success');
$l = $c->query("SELECT * FROM employee_loans WHERE employee_id = 10")->fetch_assoc();
check('the loan is saved with its balance and its journal', $l && (float)$l['balance'] === 300.0 && (int)$l['journal_id'] > 0);
$rows = $c->query("SELECT a.name, ji.group_id, ji.amount FROM journal_items ji JOIN account_list a ON a.id = ji.account_id WHERE ji.journal_id = " . (int)($l['journal_id'] ?? 0) . " ORDER BY ji.group_id")->fetch_all(MYSQLI_ASSOC);
check('it debits Staff Loans Receivable and credits the bank for the amount', count($rows) === 2 && $rows[0]['name'] === 'Staff Loans Receivable' && (float)$rows[0]['amount'] === 300.0 && (int)$rows[1]["group_id"] === 2 && (float)$rows[1]['amount'] === 300.0);
nv_done();
