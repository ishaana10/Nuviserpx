<?php
// Saving a sales order / quote / proforma: own customer and warehouse, real dates, a type and status the form can send, plain numbers
// on every line, at least one line, totals worked out from the lines (not trusted from the browser), list values refused,
// and an edit may only touch this company's own orders.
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
$_SESSION['userdata'] = ['id' => 1, 'type' => 1, 'login_type' => 1];
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha','a@x.fj','customer'),(2,2,'C2','Other','o@x.fj','customer')");
$c->query("INSERT INTO warehouses (id, tenant_id, name, status) VALUES (31, 1, 'Mine', 1), (32, 2, 'Theirs', 1)");
$c->query("INSERT INTO sales_order_list (id, tenant_id, order_no, party_id, order_date, type, total, status) VALUES (700, 2, 'SO-T2', 2, '2026-01-01', 'proforma', 50, 'proforma')");
$c->query("INSERT INTO sales_order_items (sales_order_id, item_name, qty, unit_price, amount) VALUES (700, 'Their line', 1, 50, 50)");
$ct = \App\Core\Container::getInstance();
$s = new SystemSettings();
$ct->singleton(\mysqli::class, $c);
$ct->singleton(\SystemSettings::class, $s);
$svc = new \App\Services\SalesOrderService($c, $s);
$good = ['party_id' => '1', 'order_date' => '2026-03-02', 'type' => 'proforma', 'status' => 'proforma', 'discount' => '0', 'warehouse_id' => '',
    'subtotal' => '999', 'tax_amount' => '999', 'total' => '999',   // the browser's totals are not trusted
    'item_name' => ['Bolts'], 'product_id' => [''], 'item_desc' => [''], 'item_qty' => ['10'], 'item_price' => ['2.50'], 'item_tax_rate' => ['10']];
$save = function (array $o = []) use ($svc, $good) {
    $_POST = $o + $good;
    try { return json_decode($svc->save_sales_order(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . get_class($e) . ' ' . $e->getMessage()]; }
};
$st = fn(array $o = []) => $save($o)['status'] ?? '';
$count = fn() => (int)$c->query("SELECT COUNT(*) FROM sales_order_list WHERE tenant_id = 1")->fetch_row()[0];
$refused = function (string $name, array $o) use ($st, $count) { $n = $count(); check($name, $st($o) === 'failed' && $count() === $n); };

$refused('31 February as the order date is refused', ['order_date' => '2026-02-31']);
$refused('text as the order date is refused', ['order_date' => 'soon']);
$refused('31 April as the quote validity date is refused', ['type' => 'quote', 'valid_until' => '2026-04-31']);
$refused('an order type that is not on the form is refused', ['type' => 'hacked']);
foreach (['paid', 'cancelled', 'hacked', 'converted_to_invoice', 'superseded'] as $bad) $refused("a new order saved with status '$bad' is refused", ['status' => $bad]);
$refused("another company's customer is refused", ['party_id' => '2']);
$refused('a customer that does not exist is refused', ['party_id' => '99999']);
$refused('a blank customer is refused', ['party_id' => '']);
$refused("another company's warehouse is refused", ['warehouse_id' => '32']);
$refused('an order with no lines is refused', ['item_name' => ['']]);
foreach ([['item_qty', '0'], ['item_qty', '-2'], ['item_qty', '1e3'], ['item_qty', 'abc'], ['item_price', '-1'], ['item_price', 'abc'], ['item_price', '1e2'], ['item_tax_rate', '101'], ['item_tax_rate', 'x']] as [$f, $bad]) {
    $refused("line $f of '$bad' is refused", [$f => [$bad]]);
}
$refused('a discount bigger than the order is refused', ['discount' => '500']);
$refused('a discount typed as 1e1 is refused', ['discount' => '1e1']);
$refused('a negative discount is refused', ['discount' => '-1']);
foreach (['party_id', 'order_date', 'type', 'status', 'notes', 'discount', 'order_no', 'warehouse_id'] as $f) $refused("a list as $f is refused, not a crash", [$f => ['1']]);
$refused('a list inside a line quantity is refused, not a crash', ['item_qty' => [['2']]]);
$refused('an order number over 100 characters is refused', ['order_no' => str_repeat('S', 101)]);

$n = $count();
$r = $save();
check('a good order is saved', ($r['status'] ?? '') === 'success' && $count() === $n + 1);
$row = $c->query("SELECT id, subtotal, tax_amount, total FROM sales_order_list WHERE tenant_id = 1 ORDER BY id DESC LIMIT 1")->fetch_assoc();
check('totals come from the lines (25.00 + 2.50 = 27.50), not from the browser', (float)$row['subtotal'] === 25.0 && (float)$row['tax_amount'] === 2.5 && (float)$row['total'] === 27.5);
$id = (int)$row['id'];
check('a discount comes off the total', $st(['discount' => '2.50', 'order_no' => '']) === 'success' && (float)$c->query("SELECT total FROM sales_order_list WHERE tenant_id = 1 ORDER BY id DESC LIMIT 1")->fetch_row()[0] === 25.0);
check('an own warehouse is accepted', $st(['warehouse_id' => '31', 'order_no' => '']) === 'success');
check('a quote is accepted with a real validity date', $st(['type' => 'quote', 'valid_until' => '2026-04-30', 'order_no' => '']) === 'success');
check('a good edit changes the lines', $st(['id' => (string)$id, 'order_no' => '', 'item_name' => ['Nuts', 'Washers'], 'item_qty' => ['1', '2'], 'item_price' => ['3', '4'], 'item_tax_rate' => ['0', '0'], 'item_desc' => ['', ''], 'product_id' => ['', '']]) === 'success'
    && (int)$c->query("SELECT COUNT(*) FROM sales_order_items WHERE sales_order_id = $id")->fetch_row()[0] === 2);
check('an edit of an order that does not exist is refused', $st(['id' => '99999']) === 'failed');
check("an edit of another company's order is refused", $st(['id' => '700']) === 'failed');
check("another company's lines are left alone", $c->query("SELECT item_name FROM sales_order_items WHERE sales_order_id = 700")->fetch_row()[0] === 'Their line' && (int)$c->query("SELECT COUNT(*) FROM sales_order_items WHERE sales_order_id = 700")->fetch_row()[0] === 1);
