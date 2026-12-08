<?php
/** Leave policy, adjustment and holiday forms: real dates and plain numbers only. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
}
$_SESSION['userdata'] = ['id' => 1, 'type' => 1, 'login_type' => 1];
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO employee_list (id,tenant_id,employee_code,firstname,lastname,date_of_joining,salary,status,delete_flag) VALUES (10,1,'E1','A','B','2025-01-01',1000,1,0)");
$svc = new \App\Services\LeaveBalanceService($c, new SystemSettings());
$st = fn(string $j) => json_decode($j, true)['status'] ?? '';
$cnt = fn($t) => (int)$c->query("SELECT COUNT(*) FROM $t")->fetch_row()[0];
$adj = ['employee_id' => 10, 'leave_type' => 'casual', 'days' => '2', 'effective_date' => '2026-03-01', 'reason' => 'bonus'];
check('a good adjustment is saved', $st($svc->saveAdjustment($adj)) === 'success' && $cnt('leave_adjustments') === 1);
check('an adjustment dated 31 Feb is refused', $st($svc->saveAdjustment(['effective_date' => '2026-02-31'] + $adj)) === 'failed' && $cnt('leave_adjustments') === 1);
check('an adjustment of 1e2 days is refused', $st($svc->saveAdjustment(['days' => '1e2'] + $adj)) === 'failed' && $cnt('leave_adjustments') === 1);
check('a good holiday is saved', $st($svc->saveHoliday(['holiday_date' => '2026-10-10', 'name' => 'Fiji Day'])) === 'success' && $cnt('public_holidays') === 1);
check('a holiday on 31 Apr is refused', $st($svc->saveHoliday(['holiday_date' => '2026-04-31', 'name' => 'X'])) === 'failed' && $cnt('public_holidays') === 1);
check('annual days of 1e2 are refused on a policy', $st($svc->savePolicy(['leave_type' => 'casual', 'tracked' => 1, 'annual_days' => '1e2'])) === 'failed');
check('annual days of 10 are fine', $st($svc->savePolicy(['leave_type' => 'casual', 'tracked' => 1, 'annual_days' => '10'])) === 'success');
check('an entitlement of 1e2 is refused', $st($svc->saveEntitlement(['employee_id' => 10, 'leave_type' => 'casual', 'annual_days' => '1e2'])) === 'failed');
exit($GLOBALS['nv_fail'] ? 1 : 0);
