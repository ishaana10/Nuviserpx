<?php
// Receiving goods: real receipt date, plain quantities, only open orders of this company, only that order's own lines,
// and a refused request leaves no receipt, no stock movement and no change on the order.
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
$po = fn($id, $t, $v, $st) => $c->query("INSERT INTO purchase_order_list (id, tenant_id, po_no, vendor_id, order_date, total, status) VALUES ($id, $t, 'PO-$id', $v, '2026-01-01', 100, '$st')");
$po(800, 1, 10, 'confirmed'); $po(801, 2, 20, 'confirmed'); $po(802, 1, 10, 'cancelled'); $po(803, 1, 10, 'received'); $po(804, 1, 10, 'billed');
$c->query("INSERT INTO purchase_order_items (id, purchase_order_id, item_name, qty, qty_received, unit_price, amount) VALUES (9001, 800, 'Bolts', 10, 0, 5, 50), (9002, 801, 'Their bolts', 10, 0, 5, 50), (9003, 802, 'Cx', 10, 0, 5, 50), (9004, 803, 'Rcv', 10, 10, 5, 50), (9005, 804, 'Bld', 10, 10, 5, 50)");
$svc = new \App\Services\PurchaseService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);
$good = ['purchase_order_id' => '800', 'receipt_date' => '2026-03-02', 'notes' => '', 'po_item_id' => ['9001'], 'receive_qty' => ['4']];
$recv = function (array $o = []) use ($svc, $j, $good) {
    try { return $j($svc->receiveGoods($o + $good)); } catch (\Throwable $e) { return ['status' => 'CRASH ' . get_class($e)]; }
};
$st = fn(array $o = []) => $recv($o)['status'] ?? '';
$grns = fn() => (int)$c->query("SELECT COUNT(*) FROM goods_receipt_list")->fetch_row()[0];
$got = fn($id) => (float)$c->query("SELECT qty_received FROM purchase_order_items WHERE id = $id")->fetch_row()[0];
$refused = fn(string $label, array $o) => check($label, $st($o) === 'failed' && $grns() === 0 && $got(9001) === 0.0 && $got(9002) === 0.0);

$refused('31 April as the receipt date is refused', ['receipt_date' => '2026-04-31']);
$refused('text as the receipt date is refused', ['receipt_date' => 'yesterday']);
foreach (['1e3', 'abc', '-2', '0'] as $bad) $refused("a quantity of '$bad' is refused", ['receive_qty' => [$bad]]);
$refused('a list inside a quantity is refused, not a crash', ['receive_qty' => [['4']]]);
$refused('a list as the order is refused, not a crash', ['purchase_order_id' => ['800']]);
$refused('a list as the notes is refused, not a crash', ['notes' => ['x']]);
$refused('a list as the date is refused, not a crash', ['receipt_date' => ['2026-03-02']]);
$refused("another company's order is refused", ['purchase_order_id' => '801', 'po_item_id' => ['9002']]);
$refused("a line of another order is skipped, leaving nothing to receive", ['po_item_id' => ['9002']]);
$refused('a cancelled order cannot receive goods', ['purchase_order_id' => '802', 'po_item_id' => ['9003']]);
$refused('a received order cannot receive more goods', ['purchase_order_id' => '803', 'po_item_id' => ['9004']]);
$refused('a billed order cannot receive more goods', ['purchase_order_id' => '804', 'po_item_id' => ['9005']]);
$refused('notes over 1000 characters are refused', ['notes' => str_repeat('n', 1001)]);

check('a good receipt is recorded', $st() === 'success' && $grns() === 1 && $got(9001) === 4.0);
check('a blank receipt date still means today', $st(['receipt_date' => '', 'receive_qty' => ['1']]) === 'success');
check('a quantity above what is outstanding is held to what is outstanding', $st(['receive_qty' => ['500']]) === 'success' && $got(9001) === 10.0);
check("another company's order stayed untouched", $got(9002) === 0.0);
