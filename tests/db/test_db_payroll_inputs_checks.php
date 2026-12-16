<?php
// Retroactive pay, payroll remittances and salary payments, shift types and rosters: amounts are plain numbers (a
// typed 1e3 used to pay 1000), dates are real days (31 February refused), ids and fields are single values (a list
// used to read as record 1 or become "Array"), and text that does not fit is refused, not cut.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("INSERT INTO employee_list (id, tenant_id, employee_code, firstname, lastname, status, delete_flag, salary) VALUES (1,1,'E1','Ana','One',1,0,100),(3,2,'E3','Cy','Three',1,0,300)");
$S = new SystemSettings();
$j = fn($x) => json_decode($x, true);
$run = function (callable $f) use ($j) { try { return $j($f()); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$ok = fn(array $errs) => $errs === [];

// Retroactive pay
$adjV = fn(array $o = []) => \App\Services\PayrollAdjustmentService::validate(array_replace(['employee_id' => '1', 'amount' => '50', 'effective_date' => '2026-03-01', 'reason' => 'Backpay'], $o));
check('retro pay: a good one validates', $ok($adjV()));
check('retro pay: 1e3 is refused', !$ok($adjV(['amount' => '1e3'])));
check('retro pay: 0x10 is refused', !$ok($adjV(['amount' => '0x10'])));
check('retro pay: a list as the amount is refused', !$ok($adjV(['amount' => ['5']])));
check('retro pay: a list as the employee is refused', !$ok($adjV(['employee_id' => ['1']])));
check('retro pay: 31 February is refused', !$ok($adjV(['effective_date' => '2026-02-31'])));
check('retro pay: a list as the date is refused', !$ok($adjV(['effective_date' => ['2026-03-01']])));
check('retro pay: a reason over 500 characters is refused', !$ok($adjV(['reason' => str_repeat('r', 501)])));
check('retro pay: a list as the reason is refused', !$ok($adjV(['reason' => ['abc']])));
$adj = new \App\Services\PayrollAdjustmentService($c, $S);
$na = fn() => (int)$c->query("SELECT COUNT(*) FROM payroll_adjustments")->fetch_row()[0];
check('retro pay: another company\'s employee is refused', ($run(fn() => $adj->create(['employee_id' => '3', 'amount' => '50', 'effective_date' => '2026-03-01', 'reason' => 'Backpay']))['status'] ?? '') === 'failed' && $na() === 0);
check('retro pay: a good one is recorded', ($run(fn() => $adj->create(['employee_id' => '1', 'amount' => '50', 'effective_date' => '2026-03-01', 'reason' => 'Backpay']))['status'] ?? '') === 'success' && $na() === 1);

// Remittance
$remV = fn(array $o = []) => \App\Services\PayrollRemittanceService::validate(array_replace(['liability' => array_key_first(\App\Services\PayrollRemittanceService::LIABILITIES), 'amount' => '50', 'remit_date' => '2026-03-01', 'bank_account_id' => '7'], $o), 1000.0);
check('remittance: a good one validates', $ok($remV()));
check('remittance: 1e1 is refused', !$ok($remV(['amount' => '1e1'])));
check('remittance: a list as the amount is refused', !$ok($remV(['amount' => ['5']])));
check('remittance: 31 April is refused', !$ok($remV(['remit_date' => '2026-04-31'])));
check('remittance: a list as the bank is refused', !$ok($remV(['bank_account_id' => ['7']])));
check('remittance: text as the bank is refused', !$ok($remV(['bank_account_id' => '7x'])));

// Salary payment
$payV = fn(array $o = []) => \App\Services\PayrollPaymentService::validate(array_replace(['refs' => ['R1'], 'pay_date' => '2026-03-01', 'bank_account_id' => '7'], $o), 100.0);
check('salary payment: a good one validates', $ok($payV()));
check('salary payment: 31 February is refused', !$ok($payV(['pay_date' => '2026-02-31'])));
check('salary payment: a list as the bank is refused', !$ok($payV(['bank_account_id' => ['7']])));
check('salary payment: a list inside the runs is refused', !$ok($payV(['refs' => [['R1']]])));

// Shift types and rosters (these read the posted form)
$shift = new \App\Services\ShiftRosterService($c, $S);
$type = fn(array $o = []) => $run(function () use ($shift, $o) { $_POST = array_replace(['name' => 'Day', 'start_time' => '08:00', 'end_time' => '16:00', 'break_duration_mins' => '30'], $o); return $shift->save_shift_type(); });
$nt = fn() => (int)$c->query("SELECT COUNT(*) FROM shift_types")->fetch_row()[0];
foreach (['name', 'start_time', 'end_time', 'break_duration_mins'] as $f) check("shift type: a list as $f is refused", ($type([$f => ['x']])['status'] ?? '') === 'failed' && $nt() === 0);
check('shift type: a good one is saved', ($type()['status'] ?? '') === 'success' && $nt() === 1);
$sid = (int)$c->query("SELECT id FROM shift_types LIMIT 1")->fetch_row()[0];
$roster = fn(array $o = []) => $run(function () use ($shift, $o, $sid) { $_POST = array_replace(['employee_id' => '1', 'shift_type_id' => (string)$sid, 'start_date' => '2026-03-02', 'end_date' => ''], $o); return $shift->save_shift_assignment(); });
$nr = fn() => (int)$c->query("SELECT COUNT(*) FROM shift_assignments")->fetch_row()[0];
foreach (['employee_id', 'shift_type_id', 'start_date', 'end_date'] as $f) check("roster: a list as $f is refused", ($roster([$f => [$f === 'shift_type_id' ? (string)$sid : '1']])['status'] ?? '') === 'failed' && $nr() === 0);
check('roster: another company\'s employee is refused', ($roster(['employee_id' => '3'])['status'] ?? '') === 'failed' && $nr() === 0);
check('roster: a good one is saved', ($roster()['status'] ?? '') === 'success' && $nr() === 1);
