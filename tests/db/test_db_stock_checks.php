<?php
// Stock adjustments, transfers, warehouses and counts: single values where a single value belongs (a list product id
// adjusted product 1), plain quantities and costs that fit the columns (no 1e3, no negative cost), real count dates,
// notes/references that are refused rather than cut or stored as "Array", and a refused request changes nothing.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
    public function currency_tag($t = null) { return ' (FJD)'; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("INSERT INTO product_list (id, tenant_id, product_code, name, unit, cost_price, selling_price, stock_quantity, status, delete_flag) VALUES (1,1,'W1','Widget','ea',5,50,0,1,0),(2,1,'W2','Gadget','ea',5,50,0,1,0),(3,2,'W3','Other','ea',5,50,0,1,0)");
$c->query("INSERT INTO warehouses (id, tenant_id, name, status) VALUES (31, 1, 'Mine', 1), (32, 2, 'Theirs', 1)");
$S = new SystemSettings();
$inv = new \App\Services\InventoryService($c, $S);
$run = function (callable $f) { try { return json_decode($f(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$qty = fn(int $p) => (float)$c->query("SELECT stock_quantity FROM product_list WHERE id=$p")->fetch_row()[0];
$logs = fn() => (int)$c->query("SELECT COUNT(*) FROM inventory_logs")->fetch_row()[0];
$adj = fn(array $o = []) => $run(fn() => $inv->saveStockAdjustment($o + ['product_id' => '1', 'type' => 'in', 'qty' => '10', 'unit_cost' => '5', 'warehouse_id' => '', 'reference' => 'R', 'notes' => 'n']));
$refused = function (string $name, array $o) use ($adj, $qty, $logs) { $q = [$qty(1), $qty(2)]; $l = $logs(); check($name, ($adj($o)['status'] ?? '') === 'failed' && [$qty(1), $qty(2)] === $q && $logs() === $l); };

foreach (['product_id', 'type', 'qty', 'unit_cost', 'warehouse_id', 'reference', 'notes', 'is_absolute'] as $f) $refused("a list as $f is refused", [$f => ['2']]);
$refused('1e3 as the quantity is refused', ['qty' => '1e3']);
$refused('text as the quantity is refused', ['qty' => 'abc']);
$refused('a quantity too big for the column is refused', ['qty' => '99999999999999']);
$refused('1e1 as the cost is refused', ['unit_cost' => '1e1']);
$refused('a negative cost is refused', ['unit_cost' => '-5']);
$refused('text as the cost is refused', ['unit_cost' => 'abc']);
$refused('a reference over 100 characters is refused', ['reference' => str_repeat('r', 101)]);
$refused('notes over 2000 characters are refused', ['notes' => str_repeat('n', 2001)]);
$refused('text as the product id is refused', ['product_id' => 'abc']);
$refused('another company\'s product is refused', ['product_id' => '3']);
$refused('another company\'s warehouse is refused', ['warehouse_id' => '32']);
$refused('text as the warehouse is refused', ['warehouse_id' => 'abc']);
$refused('an unknown type is refused', ['type' => 'hacked']);
$ok = $adj();
check('a good stock-in works', ($ok['status'] ?? '') === 'success' && $qty(1) === 10.0);
check('a stock-out works', ($adj(['type' => 'out', 'qty' => '4'])['status'] ?? '') === 'success' && $qty(1) === 6.0);
check('a count to an absolute figure works', ($adj(['type' => 'adjustment', 'is_absolute' => '1', 'qty' => '8'])['status'] ?? '') === 'success' && $qty(1) === 8.0);
check('taking out more than there is is refused', ($adj(['type' => 'out', 'qty' => '99'])['status'] ?? '') === 'failed' && $qty(1) === 8.0);

$wh = new \App\Services\WarehouseStockService($c, $S);
$nw = fn() => (int)$c->query("SELECT COUNT(*) FROM warehouses")->fetch_row()[0];
$cw = fn($n, $l = '') => $run(fn() => $wh->create($n, $l));
$n0 = $nw();
check('a warehouse name over 150 characters is refused', ($cw(str_repeat('w', 151))['status'] ?? '') === 'failed' && $nw() === $n0);
check('a location over 500 characters is refused', ($cw('Annex', str_repeat('l', 501))['status'] ?? '') === 'failed' && $nw() === $n0);
check('a good warehouse is created', ($cw('Annex', 'Back lot')['status'] ?? '') === 'success' && $nw() === $n0 + 1);

$tr = fn(array $o = []) => $run(fn() => $wh->transfer(...array_values(array_replace(['p' => 1, 'f' => 0, 't' => 31, 'q' => 3.0, 'n' => 'move'], $o))));
$tl = fn() => (int)$c->query("SELECT COUNT(*) FROM warehouse_transfers")->fetch_row()[0];
$l0 = $tl();
check('a transfer with notes over 500 characters is refused', ($tr(['n' => str_repeat('n', 501)])['status'] ?? '') === 'failed' && $tl() === $l0);
check('a quantity too big for the column is refused on transfer', ($tr(['q' => 1.0e14])['status'] ?? '') === 'failed' && $tl() === $l0);
check('a good transfer works', ($tr()['status'] ?? '') === 'success' && $tl() === $l0 + 1);

$st = new \App\Services\StockTakeService($c, $S);
$cnt = fn() => (int)$c->query("SELECT COUNT(*) FROM stock_counts")->fetch_row()[0];
$cc = fn(array $o = []) => $run(fn() => $st->create(...array_values(array_replace(['w' => 0, 'd' => date('Y-m-d'), 's' => 'all', 'n' => 'q1'], $o))));
$n1 = $cnt();
check('31 February as the count date is refused', ($cc(['d' => '2026-02-31'])['status'] ?? '') === 'failed' && $cnt() === $n1);
check('text as the count date is refused, not turned into today', ($cc(['d' => 'soon'])['status'] ?? '') === 'failed' && $cnt() === $n1);
check('count notes over 500 characters are refused, not cut', ($cc(['n' => str_repeat('n', 501)])['status'] ?? '') === 'failed' && $cnt() === $n1);
check('another company\'s warehouse is refused for a count', ($cc(['w' => 32])['status'] ?? '') === 'failed' && $cnt() === $n1);
check('an unknown scope is refused', ($cc(['s' => 'everything'])['status'] ?? '') === 'failed' && $cnt() === $n1);
$r = $cc();
check('a good count starts', ($r['status'] ?? '') === 'success');
$cid = (int)$r['id'];
$sv = fn(array $a) => $run(fn() => $st->saveCounts($cid, $a));
check('1e3 as a counted quantity is refused', ($sv([1 => '1e3'])['status'] ?? '') === 'failed');
check('a counted quantity too big for the column is refused', ($sv([1 => '99999999999'])['status'] ?? '') === 'failed');
check('a list as a counted quantity is refused', ($sv([1 => ['3']])['status'] ?? '') === 'failed');
check('a good counted quantity is saved', ($sv([1 => '9', 2 => '0'])['status'] ?? '') === 'success');
check('counting a product that is not on the count is refused', ($sv([999 => '1'])['status'] ?? '') === 'failed');
check('posting a count that does not exist is refused', ($run(fn() => $st->post(99999))['status'] ?? '') === 'failed');
check('cancelling a count that does not exist is refused', ($run(fn() => $st->cancel(99999))['status'] ?? '') === 'failed');
check('a count posts', ($run(fn() => $st->post($cid))['status'] ?? '') === 'success' && $qty(1) === 12.0);
