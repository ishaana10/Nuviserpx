<?php
// Delivery notes: real dates (31 Feb must not roll over), single values where a single value belongs (a list order id
// delivered against order 1), plain quantities, own warehouse only, over-long notes refused rather than cut, a quote's
// valid-until a real date, and a refused delivery leaves nothing behind.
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
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha','a@x.fj','customer')");
$c->query("INSERT INTO warehouses (id, tenant_id, name, status) VALUES (31, 1, 'Mine', 1), (32, 2, 'Theirs', 1)");
foreach ([1, 2] as $o) {
    $c->query("INSERT INTO sales_order_list (id,tenant_id,order_no,party_id,order_date,type,status,delivery_mode) VALUES ($o,1,'SO-$o',1,CURDATE(),'sales','confirmed',1)");
    $c->query("INSERT INTO sales_order_items (sales_order_id,item_name,qty,unit_price,amount) VALUES ($o,'Service $o',10,5,50)");
}
$line1 = (int)$c->query("SELECT id FROM sales_order_items WHERE sales_order_id=1")->fetch_row()[0];
$line2 = (int)$c->query("SELECT id FROM sales_order_items WHERE sales_order_id=2")->fetch_row()[0];
$S = new SystemSettings();
$svc = new \App\Services\DeliveryService($c, $S);
$run = function (callable $f) { try { return json_decode($f(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$dn = fn() => (int)$c->query("SELECT COUNT(*) FROM delivery_notes")->fetch_row()[0];
$deliv = fn(int $l) => (float)$c->query("SELECT delivered_qty FROM sales_order_items WHERE id=$l")->fetch_row()[0];
$create = fn(array $o = []) => $run(fn() => $svc->createDelivery($o + ['order_id' => '1', 'delivery_date' => date('Y-m-d'), 'warehouse_id' => '', 'notes' => 'n', 'qty' => [$line1 => '2']]));
$refused = function (string $name, array $o) use ($create, $dn, $deliv, $line1, $line2) { $n = $dn(); $d1 = $deliv($line1); $d2 = $deliv($line2); check($name, ($create($o)['status'] ?? '') === 'failed' && $dn() === $n && $deliv($line1) === $d1 && $deliv($line2) === $d2); };

$refused('31 February as the delivery date is refused', ['delivery_date' => '2026-02-31']);
$refused('text as the delivery date is refused', ['delivery_date' => 'today']);
foreach (['order_id', 'delivery_date', 'warehouse_id', 'notes'] as $f) $refused("a list as $f is refused", [$f => ['1']]);
$refused('a list of order ids does not deliver against order 1', ['order_id' => ['2']]);
$refused('text as the order id is refused', ['order_id' => 'abc']);
$refused('qty as a single value is refused', ['qty' => '2']);
$refused('a list inside a quantity is refused', ['qty' => [$line1 => ['2']]]);
$refused('1e1 as a quantity is refused', ['qty' => [$line1 => '1e1']]);
$refused('text as a quantity is refused', ['qty' => [$line1 => 'abc']]);
$refused('a negative quantity is refused', ['qty' => [$line1 => '-1']]);
$refused('more than is left is refused', ['qty' => [$line1 => '11']]);
$refused('a line of another order is refused', ['qty' => [$line2 => '2']]);
$refused('no quantity at all is refused', ['qty' => [$line1 => '0']]);
$refused('another company\'s warehouse is refused', ['warehouse_id' => '32']);
$refused('a warehouse that does not exist is refused', ['warehouse_id' => '999']);
$refused('notes over 500 characters are refused', ['notes' => str_repeat('n', 501)]);
$refused('an order that does not exist is refused', ['order_id' => '999']);

$r = $create();
check('a good delivery is recorded', ($r['status'] ?? '') === 'success' && $deliv($line1) === 2.0);
$id = (int)($r['id'] ?? 0);
$r2 = $create(['warehouse_id' => '31', 'qty' => [$line1 => '3']]);
check('a good delivery from an own warehouse is recorded', ($r2['status'] ?? '') === 'success' && $deliv($line1) === 5.0);

$cancel = fn($i) => $run(fn() => $svc->cancelDelivery($i));
check('cancelling a note that does not exist is refused', ($cancel(99999)['status'] ?? '') === 'failed');
check('a delivery can be cancelled and frees its quantity', ($cancel($id)['status'] ?? '') === 'success' && $deliv($line1) === 3.0);
check('cancelling twice is refused', ($cancel($id)['status'] ?? '') === 'failed' && $deliv($line1) === 3.0);

$png = 'data:image/png;base64,' . base64_encode(random_bytes(300));
$id2 = (int)$r2['id'];
$sign = fn(string $n, string $s) => $run(fn() => $svc->signNote($id2, $n, $s, 1));
check('a one-letter receiver name is refused', ($sign('A', $png)['status'] ?? '') === 'failed');
check('a name over 150 characters is refused', ($sign(str_repeat('n', 151), $png)['status'] ?? '') === 'failed');

$q = fn(string $d) => $run(fn() => (new \App\Services\QuotationService($c, $S))->extend(1, $d));
$c->query("UPDATE sales_order_list SET status='proforma', delivery_mode=0, type='quote' WHERE id=2");
$ext = fn(string $d) => $run(fn() => (new \App\Services\QuotationService($c, $S))->extend(2, $d));
$future = date('Y') + 1;
check('31 February as a quote valid-until date is refused', ($ext("$future-02-31")['status'] ?? '') === 'failed');
check('text as a quote valid-until date is refused', ($ext('later')['status'] ?? '') === 'failed');
check('a real future valid-until date is accepted', ($ext("$future-03-15")['status'] ?? '') === 'success');
