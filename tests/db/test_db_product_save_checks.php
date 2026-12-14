<?php
// Saving a product: real name and code, plain non-negative numbers, listed status, fits the columns, edit must be this company's.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO product_list (id, tenant_id, product_code, name) VALUES (500, 2, 'OTHER-1', 'Other tenant item')");
$svc = new \App\Services\InventoryService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);
$save = function (array $p) use ($svc, $j) {
    try { return $j($svc->saveProduct($p + ['product_code' => 'P-1', 'name' => 'Widget', 'unit' => 'pcs', 'cost_price' => '1.50', 'selling_price' => '2.50', 'stock_quantity' => '0', 'reorder_level' => '5', 'status' => '1']))['status'] ?? 'no-status'; }
    catch (\Throwable $e) { return 'CRASH ' . get_class($e); }
};
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM product_list WHERE tenant_id = 1 AND delete_flag = 0")->fetch_row()[0];

check('a good product is saved', $save([]) === 'success' && $n() === 1);
check('code and name are saved trimmed', $save(['product_code' => '  P-2  ', 'name' => '  Gadget  ']) === 'success' && $c->query("SELECT CONCAT(product_code,'|',name) FROM product_list WHERE tenant_id=1 AND id=(SELECT MAX(id) FROM product_list WHERE tenant_id=1)")->fetch_row()[0] === 'P-2|Gadget');
$base = $n();
check('a name of only spaces is refused', $save(['product_code' => 'P-3', 'name' => '   ']) === 'failed' && $n() === $base);
check('an empty name is refused', $save(['product_code' => 'P-3', 'name' => '']) === 'failed' && $n() === $base);
check('a repeat code in other letters and with spaces is refused', $save(['product_code' => ' p-1 ']) === 'failed' && $n() === $base);
foreach (['cost_price', 'selling_price', 'stock_quantity', 'reorder_level'] as $f) {
    foreach (['1e3', 'abc', '-5'] as $bad) {
        check("$f of '$bad' is refused", $save(['product_code' => 'P-9', $f => $bad]) === 'failed' && $n() === $base);
    }
}
check('a price beyond the column is refused', $save(['product_code' => 'P-9', 'selling_price' => '99999999999']) === 'failed' && $n() === $base);
check('a status that is not 0 or 1 is refused', $save(['product_code' => 'P-9', 'status' => '5']) === 'failed' && $n() === $base);
check('a name over 250 characters is refused', $save(['product_code' => 'P-9', 'name' => str_repeat('n', 251)]) === 'failed' && $n() === $base);
check('a code over 50 characters is refused', $save(['product_code' => str_repeat('c', 51)]) === 'failed' && $n() === $base);
check('a category over 100 characters is refused', $save(['product_code' => 'P-9', 'category' => str_repeat('c', 101)]) === 'failed' && $n() === $base);
check('a unit over 50 characters is refused', $save(['product_code' => 'P-9', 'unit' => str_repeat('u', 51)]) === 'failed' && $n() === $base);
check('a list instead of text is refused, not a crash', $save(['product_code' => 'P-9', 'name' => ['x']]) === 'failed' && $n() === $base);
$id = (int)$c->query("SELECT id FROM product_list WHERE tenant_id=1 AND product_code='P-1'")->fetch_row()[0];
check('editing with a blank code is refused', $save(['id' => $id, 'product_code' => '  ']) === 'failed');
check('editing an item that does not exist is refused', $save(['id' => 99999, 'product_code' => 'P-77']) === 'failed' && $n() === $base);
check("editing another company's item is refused", $save(['id' => 500, 'product_code' => 'P-78', 'name' => 'Hijacked']) === 'failed' && $c->query("SELECT name FROM product_list WHERE id=500")->fetch_row()[0] === 'Other tenant item');
check('a good edit still works', $save(['id' => $id, 'product_code' => 'P-1', 'name' => 'Widget v2', 'selling_price' => '3']) === 'success' && $c->query("SELECT name FROM product_list WHERE id=$id")->fetch_row()[0] === 'Widget v2');
check('a blank unit still defaults to pcs', $save(['product_code' => 'P-5', 'unit' => '']) === 'success' && $c->query("SELECT unit FROM product_list WHERE tenant_id=1 AND product_code='P-5'")->fetch_row()[0] === 'pcs');
check('a new item without a code still gets an automatic one', $save(['product_code' => '']) === 'success');
check('deleting an item that does not exist is refused', ($j($svc->deleteProduct(99999))['status'] ?? '') === 'failed');
check("deleting another company's item is refused", ($j($svc->deleteProduct(500))['status'] ?? '') === 'failed' && (int)$c->query("SELECT delete_flag FROM product_list WHERE id=500")->fetch_row()[0] === 0);
exit($GLOBALS['nv_fail'] ? 1 : 0);
