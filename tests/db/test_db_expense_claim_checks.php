<?php
// Expense claims: a real expense date (31 Feb must not roll over), a plain amount (no 1e3), single values where a single value
// belongs (a list category/employee/name must not be stored as "Array" or read as 1), and a refused claim leaves no row behind.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function own_employee_id() { return 0; }
    public function employee_scope($m) { return null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
    public function currency_tag() { return 'FJD'; }
    public function can_access($p) { return true; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
\App\Services\ChartProvisioner::provision($c, 1);
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("INSERT INTO employee_list (tenant_id,employee_code,firstname,lastname,date_of_joining,salary,status,delete_flag) VALUES (1,'E1','Ann','Lee','2025-01-01',1000,1,0)");
$emp = (int)$c->insert_id;
$svc = new \App\Services\ExpenseClaimService($c, new SystemSettings());
$good = ['employee_id' => (string)$emp, 'claim_date' => '2026-03-02', 'category' => 'Travel & Lodging', 'amount' => '25.50', 'description' => 'Taxi'];
$run = function (callable $f) { try { return json_decode($f(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$sub = fn(array $o = []) => $run(fn() => $svc->submit($o + $good));
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM expense_reports")->fetch_row()[0];
$refused = function (string $name, array $o) use ($sub, $n) { $b = $n(); $r = $sub($o); check($name, ($r['status'] ?? '') === 'failed' && $n() === $b); };

$refused('31 February as the expense date is refused', ['claim_date' => '2026-02-31']);
$refused('text as the expense date is refused', ['claim_date' => 'yesterday']);
$refused('1e3 as the amount is refused', ['amount' => '1e3']);
$refused('text as the amount is refused', ['amount' => 'abc']);
$refused('a negative amount is refused', ['amount' => '-5']);
foreach (['employee_id', 'claim_date', 'category', 'amount', 'description'] as $f) $refused("a list as $f is refused", [$f => ['x']]);
$refused('a description over 2000 characters is refused', ['description' => str_repeat('d', 2001)]);
$r = $sub();
check('a good claim is submitted', ($r['status'] ?? '') === 'success');
$id = (int)($r['id'] ?? 0);
check('the stored category is the real one', $c->query("SELECT category FROM expense_reports WHERE id=$id")->fetch_row()[0] === 'Travel & Lodging');

$cats = fn() => (int)$c->query("SELECT COUNT(*) FROM expense_categories WHERE tenant_id = 1")->fetch_row()[0];
$cat = function (array $o) use ($svc, $run, $cats) { $b = $cats(); $r = $run(fn() => $svc->saveCategory($o)); return [$r['status'] ?? '', $cats() === $b]; };
check('a list as a category name is refused', $cat(['name' => ['x']])[0] === 'failed');
check('a list as a category id is refused', $cat(['id' => ['1'], 'name' => 'Hijack'])[0] === 'failed');
check('a list as a category account is refused', $cat(['name' => 'Gifts', 'account_id' => ['1']])[0] === 'failed');
check('a list as a category status is refused', $cat(['name' => 'Gifts', 'status' => ['0']])[0] === 'failed');
check('editing a category that does not exist is refused', $cat(['id' => '99999', 'name' => 'Ghost'])[0] === 'failed');
check('a good category is saved', $cat(['name' => 'Gifts'])[0] === 'success');

$ap = $run(fn() => $svc->approve($id, 0, ''));
$exp = (int)$c->query("SELECT id FROM account_list WHERE tenant_id=1 AND type LIKE '%xpense%' AND delete_flag=0 LIMIT 1")->fetch_row()[0];
$ap = $run(fn() => $svc->approve($id, $exp, 'ok'));
check('the claim is approved', ($ap['status'] ?? '') === 'success');
$bank = (int)($c->query("SELECT id FROM account_list WHERE tenant_id=1 AND type='Bank' AND delete_flag=0 AND status=1 LIMIT 1")->fetch_row()[0] ?? 0);
if (!$bank) { $c->query("INSERT INTO account_list (tenant_id,code,name,type,status,delete_flag) VALUES (1,'1099','Test Bank','Bank',1,0)") or die($c->error); $bank = (int)$c->insert_id; }
check('31 February as a payment date is refused', ($run(fn() => $svc->reimburse([$id], $bank, '2026-02-31'))['status'] ?? '') === 'failed');
check('text as a payment date is refused', ($run(fn() => $svc->reimburse([$id], $bank, 'soon'))['status'] ?? '') === 'failed');
check('the claim is still unpaid', $c->query("SELECT status FROM expense_reports WHERE id=$id")->fetch_row()[0] === 'approved');
$rb = $run(fn() => $svc->reimburse([$id], $bank, date('Y-m-d')));
check('a good reimbursement works', ($rb['status'] ?? '') === 'success'); if (($rb['status'] ?? '') !== 'success') echo json_encode($rb), "\n";
