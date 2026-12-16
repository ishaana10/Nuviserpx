<?php
// Employees, attendance and leave records: single values where a single value belongs (a list used to read as record 1
// or be dropped, saving a nameless employee), plain pay figures (no 1e3), text that fits its column (refused, not
// stored cut), and a refused request changes nothing.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function is_super_admin() { return true; }
    public function employee_scope($m = '') { return null; }
    public function own_employee_id() { return 0; }
    public function tenant_branding($t = null) { return []; }
    public function base_currency($t = null) { return 'FJD'; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO employee_list (id, tenant_id, employee_code, firstname, lastname, status, delete_flag, salary) VALUES (1,1,'E1','Ana','One',1,0,100),(2,1,'E2','Bo','Two',1,0,200),(3,2,'E3','Cy','Three',1,0,300)");
$svc = new \App\Services\EmployeeService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);
$run = function (callable $f) use ($j) { try { return $j($f()); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$emps = fn() => (int)$c->query("SELECT COUNT(*) FROM employee_list")->fetch_row()[0];
$field = fn($id, $f) => $c->query("SELECT `$f` FROM employee_list WHERE id=$id")->fetch_row()[0];

$new = ['employee_code' => 'E9', 'firstname' => 'Di', 'lastname' => 'Four', 'salary' => '500', 'date_of_joining' => '2026-01-05'];
$save = fn(array $o = [], array $base = null) => $run(fn() => $svc->saveEmployee(array_replace($base ?? $new, $o)));
$refusedNew = function (string $name, array $o) use ($save, $emps) { $n = $emps(); check($name, ($save($o)['status'] ?? '') === 'failed' && $emps() === $n); };
foreach (['employee_code', 'firstname', 'lastname', 'email', 'salary', 'annual_salary', 'department', 'date_of_joining', 'approver_id', 'id'] as $f) $refusedNew("a list as $f is refused", [$f => ['2']]);
$refusedNew('1e3 as the salary is refused', ['salary' => '1e3']);
$refusedNew('0x10 as the annual salary is refused', ['annual_salary' => '0x10']);
$refusedNew('1e3 as the opening gross is refused', ['ytd_opening_gross' => '1e3']);
$refusedNew('a negative opening PAYE is refused', ['ytd_opening_paye' => '-5']);
$refusedNew('a voluntary FNPF rate over 100 is refused', ['fnpf_employer_voluntary' => '150']);
$refusedNew('a first name over 100 characters is refused, not cut', ['firstname' => str_repeat('f', 101)]);
$refusedNew('an employee code over 50 characters is refused', ['employee_code' => str_repeat('c', 51)]);
$refusedNew('a phone over 20 characters is refused', ['phone' => str_repeat('1', 21)]);
$refusedNew('a department over 200 characters is refused', ['department' => str_repeat('d', 201)]);
$refusedNew('31 February as the joining date is refused', ['date_of_joining' => '2026-02-31']);
$n = $emps();
$r = $save();
check('a good employee is saved', ($r['status'] ?? '') === 'success' && $emps() === $n + 1);
$newId = (int)($r['id'] ?? 0);
check('a plain salary with decimals is saved', ($save(['employee_code' => 'E10', 'salary' => '1234.50'])['status'] ?? '') === 'success');

$edit = fn(array $o) => $save($o + ['id' => (string)$newId], ['id' => (string)$newId]);
check('an edit with a list id changes nobody', ($save(['firstname' => 'Zed'], ['id' => ['1'], 'firstname' => 'Zed'])['status'] ?? '') === 'failed' && $field(1, 'firstname') === 'Ana');
check('an edit with 1e3 as the salary changes nothing', ($edit(['salary' => '1e3'])['status'] ?? '') === 'failed' && (float)$field($newId, 'salary') === 500.0);
check('an edit with a long last name changes nothing', ($edit(['lastname' => str_repeat('l', 101)])['status'] ?? '') === 'failed' && $field($newId, 'lastname') === 'Four');
check('a good edit works', ($edit(['lastname' => 'Five'])['status'] ?? '') === 'success' && $field($newId, 'lastname') === 'Five');
check('another company\'s employee cannot be edited', ($save(['firstname' => 'Hacked'], ['id' => '3', 'firstname' => 'Hacked'])['status'] ?? '') === 'failed' && $field(3, 'firstname') === 'Cy');

// Attendance
$att = fn(array $o = []) => $run(fn() => $svc->saveAttendance(array_replace(['employee_id' => '1', 'attendance_date' => '2026-03-02', 'status' => 'present', 'check_in' => '08:00', 'check_out' => '16:00'], $o)));
$na = fn() => (int)$c->query("SELECT COUNT(*) FROM attendance_list")->fetch_row()[0];
foreach (['employee_id', 'id', 'attendance_date', 'status', 'check_in'] as $f) check("attendance: a list as $f is refused", ($att([$f => ['2']])['status'] ?? '') === 'failed' && $na() === 0);
check('attendance: another company\'s employee is refused', ($att(['employee_id' => '3'])['status'] ?? '') === 'failed' && $na() === 0);
check('attendance: a good record is saved', ($att()['status'] ?? '') === 'success' && $na() === 1);
$aid = (int)$c->query("SELECT id FROM attendance_list LIMIT 1")->fetch_row()[0];
check('attendance: an edit with a list id changes nothing', ($att(['id' => [(string)$aid], 'status' => 'absent'])['status'] ?? '') === 'failed' && $c->query("SELECT status FROM attendance_list WHERE id=$aid")->fetch_row()[0] === 'present');

// Leave
$lv = fn(array $o = []) => $run(fn() => $svc->saveLeave(array_replace(['employee_id' => '1', 'leave_type' => 'casual', 'start_date' => '2026-04-06', 'end_date' => '2026-04-07', 'reason' => 'trip', 'day_fraction' => '1'], $o)));
$nl = fn() => (int)$c->query("SELECT COUNT(*) FROM leave_list")->fetch_row()[0];
foreach (['employee_id', 'id', 'reason', 'leave_type', 'start_date', 'day_fraction', 'status'] as $f) check("leave: a list as $f is refused", ($lv([$f => ['2']])['status'] ?? '') === 'failed' && $nl() === 0);
check('leave: reason over 1000 characters is refused', ($lv(['reason' => str_repeat('r', 1001)])['status'] ?? '') === 'failed' && $nl() === 0);
check('leave: another company\'s employee is refused', ($lv(['employee_id' => '3'])['status'] ?? '') === 'failed' && $nl() === 0);
check('leave: a good request is saved', ($lv()['status'] ?? '') === 'success' && $nl() === 1);
$lid = (int)$c->query("SELECT id FROM leave_list LIMIT 1")->fetch_row()[0];
check('leave: an edit with a list id changes nothing', ($lv(['id' => [(string)$lid], 'reason' => 'changed', 'start_date' => '2026-05-04', 'end_date' => '2026-05-04'])['status'] ?? '') === 'failed' && $c->query("SELECT reason FROM leave_list WHERE id=$lid")->fetch_row()[0] === 'trip');
