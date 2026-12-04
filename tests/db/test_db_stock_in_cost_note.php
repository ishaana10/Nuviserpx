<?php
/** A stock-in at a cost different from the product's cost price says plainly that the product cost is unchanged while inventory accounting is off. */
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
[$sv, $su, $sp] = nv_db_server();
foreach (['DB_SERVER' => $sv, 'DB_USERNAME' => $su, 'DB_PASSWORD' => $sp, 'DB_NAME' => $db] as $k => $v) { if (!defined($k)) define($k, $v); }
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("INSERT INTO product_list (id, tenant_id, product_code, name, cost_price, selling_price, stock_quantity) VALUES (1,1,'P1','Widget',850,1100,0)");
$svc = new \App\Services\InventoryService($c, new SystemSettings());
$r = json_decode($svc->saveStockAdjustment(['product_id' => 1, 'type' => 'in', 'qty' => 5, 'unit_cost' => 150, 'warehouse_id' => 0]), true);
check('the stock-in is saved', ($r['status'] ?? '') === 'success');
check('the message says the product cost price is unchanged', stripos((string)($r['msg'] ?? ''), 'cost price') !== false && strpos((string)$r['msg'], '850') !== false);
$cost = (float)$c->query("SELECT cost_price FROM product_list WHERE id = 1")->fetch_row()[0];
check('the product cost price really is unchanged', abs($cost - 850) < 0.001);
$r2 = json_decode($svc->saveStockAdjustment(['product_id' => 1, 'type' => 'in', 'qty' => 1, 'unit_cost' => 850, 'warehouse_id' => 0]), true);
check('no note when the cost matches the product cost price', stripos((string)($r2['msg'] ?? ''), 'cost price') === false);
$src = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/stock_adjustments/manage_adjustment.php');
check('the form explains what the unit cost does', stripos($src, 'inventory accounting') !== false);
nv_done();
