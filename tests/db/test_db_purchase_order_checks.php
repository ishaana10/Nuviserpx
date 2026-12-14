<?php
// Saving a purchase order: real dates, plain numbers on every line, totals worked out from the lines, own warehouse,
// listed status, and an edit may only touch this company's open orders (and never rewrite another company's lines).
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return false; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO party_list (id, tenant_id, party_code, name, type) VALUES (10, 1, 'V1', 'Vendor One', 'vendor'), (20, 2, 'V2', 'Other Vendor', 'vendor')");
$c->query("INSERT INTO warehouses (id, tenant_id, name, status) VALUES (31, 1, 'Mine', 1), (32, 2, 'Theirs', 1)");
$c->query("INSERT INTO purchase_order_list (id, tenant_id, po_no, vendor_id, order_date, total, status) VALUES (700, 2, 'PO-T2', 20, '2026-01-01', 50, 'draft')");
$c->query("INSERT INTO purchase_order_items (purchase_order_id, item_name, qty, unit_price, amount) VALUES (700, 'Their line', 1, 50, 50)");
$c->query("INSERT INTO purchase_order_list (id, tenant_id, po_no, vendor_id, order_date, total, status) VALUES (701, 1, 'PO-RCV', 10, '2026-01-01', 5, 'received')");
$svc = new \App\Services\PurchaseService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);
$good = ['vendor_id' => '10', 'order_date' => '2026-03-02', 'expected_date' => '2026-03-10', 'status' => 'draft', 'discount' => '0',
    'subtotal' => '999', 'tax_amount' => '999', 'total' => '999',   // the browser's totals are not trusted
    'item_name' => ['Bolts'], 'item_desc' => [''], 'item_qty' => ['10'], 'item_price' => ['2.50'], 'item_tax_rate' => ['10'], 'product_id' => ['']];
$save = function (array $o = []) use ($svc, $j, $good) {
    try { return $j($svc->savePurchaseOrder($o + $good)); } catch (\Throwable $e) { return ['status' => 'CRASH ' . get_class($e)]; }
};
$st = fn(array $o = []) => $save($o)['status'] ?? '';
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM purchase_order_list WHERE tenant_id = 1")->fetch_row()[0];

$r = $save();
check('a good order is saved', ($r['status'] ?? '') === 'success');
$row = $c->query("SELECT subtotal, tax_amount, total FROM purchase_order_list WHERE id = " . (int)($r['id'] ?? 0))->fetch_assoc();
check('totals come from the lines (25.00 + 2.50 = 27.50), not from the browser', $row && (float)$row['subtotal'] === 25.0 && (float)$row['tax_amount'] === 2.5 && (float)$row['total'] === 27.5);
$r2 = $save(['discount' => '2.50', 'po_no' => '']);
check('a discount comes off the total', (float)$c->query("SELECT total FROM purchase_order_list WHERE id = " . (int)($r2['id'] ?? 0))->fetch_row()[0] === 25.0);
$base = $n();
check('a discount bigger than the order is refused', $st(['discount' => '500']) === 'failed' && $n() === $base);
check('a negative discount is refused', $st(['discount' => '-1']) === 'failed' && $n() === $base);
check('a discount typed as 1e3 is refused', $st(['discount' => '1e3']) === 'failed' && $n() === $base);
check('31 April as the order date is refused', $st(['order_date' => '2026-04-31']) === 'failed' && $n() === $base);
check('text as the order date is refused', $st(['order_date' => 'tomorrow']) === 'failed' && $n() === $base);
check('a blank order date still means today', $st(['order_date' => '', 'expected_date' => '']) === 'success');
$base = $n();
check('an expected date that does not exist is refused', $st(['expected_date' => '2026-02-30']) === 'failed' && $n() === $base);
check('an expected date before the order date is refused', $st(['expected_date' => '2026-03-01']) === 'failed' && $n() === $base);
check('a status other than draft or confirmed is refused', $st(['status' => 'received']) === 'failed' && $n() === $base);
check('a confirmed order is accepted', $st(['status' => 'confirmed']) === 'success');
$base = $n();
check("another company's warehouse is refused", $st(['warehouse_id' => '32']) === 'failed' && $n() === $base);
check('an own warehouse is accepted', $st(['warehouse_id' => '31']) === 'success');
$base = $n();
check("another company's vendor is refused", $st(['vendor_id' => '20']) === 'failed' && $n() === $base);
check('an order with no lines is refused', $st(['item_name' => [''], 'item_qty' => ['1'], 'item_price' => ['1'], 'item_tax_rate' => ['0']]) === 'failed' && $n() === $base);
foreach ([['item_qty', '0'], ['item_qty', '-2'], ['item_qty', '1e3'], ['item_qty', 'abc'], ['item_qty', ''], ['item_price', '-1'], ['item_price', 'abc'], ['item_price', '1e2'], ['item_tax_rate', '101'], ['item_tax_rate', '-5'], ['item_tax_rate', 'x']] as [$f, $bad]) {
    check("line $f of '$bad' is refused", $st([$f => [$bad]]) === 'failed' && $n() === $base);
}
check('a list inside a line value is refused, not a crash', $st(['item_qty' => [['5']]]) === 'failed' && $n() === $base);
check('a list as the vendor is refused, not a crash', $st(['vendor_id' => ['10']]) === 'failed' && $n() === $base);
check('an order number over 100 characters is refused', $st(['po_no' => str_repeat('P', 101)]) === 'failed' && $n() === $base);
check('a line name of only spaces is skipped, so a lone one leaves no lines and is refused', $st(['item_name' => ['   ']]) === 'failed' && $n() === $base);

// edits
$id = (int)$r['id'];
check('a good edit changes the lines', $st(['id' => (string)$id, 'item_name' => ['Nuts', 'Washers'], 'item_qty' => ['1', '2'], 'item_price' => ['3', '4'], 'item_tax_rate' => ['0', '0'], 'item_desc' => ['', ''], 'product_id' => ['', '']]) === 'success'
    && (int)$c->query("SELECT COUNT(*) FROM purchase_order_items WHERE purchase_order_id = $id")->fetch_row()[0] === 2);
check('an edit of an order that does not exist is refused', $st(['id' => '99999']) === 'failed');
$before = $c->query("SELECT COUNT(*) FROM purchase_order_items WHERE purchase_order_id = 700")->fetch_row()[0];
check("an edit of another company's order is refused", $st(['id' => '700']) === 'failed');
check("another company's lines are left alone", $c->query("SELECT COUNT(*) FROM purchase_order_items WHERE purchase_order_id = 700")->fetch_row()[0] === $before && $c->query("SELECT item_name FROM purchase_order_items WHERE purchase_order_id = 700")->fetch_row()[0] === 'Their line');
check('an order that is already received cannot be edited', $st(['id' => '701']) === 'failed' && $c->query("SELECT status FROM purchase_order_list WHERE id = 701")->fetch_row()[0] === 'received');
exit($GLOBALS['nv_fail'] ? 1 : 0);
