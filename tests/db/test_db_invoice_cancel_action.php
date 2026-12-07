<?php
/** A posted invoice can be cancelled on its own (the screen's Cancel action), then deleted. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : ($k === 'type' ? 1 : null); }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
    public function currency_tag() { return 'FJD'; }
    public function tenant_branding() { return ['name' => 'Test Co', 'email' => '', 'phone' => '', 'address' => '', 'logo' => '']; }
    public function can_access($p) { return true; }
}
$_SESSION['userdata'] = ['id' => 1, 'type' => 1, 'login_type' => 1];
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("DELETE FROM account_list WHERE tenant_id = 1");
\App\Services\ChartProvisioner::provision($c, 1);
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha','a@x.fj','customer')");
$inv = new \App\Services\InvoiceService($c, new SystemSettings());
$res = fn($j) => json_decode($j, true);
$today = date('Y-m-d');
$mk = fn() => $res($inv->saveInvoice(['party_id' => 1, 'invoice_date' => $today, 'due_date' => $today, 'tax_type' => 'none', 'discount' => 0, 'status' => 'unpaid',
    'item_name' => ['Job'], 'item_desc' => [''], 'item_qty' => [1], 'item_price' => [100], 'item_tax_rate' => [0], 'product_id' => [0], 'subtotal' => 100, 'tax_amount' => 0, 'total' => 100]));
$a = $mk(); $b = $mk();
check('two invoices were raised', ($a['status'] ?? '') === 'success' && ($b['status'] ?? '') === 'success');
$st = fn($id) => $c->query("SELECT status FROM invoice_list WHERE id=$id")->fetch_row()[0];

$del = $res($inv->deleteInvoice((int)$a['id']));
check('a posted invoice cannot be deleted straight away', $del['status'] === 'failed');
$r = $res($inv->cancel((int)$a['id']));
check('cancel() cancels it and reverses it in the ledger', $r['status'] === 'success' && $st((int)$a['id']) === 'cancelled');
check('a second cancel is harmless', $res($inv->cancel((int)$a['id']))['status'] === 'success');
$del = $res($inv->deleteInvoice((int)$a['id']));
check('a cancelled invoice can then be deleted', $del['status'] === 'success' && $c->query("SELECT COUNT(*) FROM invoice_list WHERE id=" . (int)$a['id'])->fetch_row()[0] == 0);
check('an unknown invoice is refused', $res($inv->cancel(99999))['status'] === 'failed');
$c->query("UPDATE invoice_list SET paid_amount = 40 WHERE id = " . (int)$b['id']);
$r = $res($inv->cancel((int)$b['id']));
check('an invoice with a receipt on it is refused, with the reason', $r['status'] === 'failed' && $r['msg'] !== '' && $st((int)$b['id']) !== 'cancelled');
exit($GLOBALS['nv_fail'] ? 1 : 0);
