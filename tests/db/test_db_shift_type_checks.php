<?php
/** A shift type needs a name not already used in the company and a break in whole minutes. */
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
$svc = new \App\Services\ShiftRosterService($c, new SystemSettings());
$st = function (array $p) use ($svc) { $_POST = $p; return json_decode($svc->save_shift_type(), true)['status'] ?? ''; };
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM shift_types WHERE tenant_id = 1")->fetch_row()[0];
$ok = ['name' => 'Early', 'start_time' => '06:00', 'end_time' => '14:00', 'break_duration_mins' => '30'];
check('a good shift is saved', $st($ok) === 'success' && $n() === 1);
check('the same name in other letters is refused', $st(['name' => ' EARLY '] + $ok) === 'failed' && $n() === 1);
check('a break of 1e1 is refused', $st(['name' => 'Late', 'break_duration_mins' => '1e1'] + $ok) === 'failed' && $n() === 1);
check('a break of 5.7 is refused', $st(['name' => 'Late', 'break_duration_mins' => '5.7'] + $ok) === 'failed' && $n() === 1);
check('a blank break uses 30 and a different name is fine', $st(['name' => 'Late', 'break_duration_mins' => ''] + $ok) === 'success' && $n() === 2);
exit($GLOBALS['nv_fail'] ? 1 : 0);
