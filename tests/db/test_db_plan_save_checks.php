<?php
/** Plans: real name and code (unique), plain price and whole-number limits, listed cycle/status; assigning needs a real company, plan, status and expiry date. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'type' ? 1 : 1; }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$svc = new \App\Services\PlanService($c, new SystemSettings());
$j = fn($s) => json_decode($s, true);
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM tenant_plans")->fetch_row()[0];
$ok = ['name' => 'Starter', 'code' => 'zzstart', 'price' => '49.50', 'billing_cycle' => 'monthly', 'max_users' => '5', 'max_invoices' => '100', 'max_api_calls' => '1000', 'status' => '1', 'sort_order' => '1'];
$sp = fn(array $o) => $j($svc->savePlan($o + $ok))['status'] ?? '';
$b = $n();
check('a good plan is saved', $sp([]) === 'success' && $n() === $b + 1);
$a = $n();
check('a space-only name is refused', $sp(['name' => '   ', 'code' => 'p2']) === 'failed' && $n() === $a);
check('a code with spaces or symbols is refused, not silently cleaned', $sp(['code' => 'Pro Plan!']) === 'failed' && $n() === $a);
check('the same code in other letters is refused', $sp(['code' => 'ZZSTART']) === 'failed' && $n() === $a);
check('a price of 1e3 is refused', $sp(['code' => 'p3', 'price' => '1e3']) === 'failed' && $n() === $a);
check('a negative price is refused', $sp(['code' => 'p4', 'price' => '-5']) === 'failed' && $n() === $a);
check('a user limit of text is refused', $sp(['code' => 'p5', 'max_users' => 'lots']) === 'failed' && $n() === $a);
check('a negative limit is refused, not zeroed', $sp(['code' => 'p6', 'max_invoices' => '-1']) === 'failed' && $n() === $a);
check('an unlisted billing cycle is refused, not defaulted', $sp(['code' => 'p7', 'billing_cycle' => 'weekly']) === 'failed' && $n() === $a);
check('an unlisted status is refused', $sp(['code' => 'p8', 'status' => '5']) === 'failed' && $n() === $a);
check('blank price and limits are fine (free, unlimited)', $sp(['code' => 'free', 'name' => 'Free', 'price' => '', 'max_users' => '', 'max_invoices' => '', 'max_api_calls' => '']) === 'success' && $n() === $a + 1);
$pid = (int)$c->query("SELECT id FROM tenant_plans WHERE code='zzstart'")->fetch_row()[0];
check('editing a plan with its own code works', $sp(['id' => $pid, 'name' => 'Starter 2']) === 'success');
check('editing a plan that does not exist is refused', $sp(['id' => 99999, 'code' => 'ghost']) === 'failed');
check('deleting a plan that does not exist is refused', ($j($svc->deletePlan(99999))['status'] ?? '') === 'failed');
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (50, 'T50', 'Fifty')");
$as = fn(array $o) => $j($svc->assignPlan($o + ['tenant_id' => 50, 'plan_id' => $pid, 'plan_status' => 'active']))['status'] ?? '';
check('a good assignment works', $as([]) === 'success');
check('a company that does not exist is refused', $as(['tenant_id' => 99999]) === 'failed');
check('a plan that does not exist is refused', $as(['plan_id' => 99999]) === 'failed');
check('an unlisted plan status is refused, not turned into active', $as(['plan_status' => 'frozen']) === 'failed');
check('an expiry date of 31 April is refused', $as(['plan_expires_at' => '2027-04-31']) === 'failed');
check('a real expiry date is saved', $as(['plan_expires_at' => '2027-04-30']) === 'success');
exit($GLOBALS['nv_fail'] ? 1 : 0);
