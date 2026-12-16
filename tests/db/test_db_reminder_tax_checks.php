<?php
// Payment reminder settings and VAT returns: single values where a single value belongs, plain numbers (no 1e2),
// whole numbers of days, real calendar dates (31 February refused), and text that fits (refused, not cut or "Array").
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$S = new SystemSettings();
$j = fn($x) => json_decode($x, true);
$run = function (callable $f) use ($j) { try { return $j($f()); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };

// Reminder settings
$rem = new \App\Services\PaymentReminderService($c, $S);
$good = ['enabled' => '1', 'stages' => '3,10,20', 'fee_enabled' => '1', 'fee_type' => 'percent', 'fee_value' => '2.5', 'fee_grace_days' => '14', 'fee_cap' => '100', 'note' => 'Please pay.'];
$save = fn(array $o = []) => $run(fn() => $rem->saveSettings(array_replace($good, $o)));
$rows = fn() => (int)$c->query("SELECT COUNT(*) FROM reminder_settings")->fetch_row()[0];
$refused = fn(string $name, array $o) => check($name, ($save($o)['status'] ?? '') === 'failed' && $rows() === 0);
foreach (['stages', 'fee_value', 'fee_cap', 'fee_grace_days', 'note', 'fee_type', 'enabled'] as $f) $refused("a list as $f is refused", [$f => ['2']]);
$refused('1e1 as the fee is refused', ['fee_value' => '1e1']);
$refused('0x10 as the fee is refused', ['fee_value' => '0x10']);
$refused('1e2 as the cap is refused', ['fee_cap' => '1e2']);
$refused('a negative cap is refused', ['fee_cap' => '-5']);
$refused('a cap too big for the column is refused', ['fee_cap' => '99999999999999']);
$refused('1e2 as the grace days is refused', ['fee_grace_days' => '1e2']);
$refused('2.5 as the grace days is refused', ['fee_grace_days' => '2.5']);
$refused('an unknown fee type is refused', ['fee_type' => 'bonus']);
$refused('a note over 500 characters is refused, not cut', ['note' => str_repeat('n', 501)]);
check('good settings are saved', ($save()['status'] ?? '') === 'success' && $rows() === 1);
check('the note is kept whole', $c->query("SELECT note FROM reminder_settings")->fetch_row()[0] === 'Please pay.');
check('settings left blank still save (fee off)', ($save(['fee_enabled' => '', 'fee_value' => '', 'fee_cap' => ''])['status'] ?? '') === 'success');

// VAT returns
$tax = new \App\Services\TaxReturnService($c, $S);
$c->query("INSERT INTO period_locks (tenant_id, lock_date) VALUES (1, '2026-06-30')");
$tg = ['period_from' => '2026-01-01', 'period_to' => '2026-03-31', 'filed_date' => '2026-04-10', 'reference' => 'R1', 'note' => 'n'];
$file = fn(array $o = []) => $run(fn() => $tax->file(array_replace($tg, $o)));
$nr = fn() => (int)$c->query("SELECT COUNT(*) FROM tax_returns")->fetch_row()[0];
$tref = fn(string $name, array $o) => check($name, ($file($o)['status'] ?? '') === 'failed' && $nr() === 0);
foreach (['period_from', 'period_to', 'filed_date', 'reference', 'note'] as $f) $tref("a list as $f is refused", [$f => ['x']]);
$tref('31 February as the period end is refused', ['period_to' => '2026-02-31', 'period_from' => '2026-01-01']);
$tref('31 April as the filing date is refused', ['filed_date' => '2026-04-31']);
$tref('31 February as the period start is refused', ['period_from' => '2026-02-31']);
$tref('a reference over 100 characters is refused, not cut', ['reference' => str_repeat('r', 101)]);
$tref('a note over 500 characters is refused, not cut', ['note' => str_repeat('n', 501)]);
$r = $file();
check('a good return is filed', ($r['status'] ?? '') === 'success' && $nr() === 1);
$rid = (int)($r['id'] ?? 0);
$st = fn() => $c->query("SELECT status FROM tax_returns WHERE id=$rid")->fetch_row()[0];
check('a reason over 500 characters is refused on void', ($run(fn() => $tax->void($rid, str_repeat('r', 501)))['status'] ?? '') === 'failed' && $st() === 'filed');
check('a good void works', ($run(fn() => $tax->void($rid, 'Wrong period'))['status'] ?? '') === 'success' && $st() === 'voided');
