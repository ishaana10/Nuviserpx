<?php
// Fixed assets: real dates (31 Feb must not roll over), plain numbers within what the column can hold, a known status/method,
// single values where a single value belongs, own assets only, and a refused save leaves nothing behind.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$svc = new \App\Services\FixedAssetService($c, new SystemSettings());
$good = ['asset_number' => 'A-1', 'asset_name' => 'Laptop', 'purchase_date' => '2026-03-02', 'purchase_price' => '1200.50', 'asset_type' => 'Computer Equipment',
    'dep_start_date' => '2026-03-02', 'dep_method' => 'Straight Line', 'averaging_method' => 'Full Month', 'dep_calc_by' => 'rate', 'dep_rate' => '20',
    'effective_life_years' => '0', 'cost_limit' => '0', 'residual_value' => '100', 'status' => 'draft'];
$run = function (callable $f) { try { return json_decode($f(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$save = fn(array $o = []) => $run(fn() => $svc->save_asset($o + $good));
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM fixed_assets")->fetch_row()[0];
$k = 0;
$refused = function (string $name, array $o) use ($save, $n, &$k) { $b = $n(); $r = $save($o + ['asset_number' => 'R-' . (++$k)]); check($name, ($r['status'] ?? '') === 'failed' && $n() === $b); };

$refused('31 February as the purchase date is refused', ['purchase_date' => '2026-02-31']);
$refused('31 April as the depreciation start is refused', ['dep_start_date' => '2026-04-31']);
$refused('text as the warranty expiry is refused', ['warranty_expiry' => 'next year']);
$refused('depreciation starting before purchase is refused', ['dep_start_date' => '2026-01-01']);
foreach (['purchase_price', 'dep_rate', 'effective_life_years', 'cost_limit', 'residual_value'] as $f) {
    $refused("1e3 as $f is refused", [$f => '1e3']);
    $refused("text as $f is refused", [$f => 'abc']);
    $refused("a negative $f is refused", [$f => '-1']);
}
$refused('a rate over 100 is refused', ['dep_rate' => '150']);
$refused('a price too big for the column is refused', ['purchase_price' => '99999999999']);
$refused('a residual value above the price is refused', ['residual_value' => '5000']);
$refused('an unknown depreciation method is refused', ['dep_method' => 'Magic']);
$refused('an unknown averaging method is refused', ['averaging_method' => 'Whenever']);
$refused('an unknown calculation basis is refused', ['dep_calc_by' => 'vibes']);
$refused('a status of disposed cannot be set by a save', ['status' => 'disposed']);
$refused('an unknown status is refused', ['status' => 'hacked']);
$refused('a name over 250 characters is refused', ['asset_name' => str_repeat('n', 251)]);
$refused('a number over 50 characters is refused', ['asset_number' => str_repeat('1', 51)]);
$refused('a serial number over 100 characters is refused', ['serial_number' => str_repeat('s', 101)]);
$refused('an asset type over 100 characters is refused', ['asset_type' => str_repeat('t', 101)]);
$refused('a description over 5000 characters is refused', ['description' => str_repeat('d', 5001)]);
foreach (['asset_name', 'asset_number', 'purchase_date', 'purchase_price', 'status', 'dep_method', 'description', 'id'] as $f) $refused("a list as $f is refused", [$f => ['x']]);
$b = $n();
check('a whitespace-only name is refused', ($save(['asset_number' => 'W1', 'asset_name' => '   '])['status'] ?? '') === 'failed' && $n() === $b);

$r = $save();
check('a good asset is saved', ($r['status'] ?? '') === 'success');
$id = (int)($r['id'] ?? 0);
check('the stored price is exact', $c->query("SELECT purchase_price FROM fixed_assets WHERE id=$id")->fetch_row()[0] === '1200.50');
check('a duplicate asset number is refused', ($save()['status'] ?? '') === 'failed');
check('an edit works', ($save(['id' => (string)$id, 'asset_name' => 'Laptop 2'])['status'] ?? '') === 'success' && $c->query("SELECT asset_name FROM fixed_assets WHERE id=$id")->fetch_row()[0] === 'Laptop 2');
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO fixed_assets (tenant_id, asset_number, asset_name) VALUES (2,'OTHER','Other company asset')") or die($c->error);
$oid = (int)$c->insert_id;
check('a list as the id does not edit asset 1', ($save(['id' => [(string)$id], 'asset_number' => 'H1', 'asset_name' => 'Hijack'])['status'] ?? '') === 'failed' && $c->query("SELECT asset_name FROM fixed_assets WHERE id=$id")->fetch_row()[0] === 'Laptop 2');
check('editing another company\'s asset is refused', ($save(['id' => (string)$oid, 'asset_number' => 'OTHER2', 'asset_name' => 'Stolen'])['status'] ?? '') === 'failed' && $c->query("SELECT asset_name FROM fixed_assets WHERE id=$oid")->fetch_row()[0] === 'Other company asset');
check('editing an asset that does not exist is refused', ($save(['id' => '99999', 'asset_number' => 'G1'])['status'] ?? '') === 'failed');

$del = fn($i) => $run(fn() => $svc->delete_asset(['id' => $i]));
check('a list as the delete id deletes nothing', ($del(['1'])['status'] ?? '') === 'failed' && $n() === 2);
check('deleting another company\'s asset is refused', ($del((string)$oid)['status'] ?? '') === 'failed' && (int)$c->query("SELECT COUNT(*) FROM fixed_assets WHERE id=$oid")->fetch_row()[0] === 1);
check('deleting an asset that does not exist says so', str_contains($del('99999')['msg'] ?? '', 'not found'));
check('deleting your own asset works', ($del((string)$id)['status'] ?? '') === 'success');
