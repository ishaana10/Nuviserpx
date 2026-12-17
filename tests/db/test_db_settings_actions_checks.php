<?php
// Settings actions: a list as the approval type, a blank/impossible payroll-rules date, a list as the period-lock note,
// a list in the invoice template, and deleting a salary component that does not exist must not change anything.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return 1; }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
    public function payroll_rules_raw($t = null) { return ''; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$s = new SystemSettings();
$run = function (callable $f) { try { $r = $f(); return is_string($r) ? (json_decode($r, true) ?? ['status' => 'raw']) : ['status' => 'value']; } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$st = fn($r) => $r['status'] ?? '';

// Approval policy: an unlisted or list document type is refused, not turned into the journal policy.
$ap = new \App\Services\ApprovalService($c, $s);
$pol = fn() => $c->query("SELECT enabled, threshold FROM approval_policies WHERE tenant_id = 1 AND doc_type = 'journal'")->fetch_row();
$ap->savePolicy(['doc_type' => 'journal', 'enabled' => '1', 'threshold' => '500']);
$before = $pol();
check('a list as the document type is refused', $st($run(fn() => $ap->savePolicy(['doc_type' => ['vendor_bill'], 'enabled' => '0', 'threshold' => '0']))) === 'failed' && $pol() === $before);
check('an unlisted document type is refused', $st($run(fn() => $ap->savePolicy(['doc_type' => 'nonsense', 'enabled' => '0', 'threshold' => '0']))) === 'failed' && $pol() === $before);
check('a list as the enabled tick is refused', $st($run(fn() => $ap->savePolicy(['doc_type' => 'journal', 'enabled' => ['1'], 'threshold' => '0']))) === 'failed' && $pol() === $before);
check('a list as the threshold is refused', $st($run(fn() => $ap->savePolicy(['doc_type' => 'journal', 'enabled' => '1', 'threshold' => ['5']]))) === 'failed' && $pol() === $before);
check('a good policy still saves', $st($run(fn() => $ap->savePolicy(['doc_type' => 'vendor_bill', 'enabled' => '1', 'threshold' => '100']))) === 'success');

// Period lock: a list as the date or note is refused and the lock is unchanged.
$pl = new \App\Services\PeriodLockService($c, $s);
$lock = fn() => \App\Services\PeriodLockService::lockDate($c, 1);
check('a good lock date saves', $st($run(fn() => $pl->setLock('2026-11-30', 'Month end'))) === 'success' && $lock() === '2026-11-30');
check('a list as the lock date is refused', $st($run(fn() => $pl->setLock(...[['2026-10-31'], 'x']))) !== 'success' && $lock() === '2026-11-30');
check('a list as the note is refused', $st($run(fn() => $pl->setLock(...['2026-10-31', ['x']]))) !== 'success' && $lock() === '2026-11-30');

// Payroll rules: removing a version needs a real date, so a blank one no longer wipes every version.
$pr = new \App\Services\PayrollService($c, $s);
$rows = fn() => (int)$c->query("SELECT COUNT(*) FROM payroll_rule_sets")->fetch_row()[0];
$r0 = $rows();
check('a blank rules date is refused', $st($run(fn() => $pr->deleteRulesVersion(''))) === 'failed' && $rows() === $r0);
check('an impossible rules date is refused', $st($run(fn() => $pr->deleteRulesVersion('2026-02-31'))) === 'failed' && $rows() === $r0);

// Invoice template styles take lists without crashing.
check('a list as a colour is not a colour', \App\Support\InvoiceStyle::colour(['#fff']) === null);
check('a list as a font is not a font', \App\Support\InvoiceStyle::family(['sans-serif']) === null);
check('a list as a layout is not a layout', \App\Support\InvoiceStyle::layout(['standard']) === null);

// Salary components: deleting one that does not exist says so.
$pc = new \App\Services\PayrollComponentService($c, $s);
check('deleting a component that does not exist is refused', $st($run(fn() => $pc->deleteComponent(0))) === 'failed' && $st($run(fn() => $pc->deleteComponent(99999))) === 'failed');
exit($GLOBALS['nv_fail'] ? 1 : 0);
