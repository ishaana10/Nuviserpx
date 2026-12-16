<?php
// Landed cost and batch details on a stock-in: charges are plain amounts with a description that fits (refused, not
// cut), the date is a real day, ids and fields are single values (a list used to read as record 1), notes that fit,
// and a refused request adds nothing to any product's cost. A batch number or expiry that cannot be kept is refused.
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
$c->query("INSERT INTO party_list (id, tenant_id, party_code, name, type) VALUES (10, 1, 'V1', 'Vendor One', 'vendor')");
$c->query("INSERT INTO product_list (id, tenant_id, product_code, name, unit, cost_price, selling_price, stock_quantity, status, delete_flag) VALUES (1,1,'W1','Widget','ea',5,50,10,1,0)");
$c->query("INSERT INTO purchase_order_list (id, tenant_id, po_no, vendor_id, order_date, total, status) VALUES (800,1,'PO-800',10,'2026-01-01',100,'received')");
$c->query("INSERT INTO goods_receipt_list (id, tenant_id, grn_no, purchase_order_id, vendor_id, receipt_date, status) VALUES (700,1,'GRN-700',800,10,'2026-01-02','received')");
$c->query("INSERT INTO goods_receipt_items (goods_receipt_id, product_id, item_name, qty_received, unit_cost) VALUES (700, 1, 'Widget', 10, 5)");
$S = new SystemSettings();
$svc = new \App\Services\LandedCostService($c, $S);
$j = fn($x) => json_decode($x, true);
$good = ['grn_id' => '700', 'desc' => ['Freight'], 'amount' => ['20'], 'basis' => 'value', 'cost_date' => '2026-01-05', 'notes' => 'n', 'credit_account_id' => ''];
$post = function (array $o = []) use ($svc, $j, $good) { try { return $j($svc->post(array_replace($good, $o))); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$cost = fn() => (float)$c->query("SELECT cost_price FROM product_list WHERE id=1")->fetch_row()[0];
$lcs = fn() => (int)$c->query("SELECT COUNT(*) FROM landed_costs")->fetch_row()[0];
$refused = fn(string $name, array $o) => check($name, ($post($o)['status'] ?? '') === 'failed' && $lcs() === 0 && $cost() === 5.0);

$refused('a list as the receipt id is refused', ['grn_id' => ['700']]);
$refused('text as the receipt id is refused', ['grn_id' => '7x']);
$refused('1e1 as a charge amount is refused', ['amount' => ['1e1']]);
$refused('0x10 as a charge amount is refused', ['amount' => ['0x10']]);
$refused('a charge too big for the column is refused', ['amount' => ['99999999999999']]);
$refused('a list as a charge amount is refused', ['amount' => [['20']]]);
$refused('a list as a charge description is refused', ['desc' => [['Freight']]]);
$refused('a description over 150 characters is refused, not cut', ['desc' => [str_repeat('d', 151)]]);
$refused('a list as the description field is fine only as a list of text', ['desc' => 'Freight', 'amount' => '20x']);
$refused('31 February as the cost date is refused', ['cost_date' => '2026-02-31']);
$refused('text as the cost date is refused, not turned into today', ['cost_date' => 'soon']);
$refused('a list as the cost date is refused', ['cost_date' => ['2026-01-05']]);
$refused('notes over 500 characters are refused, not cut', ['notes' => str_repeat('n', 501)]);
$refused('a list as the notes is refused', ['notes' => ['n']]);
$refused('an unknown basis is refused', ['basis' => 'weight']);
$refused('a list as the basis is refused', ['basis' => ['qty']]);
$refused('a list as the credit account is refused', ['credit_account_id' => ['5']]);
$r = $post();
check('a good landed cost is saved and raises the cost', ($r['status'] ?? '') === 'success' && $lcs() === 1 && $cost() === 7.0);
check('1,000.50 style commas are still accepted', ($post(['amount' => ['1,000.50']])['status'] ?? '') === 'success');

// A stock-in with batch details on a batch-tracked product.
$c->query("UPDATE product_list SET track_batches = 1 WHERE id = 1");
$inv = new \App\Services\InventoryService($c, $S);
$adj = fn(array $o = []) => $j($inv->saveStockAdjustment($o + ['product_id' => '1', 'type' => 'in', 'qty' => '1', 'unit_cost' => '5', 'batch_no' => 'B1', 'expiry_date' => '2027-01-01']));
$batches = fn() => (int)$c->query("SELECT COUNT(*) FROM product_batches")->fetch_row()[0];
$b0 = $batches();
check('a batch number over 60 characters is refused, not cut', ($adj(['batch_no' => str_repeat('b', 61)])['status'] ?? '') === 'failed' && $batches() === $b0);
check('a 31 February expiry is refused, not dropped', ($adj(['expiry_date' => '2027-02-31'])['status'] ?? '') === 'failed' && $batches() === $b0);
check('text as the expiry is refused', ($adj(['expiry_date' => 'later'])['status'] ?? '') === 'failed' && $batches() === $b0);
check('a good batch is saved', ($adj()['status'] ?? '') === 'success' && $batches() === $b0 + 1);
check('a blank expiry is still fine', ($adj(['batch_no' => 'B2', 'expiry_date' => ''])['status'] ?? '') === 'success');
