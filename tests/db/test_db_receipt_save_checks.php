<?php
// Recording a customer receipt books a journal entry: a real date (31 February must not roll over), plain amounts and per-invoice
// amounts, list values refused, over-long text refused, and a refused receipt leaves no receipt, journal or invoice change.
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
$c->query("DELETE FROM account_list WHERE tenant_id = 1"); \App\Services\ChartProvisioner::provision($c, 1);
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
\App\Services\ChartProvisioner::provision($c, 2);
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha','a@x.fj','customer'),(2,2,'C2','Other','o@x.fj','customer')");
$s = new SystemSettings();
$inv = new \App\Services\InvoiceService($c, $s);
$r = json_decode($inv->saveInvoice(['party_id' => '1', 'invoice_date' => '2026-03-10', 'due_date' => '2026-04-09', 'tax_type' => 'exclusive', 'discount' => '0', 'status' => 'unpaid',
    'item_name' => ['Consulting'], 'item_desc' => [''], 'item_qty' => ['2'], 'item_price' => ['100'], 'item_discount_pct' => ['0'], 'item_tax_rate' => ['0'], 'subtotal' => '200', 'tax_amount' => '0', 'total' => '200']), true);
$invId = (int)$r['id'];
$bank2 = (int)$c->query("SELECT id FROM account_list WHERE tenant_id = 2 AND type = 'Bank' LIMIT 1")->fetch_row()[0];
$svc = new \App\Services\PaymentService($c, $s);
$good = ['type' => 'receipt', 'party_id' => '1', 'payment_date' => '2026-03-15', 'amount' => '50', 'method' => 'cash', 'reference' => '', 'notes' => '', 'invoice_alloc' => [$invId => '50']];
$pay = function (array $o = []) use ($svc, $good) {
    try { return json_decode($svc->savePayment($o + $good), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . get_class($e) . ' ' . $e->getMessage()]; }
};
$st = fn(array $o = []) => $pay($o)['status'] ?? '';
$pays = fn() => (int)$c->query("SELECT COUNT(*) FROM payment_list WHERE tenant_id = 1")->fetch_row()[0];
$jrn = fn() => (int)$c->query("SELECT COUNT(*) FROM journal_entries")->fetch_row()[0];
$paid = fn() => (float)$c->query("SELECT paid_amount FROM invoice_list WHERE id = $invId")->fetch_row()[0];
$refused = function (string $name, array $o) use ($st, $pays, $jrn, $paid) {
    $p = $pays(); $j = $jrn(); $pd = $paid();
    check($name, $st($o) === 'failed' && $pays() === $p && $jrn() === $j && $paid() === $pd);
};
$refused('31 February as the receipt date is refused', ['payment_date' => '2026-02-31']);
$refused('31 April as the receipt date is refused', ['payment_date' => '2026-04-31']);
$refused('text as the receipt date is refused', ['payment_date' => 'friday']);
foreach (['1e2', 'abc', '-5', '0', ''] as $bad) $refused("an amount of '$bad' is refused", ['amount' => $bad]);
$refused('an allocation typed as 5e1 is refused', ['invoice_alloc' => [$invId => '5e1']]);
$refused('an allocation of text is refused', ['invoice_alloc' => [$invId => 'abc']]);
foreach (['party_id', 'payment_date', 'amount', 'method', 'reference', 'notes', 'bank_account_id', 'type', 'currency', 'id'] as $f) $refused("a list as $f is refused, not a crash", [$f => ['1']]);
$refused('a list inside the allocations is refused, not a crash', ['invoice_alloc' => [$invId => ['50']]]);
$refused("another company's bank account is refused", ['bank_account_id' => (string)$bank2]);
$refused("another company's customer is refused", ['party_id' => '2']);
$refused('a receipt larger than the invoice owes is refused', ['amount' => '500', 'invoice_alloc' => [$invId => '500']]);
$refused('a reference over 100 characters is refused', ['reference' => str_repeat('r', 101)]);
$refused('a method over 50 characters is refused', ['method' => str_repeat('m', 51)]);
$before = $pays();
check('a good receipt is recorded', $st() === 'success' && $pays() === $before + 1 && $paid() === 50.0);
check('a receipt dated 31 February was not rolled over into March', (int)$c->query("SELECT COUNT(*) FROM payment_list WHERE payment_date IN ('2026-03-03','2026-03-02')")->fetch_row()[0] === 0);
