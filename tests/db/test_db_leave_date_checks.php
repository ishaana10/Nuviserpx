<?php
/** A leave request needs real calendar dates: 31 Feb must not roll over into March. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : ($k === 'type' ? 1 : null); }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
    public function employee_scope($m) { return null; }
}
$_SESSION['userdata'] = ['id' => 1, 'type' => 1, 'login_type' => 1];
[$c, $db] = nv_fresh_db();
[$sv, $su, $sp] = nv_db_server();
foreach (['DB_SERVER' => $sv, 'DB_USERNAME' => $su, 'DB_PASSWORD' => $sp, 'DB_NAME' => $db] as $k => $v) { if (!defined($k)) define($k, $v); }
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO employee_list (id,tenant_id,employee_code,firstname,lastname,date_of_joining,salary,status,delete_flag) VALUES (10,1,'E1','A','B','2025-01-01',1000,1,0)");
$s = new SystemSettings();
$ct = \App\Core\Container::getInstance();
$ct->singleton(\mysqli::class, $c);
$ct->singleton(\SystemSettings::class, $s);
$emp = $ct->make(\App\Services\EmployeeService::class);
$st = fn(array $p) => json_decode($emp->saveLeave($p + ['employee_id' => 10, 'leave_type' => 'casual', 'start_date' => '2026-03-02', 'end_date' => '2026-03-03']), true)['status'] ?? '';
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM leave_list")->fetch_row()[0];
check('a good request is saved', $st([]) === 'success' && $n() === 1);
check('31 Feb as start is refused', $st(['start_date' => '2026-04-31', 'end_date' => '2026-05-05']) === 'failed' && $n() === 1);
check('month 13 as end is refused', $st(['start_date' => '2026-06-01', 'end_date' => '2026-13-01']) === 'failed' && $n() === 1);
exit($GLOBALS['nv_fail'] ? 1 : 0);
