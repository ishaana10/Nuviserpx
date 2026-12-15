<?php
// Depreciation run and disposal: real dates (31 Feb must not roll over), plain proceeds, single values where a single value
// belongs (a list id was read as asset 1), own accounts only, and a refused disposal leaves the asset untouched.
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
\App\Services\ChartProvisioner::provision($c, 1);
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$S = new SystemSettings();
$fa = new \App\Services\FixedAssetService($c, $S);
$svc = new \App\Services\AssetService($c, $S);
$run = function (callable $f) { try { return json_decode($f(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$r = $run(fn() => $fa->save_asset(['asset_number' => 'D-1', 'asset_name' => 'Van', 'purchase_date' => '2026-01-10', 'purchase_price' => '1000', 'dep_start_date' => '2026-01-10',
    'dep_method' => 'Straight Line', 'averaging_method' => 'Full Month', 'dep_calc_by' => 'rate', 'dep_rate' => '20', 'status' => 'registered']));
$id = (int)$r['id'];
$accts = array_column($c->query("SELECT id FROM account_list WHERE tenant_id = 1 AND delete_flag = 0 ORDER BY id LIMIT 3")->fetch_all(MYSQLI_ASSOC), 'id');
[$cost, $cash] = [(int)$accts[0], (int)$accts[1]];
$status = fn() => $c->query("SELECT status FROM fixed_assets WHERE id=$id")->fetch_row()[0];
$jn = fn() => (int)$c->query("SELECT COUNT(*) FROM journal_entries")->fetch_row()[0];
$dis = fn(array $o = []) => $run(fn() => $svc->dispose($o + ['id' => (string)$id, 'disposal_date' => '2026-01-20', 'proceeds' => '100', 'proceeds_account_id' => (string)$cash, 'cost_account_id' => (string)$cost]));
$refused = function (string $name, array $o) use ($dis, $status, $jn) { $j = $jn(); $r = $dis($o); check($name, ($r['status'] ?? '') === 'failed' && $status() === 'registered' && $jn() === $j); };

foreach (['2026-02-31', '2026-04-31', 'soon'] as $d) $refused("'$d' as the disposal date is refused", ['disposal_date' => $d]);
foreach (['1e3', 'abc', '-5'] as $p) $refused("'$p' as the proceeds is refused", ['proceeds' => $p]);
foreach (['id', 'disposal_date', 'proceeds', 'proceeds_account_id', 'cost_account_id'] as $f) $refused("a list as $f is refused", [$f => ['1']]);
$refused('an account that is not this company\'s is refused', ['cost_account_id' => '99999']);

foreach (['2026-02-31', 'later', '2026-13-01'] as $d) {
    $n = (int)$c->query("SELECT COUNT(*) FROM asset_depreciation")->fetch_row()[0];
    check("'$d' as the depreciation date is refused", ($run(fn() => $svc->run($d))['status'] ?? '') === 'failed' && (int)$c->query("SELECT COUNT(*) FROM asset_depreciation")->fetch_row()[0] === $n);
}
$ok = $dis();
check('a good disposal works ' . json_encode($ok), ($ok['status'] ?? '') === 'success' && $status() === 'disposed');
check('disposing twice is refused', ($dis()['status'] ?? '') === 'failed');
