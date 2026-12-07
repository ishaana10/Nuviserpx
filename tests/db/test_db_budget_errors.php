<?php
// Budget entry: a bad amount is reported against the account's code and name (not an internal id), and "1e3" is not read as 1000.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
use App\Services\BudgetService;
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("INSERT INTO account_list (id, tenant_id, code, name, type, normal_balance, description) VALUES (500, 1, '4010', 'Sales Revenue', 'Revenue', 'credit', '')");
$svc = new BudgetService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);

check('1e3 is not a plain number', BudgetService::cleanAmount('1e3') === null && BudgetService::cleanAmount('2E2') === null);
check('plain amounts still work', BudgetService::cleanAmount('1,250.5') === 1250.5 && BudgetService::cleanAmount(' 7 ') === 7.0 && BudgetService::cleanAmount('') === 0.0 && BudgetService::cleanAmount('.5') === 0.5);

$r = $j($svc->saveBudget(['fy_start' => '2026-01-01', 'amount' => [500 => array_fill(0, 12, '')], 'annual' => [500 => 'abc']]));
check('a bad yearly amount is refused', ($r['status'] ?? '') === 'failed');
check('the message names the account, not its id', str_contains($r['msg'] ?? '', 'Sales Revenue') && !str_contains($r['msg'] ?? '', '#500'));
$cells = array_fill(0, 12, ''); $cells[2] = '-5';
$r = $j($svc->saveBudget(['fy_start' => '2026-01-01', 'amount' => [500 => $cells]]));
check('a bad month names the account and the month', str_contains($r['msg'] ?? '', 'Sales Revenue') && str_contains($r['msg'] ?? '', 'Mar'));
exit($GLOBALS['nv_fail'] ? 1 : 0);
