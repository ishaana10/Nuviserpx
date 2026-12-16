<?php
// Currencies, tax rates and budgets: single values where a single value belongs (a list used to be saved as
// "Array", or to edit/delete record 1), text and rates that fit their column (refused, not errored), unknown options
// refused instead of silently replaced, missing records reported, and real calendar dates (31 February refused).
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function can_access($p) { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$S = new SystemSettings();
$j = fn($x) => json_decode($x, true);
$run = function (callable $f) use ($j) { try { return $j($f()); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$count = fn(string $t) => (int)$c->query("SELECT COUNT(*) FROM `$t`")->fetch_row()[0];

// Currencies
$cur = new \App\Services\CurrencyService($c, $S);
$ok = ['code' => 'XQZ', 'name' => 'Test Dollar', 'symbol' => '$', 'exchange_rate' => '2.2'];
$save = fn(array $o = []) => $run(function () use ($cur, $ok, $o) { $_POST = array_replace($ok, $o); return $cur->save_currency(); });
$n0 = $count('currencies');
foreach (['code', 'name', 'symbol', 'exchange_rate', 'id', 'is_default'] as $f) check("currency: a list as $f is refused", ($save([$f => ['x']])['status'] ?? '') === 'failed' && $count('currencies') === $n0);
check('currency: a name over 100 characters is refused', ($save(['name' => str_repeat('n', 101)])['status'] ?? '') === 'failed' && $count('currencies') === $n0);
check('currency: a symbol over 10 characters is refused', ($save(['symbol' => str_repeat('$', 11)])['status'] ?? '') === 'failed' && $count('currencies') === $n0);
check('currency: a rate too big for the column is refused', ($save(['exchange_rate' => '99999999'])['status'] ?? '') === 'failed' && $count('currencies') === $n0);
check('currency: editing one that does not exist is refused', ($save(['id' => '99999'])['status'] ?? '') === 'failed' && $count('currencies') === $n0);
check('currency: a good one is saved', ($save()['status'] ?? '') === 'success' && $count('currencies') === $n0 + 1);
$cid = (int)$c->query("SELECT id FROM currencies WHERE code='XQZ'")->fetch_row()[0];
$del = fn(array $p) => $run(function () use ($cur, $p) { $_POST = $p; return $cur->delete_currency(); });
check('currency: deleting with a list as the id deletes nothing', ($del(['id' => [(string)$cid]])['status'] ?? '') === 'failed' && $count('currencies') === $n0 + 1);
check('currency: deleting one that does not exist says so', ($del(['id' => '99999'])['status'] ?? '') === 'failed');
check('currency: a good delete works', ($del(['id' => (string)$cid])['status'] ?? '') === 'success' && $count('currencies') === $n0);

// Tax rates
$tax = new \App\Services\TaxService($c, $S);
$tg = ['name' => 'Test VAT', 'rate' => '15', 'applies_to' => 'both'];
$ts = fn(array $o = []) => $run(fn() => $tax->saveCode(array_replace($tg, $o)));
$t0 = $count('tax_codes');
foreach (['name', 'rate', 'applies_to', 'id', 'is_default'] as $f) check("tax: a list as $f is refused", ($ts([$f => ['x']])['status'] ?? '') === 'failed' && $count('tax_codes') === $t0);
check('tax: a name over 150 characters is refused', ($ts(['name' => str_repeat('n', 151)])['status'] ?? '') === 'failed' && $count('tax_codes') === $t0);
check('tax: an unknown "applies to" is refused, not turned into both', ($ts(['applies_to' => 'weird'])['status'] ?? '') === 'failed' && $count('tax_codes') === $t0);
check('tax: editing a rate that does not exist is refused', ($ts(['id' => '99999'])['status'] ?? '') === 'failed' && $count('tax_codes') === $t0);
check('tax: a good rate is saved', ($ts()['status'] ?? '') === 'success' && $count('tax_codes') === $t0 + 1);

// Budgets
$acc = new \App\Services\BudgetService($c, $S);
check('budget: 31 February as the year start is refused', ($run(fn() => $acc->saveBudget(['fy_start' => '2026-02-31', 'amount' => []]))['status'] ?? '') === 'failed');
check('budget: a list as the year start is refused', ($run(fn() => $acc->saveBudget(['fy_start' => ['2026-01-01'], 'amount' => []]))['status'] ?? '') === 'failed');
check('budget: a good year start is accepted', ($run(fn() => $acc->saveBudget(['fy_start' => '2026-01-01', 'amount' => []]))['status'] ?? '') === 'success');
exit($GLOBALS['nv_fail'] ? 1 : 0);
