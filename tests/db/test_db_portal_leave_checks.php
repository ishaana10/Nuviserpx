<?php
// Employee portal leave form: a list in any box is refused (it used to become the text "Array"), a date has to be a
// real calendar date (31 February used to pass the live check), and a reason over 500 characters is refused rather
// than quietly cut short.
require __DIR__ . '/_harness.php';
if (!defined('base_url')) define('base_url', 'http://localhost/');
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($field = '') { return null; }
    public function is_super_admin() { return false; }
    public function own_employee_id() { return 0; }
    public function employee_scope($m) { return 0; }
    public function log_audit($action, $module, $details = '') {}
    public function set_flashdata($f = '', $v = '') {}
    public function can_access($p) { return false; }
    public function tenant_branding() { return ['name' => 'T']; }
    public function info($k = '') { return ''; }
    public function module_enabled($m) { return true; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$S = new SystemSettings();
$c->query("INSERT INTO employee_list (id,tenant_id,employee_code,firstname,lastname,email,date_of_joining,salary,annual_salary,status,delete_flag) VALUES (1,1,'E1','Ana','Tui','ana@x.fj','2025-01-01',3000,36000,1,0)");
(new \App\Services\LeaveBalanceService($c, $S))->savePolicy(['leave_type' => 'casual', 'tracked' => 1, 'annual_days' => 10]);
$svc = new \App\Services\PortalLeaveService($c, 1, 1);
$next = date('Y-m-d', strtotime('next monday +14 days'));
$ok = ['leave_type' => 'casual', 'start_date' => $next, 'end_date' => $next, 'day_fraction' => '1', 'reason' => 'Family event'];
$count = fn() => (int)$c->query("SELECT COUNT(*) FROM leave_list")->fetch_row()[0];
$apply = function (array $o) use ($svc, $ok) { try { return json_decode($svc->apply(array_replace($ok, $o)), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };

foreach (['leave_type', 'start_date', 'end_date', 'day_fraction', 'reason'] as $f) {
    $n = $count();
    $r = $apply([$f => ['x']]);
    check("a list as $f is refused", ($r['status'] ?? '') === 'failed' && $count() === $n);
    $p = $svc->preview(array_replace($ok, [$f => ['x']]));
    check("preview: a list as $f is not ok", $p['ok'] === false);
}
$n = $count();
check('a reason over 500 characters is refused, not cut short', ($apply(['reason' => str_repeat('r', 501)])['status'] ?? '') === 'failed' && $count() === $n);
check('31 February as a date is refused by the live check', $svc->preview(array_replace($ok, ['start_date' => '2027-02-31', 'end_date' => '2027-02-31']))['ok'] === false);
check('a good request saves', ($apply([])['status'] ?? '') === 'success' && $count() === $n + 1);
check('a reason of exactly 500 characters is kept whole', ($apply(['start_date' => date('Y-m-d', strtotime($next . ' +7 days')), 'end_date' => date('Y-m-d', strtotime($next . ' +7 days')), 'reason' => str_repeat('r', 500)])['status'] ?? '') === 'success'
    && strlen($c->query("SELECT reason FROM leave_list ORDER BY id DESC LIMIT 1")->fetch_row()[0]) === 500);
exit($GLOBALS['nv_fail'] ? 1 : 0);
