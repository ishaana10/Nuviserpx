<?php
/** An account group or account cannot repeat a name that differs only by capitals or stray spaces, whatever the column collation. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : ($k === 'type' ? 1 : null); }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
    public function currency_tag() { return 'FJD'; }
    public function can_access($p) { return true; }
}
[$c, $db] = nv_fresh_db();
// A database imported with a case-sensitive collation (as the demo one is) must behave the same.
$c->query("ALTER TABLE group_list MODIFY `name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL");
$c->query("ALTER TABLE account_list MODIFY `name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL");
$svc = new \App\Services\AccountService($c, new SystemSettings());
$st = fn($j) => json_decode($j, true)['status'] ?? '';
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM group_list WHERE tenant_id = 1 AND delete_flag = 0")->fetch_row()[0];

check('a first group is accepted', $st($svc->saveGroup(['name' => 'Petty Things', 'type' => 1])) === 'success');
$count = $n();
check('same name, different capitals, is refused', $st($svc->saveGroup(['name' => 'petty things', 'type' => 1])) === 'failed' && $n() === $count);
check('same name with spaces around it is refused', $st($svc->saveGroup(['name' => '  PETTY THINGS ', 'type' => 1])) === 'failed' && $n() === $count);
$id = (int)$c->query("SELECT id FROM group_list WHERE name = 'Petty Things'")->fetch_row()[0];
check('saving a group again under its own name still works', $st($svc->saveGroup(['id' => $id, 'name' => 'PETTY THINGS', 'type' => 1])) === 'success');

$a = $st($svc->saveAccount(['name' => 'Office Snacks', 'type' => 'Expense', 'status' => 1]));
check('an account is accepted', $a === 'success');
check('an account with the same name in other capitals is refused', $st($svc->saveAccount(['name' => 'office snacks', 'type' => 'Expense', 'status' => 1])) === 'failed');
exit($GLOBALS['nv_fail'] ? 1 : 0);
