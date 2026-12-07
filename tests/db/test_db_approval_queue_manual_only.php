<?php
/** The manual-journal approval queue holds manual journals only: a held bill, supplier payment or payroll run is approved from its own queue. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 2 : ($k === 'type' ? 1 : null); }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
}
$_SESSION['userdata'] = ['id' => 2, 'type' => 1, 'login_type' => 1];
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x'),(2,'C','D','v','x')");
$ins = fn($id, $code) => $c->query("INSERT INTO journal_entries (id, tenant_id, code, journal_date, description, status, user_id) VALUES ($id, 1, '$code', '2026-12-07', 'test', 'pending_approval', 1)");
$ins(10, 'J-MANUAL'); $ins(11, 'J-BILL'); $ins(12, 'J-PAYROLL');
$c->query("INSERT INTO party_list (id, tenant_id, party_code, name, type) VALUES (5,1,'V-1','Vendor','vendor')");
$q = $c->query("INSERT INTO vendor_bill_list (id, tenant_id, bill_no, vendor_id, bill_date, due_date, total, status, journal_id, submitted_by) VALUES (1,1,'BILL-1',5,'2026-12-07','2027-01-07',100,'pending_approval',11,1)");
if (!$q) { fwrite(STDERR, "fixture bill: " . $c->error . "\n"); }
$c->query("INSERT INTO employee_list (id,tenant_id,employee_code,firstname,lastname) VALUES (20,1,'P1','Pay','One')");
$q = $c->query("INSERT INTO payroll_list (id, tenant_id, employee_id, payroll_run_ref, status, journal_id) VALUES (1,1,20,'RUN-1','pending_approval',12)");
if (!$q) { fwrite(STDERR, "fixture payroll: " . $c->error . "\n"); }
$svc = new \App\Services\ApprovalService($c, new SystemSettings());
$res = fn($j) => json_decode($j, true);
$codes = array_column($svc->pending(), 'code');

check('the manual journal is queued', in_array('J-MANUAL', $codes, true));
check("a held bill's journal is not in the manual queue", !in_array('J-BILL', $codes, true));
check("a held payroll run's journal is not in the manual queue", !in_array('J-PAYROLL', $codes, true));
check("a bill's journal cannot be approved on its own", ($res($svc->approve(11))['status'] ?? '') === 'failed');
check("a bill's journal cannot be returned on its own", ($res($svc->reject(11, 'no'))['status'] ?? '') === 'failed');
check("the bill's journal is still pending", $c->query("SELECT status FROM journal_entries WHERE id=11")->fetch_row()[0] === 'pending_approval');
exit($GLOBALS['nv_fail'] ? 1 : 0);
