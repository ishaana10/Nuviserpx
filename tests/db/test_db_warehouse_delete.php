<?php
// Deleting a warehouse: only this company's own, never the Main/Unassigned location, and only while nothing refers to
// it (no stock on hand, no stock movement, transfer or document). A warehouse that was never used can go.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return false; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO warehouses (id, tenant_id, name, status) VALUES (41, 1, 'Empty', 1), (42, 1, 'Has stock', 1), (43, 1, 'Has moves', 1), (44, 1, 'Has transfer', 1), (45, 2, 'Theirs', 1), (46, 1, 'Has PO', 1), (47, 1, 'Zero row', 1)");
$c->query("INSERT INTO product_list (id, tenant_id, name, product_code, selling_price, stock_quantity) VALUES (900, 1, 'Widget', 'W1', 1, 5)");
$c->query("INSERT INTO product_stock (tenant_id, product_id, warehouse_id, quantity) VALUES (1, 900, 42, 5), (1, 900, 47, 0)");
$c->query("INSERT INTO inventory_logs (tenant_id, product_id, warehouse_id, qty, type) VALUES (1, 900, 43, 1, 'in')");
$c->query("INSERT INTO warehouse_transfers (tenant_id, product_id, from_warehouse_id, to_warehouse_id, qty) VALUES (1, 900, 0, 44, 1)");
$c->query("INSERT INTO party_list (id, tenant_id, party_code, name, type) VALUES (10, 1, 'V1', 'Vendor', 'vendor')");
$c->query("INSERT INTO purchase_order_list (id, tenant_id, po_no, vendor_id, order_date, total, status, warehouse_id) VALUES (950, 1, 'PO-W', 10, '2026-01-01', 1, 'draft', 46)");
$c->error ? print('SETUP ' . $c->error . "\n") : null;
$svc = new \App\Services\WarehouseStockService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);
$has = fn(int $id) => (int)$c->query("SELECT COUNT(*) FROM warehouses WHERE id = $id")->fetch_row()[0] === 1;
$del = fn(int $id) => $j($svc->delete($id))['status'] ?? '';

check('an unused warehouse can be deleted', $del(41) === 'success' && !$has(41));
check('a warehouse with stock on hand is refused', $del(42) === 'failed' && $has(42));
check('a warehouse with stock movement history is refused', $del(43) === 'failed' && $has(43));
check('a warehouse used in a transfer is refused', $del(44) === 'failed' && $has(44));
check('a warehouse named on a purchase order is refused', $del(46) === 'failed' && $has(46));
check('another company\'s warehouse is not found', $del(45) === 'failed' && $has(45));
check('the Main / Unassigned location cannot be deleted', $del(0) === 'failed');
check('a missing warehouse is not found', $del(99999) === 'failed');
check('a warehouse with only an empty stock row can be deleted', $del(47) === 'success' && !$has(47)
    && (int)$c->query("SELECT COUNT(*) FROM product_stock WHERE warehouse_id = 47")->fetch_row()[0] === 0);
check('the refusal says why', str_contains((string)($j($svc->delete(42))['msg'] ?? ''), 'stock'));
$src = file_get_contents(__DIR__ . '/../../admin/warehouses/index.php');
check('the list has a delete button for warehouses other than Main', str_contains($src, 'delete_warehouse'));
$perm = file_get_contents(__DIR__ . '/../../src/Support/Permissions.php');
check('delete_warehouse is gated by the warehouses delete permission', str_contains($perm, "'delete_warehouse'") && str_contains($perm, "['warehouses', 'delete']"));
exit($GLOBALS['nv_fail'] ? 1 : 0);
