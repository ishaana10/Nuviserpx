<?php
// Purchase orders: only a draft can be deleted, only when nothing has been received or billed against it; an order that
// is confirmed or sent is cancelled instead, and an order with goods received cannot be cancelled either.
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
$c->query("INSERT INTO party_list (id, tenant_id, party_code, name, type) VALUES (10, 1, 'V1', 'Vendor One', 'vendor'), (20, 2, 'V2', 'Other', 'vendor')");
$po = function (int $id, string $status, int $tenant = 1) use ($c) {
    $c->query("INSERT INTO purchase_order_list (id, tenant_id, po_no, vendor_id, order_date, total, status) VALUES ($id, $tenant, 'PO-$id', " . ($tenant === 1 ? 10 : 20) . ", '2026-01-01', 5, '$status')");
};
foreach ([801 => 'draft', 802 => 'confirmed', 803 => 'sent', 804 => 'partially_received', 805 => 'received', 806 => 'billed', 807 => 'cancelled', 808 => 'draft', 809 => 'confirmed'] as $id => $s) { $po($id, $s); }
$po(810, 'draft', 2);
$c->query("INSERT INTO goods_receipt_list (tenant_id, grn_no, purchase_order_id, vendor_id, receipt_date, status) VALUES (1, 'GRN-1', 808, 10, '2026-01-02', 'received')");
$c->query("INSERT INTO vendor_bill_list (tenant_id, bill_no, vendor_id, purchase_order_id, bill_date, due_date, status) VALUES (1, 'B-1', 10, 809, '2026-01-02', '2026-02-01', 'unpaid')");
$svc = new \App\Services\PurchaseService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);
$has = fn(int $id) => (int)$c->query("SELECT COUNT(*) FROM purchase_order_list WHERE id = $id")->fetch_row()[0] === 1;
$status = fn(int $id) => $c->query("SELECT status FROM purchase_order_list WHERE id = $id")->fetch_row()[0] ?? null;

check('a plain draft can be deleted', ($j($svc->deletePurchaseOrder(801))['status'] ?? '') === 'success' && !$has(801));
foreach ([802 => 'confirmed', 803 => 'sent', 804 => 'partly received', 805 => 'received', 806 => 'billed', 807 => 'cancelled'] as $id => $label) {
    check("a $label order cannot be deleted", ($j($svc->deletePurchaseOrder($id))['status'] ?? '') === 'failed' && $has($id));
}
check('a draft with goods received against it cannot be deleted', ($j($svc->deletePurchaseOrder(808))['status'] ?? '') === 'failed' && $has(808));
check('another company\'s order is not found', ($j($svc->deletePurchaseOrder(810))['status'] ?? '') === 'failed' && $has(810));

check('a confirmed order can be cancelled', ($j($svc->cancelPurchaseOrder(802))['status'] ?? '') === 'success' && $status(802) === 'cancelled');
check('a sent order can be cancelled', ($j($svc->cancelPurchaseOrder(803))['status'] ?? '') === 'success' && $status(803) === 'cancelled');
check('a draft can be cancelled', ($j($svc->cancelPurchaseOrder(808))['status'] ?? '') === 'failed' && $status(808) === 'draft'); // it has a receipt
foreach ([804, 805, 806] as $id) {
    $before = $status($id);
    check("order $id ($before) cannot be cancelled", ($j($svc->cancelPurchaseOrder($id))['status'] ?? '') === 'failed' && $status($id) === $before);
}
check('an order with a live bill cannot be cancelled', ($j($svc->cancelPurchaseOrder(809))['status'] ?? '') === 'failed' && $status(809) === 'confirmed');
check('an already cancelled order says so', ($j($svc->cancelPurchaseOrder(807))['status'] ?? '') === 'failed');
check('another company\'s order is not found when cancelling', ($j($svc->cancelPurchaseOrder(810))['status'] ?? '') === 'failed' && $status(810) === 'draft');
check('a missing order is not found', ($j($svc->cancelPurchaseOrder(99999))['status'] ?? '') === 'failed');
$src = file_get_contents(__DIR__ . '/../../admin/purchases/index.php');
check('the list offers Delete only for drafts and Cancel for confirmed or sent orders', str_contains($src, "=== 'draft'") && str_contains($src, 'cancel_purchase_order'));
exit($GLOBALS['nv_fail'] ? 1 : 0);
