<?php
// Chart of accounts: list values refused (a list used to be stored as the text "Array"), over-long text refused, a status of 0 or 1,
// editing or deleting an account or group that is not this company's reports "not found" instead of success, and a nested list
// in a bulk selection is not read as account 1.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
    public function currency_tag() { return 'FJD'; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO account_list (id, tenant_id, code, name, type, normal_balance) VALUES (601, 1, '5601', 'Own expense', 'Expense', 'debit'), (602, 1, '5602', 'Other own expense', 'Expense', 'debit'), (701, 2, '5701', 'Their expense', 'Expense', 'debit')");
$c->query("INSERT INTO group_list (id, tenant_id, name, type, status) VALUES (801, 1, 'Own group', 1, 1), (802, 2, 'Their group', 1, 1)");
$svc = new \App\Services\AccountService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);
$good = ['name' => 'Zebra stationery', 'code' => '', 'type' => 'Expense', 'tax_rate' => 'Tax Exempt (0%)', 'description' => '', 'status' => '1'];
$run = function (callable $f) { try { return $f(); } catch (\Throwable $e) { return ['status' => 'CRASH ' . get_class($e) . ' ' . $e->getMessage()]; } };
$save = fn(array $o = []) => $run(fn() => $j($svc->saveAccount($o + $good)));
$st = fn(array $o = []) => $save($o)['status'] ?? '';
$count = fn() => (int)$c->query("SELECT COUNT(*) FROM account_list WHERE tenant_id = 1 AND delete_flag = 0")->fetch_row()[0];
$refused = function (string $name, array $o) use ($st, $count) { $n = $count(); check($name, $st($o) === 'failed' && $count() === $n); };
foreach (['name', 'code', 'type', 'tax_rate', 'description', 'status', 'bank_name', 'account_number', 'currency', 'id'] as $f) {
    $refused("a list as $f is refused, not stored", [$f => ['x']]);
}
check('no account was stored with the name "Array"', (int)$c->query("SELECT COUNT(*) FROM account_list WHERE name = 'Array' OR type = 'Array'")->fetch_row()[0] === 0);
$refused('a name over 150 characters is refused', ['name' => str_repeat('n', 151)]);
$refused('a description over 1000 characters is refused', ['description' => str_repeat('d', 1001)]);
$refused('a tax rate label over 100 characters is refused', ['tax_rate' => str_repeat('t', 101)]);
$refused('a bank name over 150 characters is refused', ['bank_name' => str_repeat('b', 151)]);
$refused('an account number over 100 characters is refused', ['account_number' => str_repeat('9', 101)]);
foreach (['2', 'x', '-1'] as $bad) $refused("a status of '$bad' is refused", ['status' => $bad]);
$refused('editing an account that does not exist is refused', ['id' => '99999', 'name' => 'Ghost']);
$refused("editing another company's account is refused", ['id' => '701', 'name' => 'Taken over']);
check("another company's account was left alone", $c->query("SELECT name FROM account_list WHERE id = 701")->fetch_row()[0] === 'Their expense');
$n = $count();
check('a good account is saved', $st() === 'success' && $count() === $n + 1);
check('a good edit is saved', $st(['id' => '601', 'name' => 'Own expense renamed']) === 'success' && $c->query("SELECT name FROM account_list WHERE id = 601")->fetch_row()[0] === 'Own expense renamed');

// groups
$gsave = fn(array $o = []) => $run(fn() => $j($svc->saveGroup($o + ['name' => 'Group A', 'description' => '', 'type' => '1', 'status' => '1'])))['status'] ?? '';
$gcount = fn() => (int)$c->query("SELECT COUNT(*) FROM group_list WHERE tenant_id = 1 AND delete_flag = 0")->fetch_row()[0];
foreach (['name', 'description', 'type', 'status', 'id'] as $f) { $g = $gcount(); check("a list as group $f is refused", $gsave([$f => ['x']]) === 'failed' && $gcount() === $g); }
$g = $gcount(); check('a group name over 150 characters is refused', $gsave(['name' => str_repeat('g', 151)]) === 'failed' && $gcount() === $g);
check('editing a group that does not exist is refused', $gsave(['id' => '99999', 'name' => 'Ghost group']) === 'failed');
check("editing another company's group is refused", $gsave(['id' => '802', 'name' => 'Taken group']) === 'failed' && $c->query("SELECT name FROM group_list WHERE id = 802")->fetch_row()[0] === 'Their group');
check('a good group is saved', $gsave() === 'success');
check('deleting a group that does not exist reports not found', ($j($svc->deleteGroup(99999))['status'] ?? '') === 'failed');
check("deleting another company's group reports not found and leaves it", ($j($svc->deleteGroup(802))['status'] ?? '') === 'failed' && (int)$c->query("SELECT delete_flag FROM group_list WHERE id = 802")->fetch_row()[0] === 0);

// bulk delete: a nested list is skipped, never read as account 1 (or any other)
$c->query("INSERT INTO account_list (id, tenant_id, code, name, type, normal_balance) VALUES (1, 1, '5001', 'Account one', 'Expense', 'debit') ON DUPLICATE KEY UPDATE name = name");
$svc->deleteAccounts([['602']]);
check('a nested list in a bulk delete deletes nothing', (int)$c->query("SELECT COUNT(*) FROM account_list WHERE id IN (1, 602) AND delete_flag = 0")->fetch_row()[0] === 2);
check('a real id in a bulk delete is deleted', $svc->deleteAccounts(['602']) && (int)$c->query("SELECT delete_flag FROM account_list WHERE id = 602")->fetch_row()[0] === 1);
check('input ids ignore lists', \App\Support\Input::ids([['5'], '7', 'x', '0', 9, '-3']) === [7, 9]);
