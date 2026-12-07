<?php
// Emailing a payslip to something that is not an email address says so, instead of reporting an SMTP problem.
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
    public function tenant_branding() { return ['name' => 'Test Co']; }
}
$_SESSION['userdata'] = ['id' => 1, 'type' => 1, 'login_type' => 1];
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO employee_list (id, tenant_id, employee_code, firstname, lastname, email) VALUES (10,1,'E10','Sera','Naidu','s@x.fj')");
$c->query("INSERT INTO payroll_list (id, tenant_id, employee_id, salary_month, status) VALUES (1,1,10,'December 2026','posted')");
if ($c->error) { fwrite(STDERR, "fixture: {$c->error}\n"); }
$svc = new \App\Services\PayrollService($c, new SystemSettings());
$res = fn($j) => json_decode($j, true);
foreach (['not-an-email', 'a@b', 'two words@x.fj'] as $bad) {
    $r = $res($svc->emailPayslip(1, $bad));
    check("'$bad' is refused as not a valid email address", ($r['status'] ?? '') === 'failed' && stripos((string)$r['msg'], 'valid email') !== false);
}
$none = $res($svc->emailPayslip(1, null)); $blank = $res($svc->emailPayslip(1, '  '));
check('no address, or only spaces, asks for one', ($none['status'] ?? '') === 'failed' && stripos((string)$none['msg'], 'enter the employee email') !== false && stripos((string)$blank['msg'], 'enter the employee email') !== false);
nv_done();
