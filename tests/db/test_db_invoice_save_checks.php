<?php
// Saving an invoice books a journal entry: real dates (31 February must not roll over), due date not before the invoice date,
// a status a form can really send, plain numbers on every line, at least one line, list values refused, and a refused
// request leaves no invoice and no journal behind.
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
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha','a@x.fj','customer'),(2,2,'C2','Other','o@x.fj','customer')");
$inv = new \App\Services\InvoiceService($c, new SystemSettings());
$good = ['party_id' => '1', 'invoice_date' => '2026-03-10', 'due_date' => '2026-04-09', 'tax_type' => 'exclusive', 'discount' => '0', 'status' => 'unpaid',
    'item_name' => ['Consulting'], 'item_desc' => [''], 'item_qty' => ['2'], 'item_price' => ['100'], 'item_discount_pct' => ['0'], 'item_tax_rate' => ['10'],
    'subtotal' => '200', 'tax_amount' => '20', 'total' => '220'];
$save = function (array $o = []) use ($inv, $good) {
    try { return json_decode($inv->saveInvoice($o + $good), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . get_class($e)]; }
};
$st = fn(array $o = []) => $save($o)['status'] ?? '';
$count = fn() => (int)$c->query("SELECT COUNT(*) FROM invoice_list WHERE tenant_id = 1")->fetch_row()[0];
$jrn = fn() => (int)$c->query("SELECT COUNT(*) FROM journal_entries")->fetch_row()[0];
$refused = function (string $name, array $o) use ($st, $count, $jrn) {
    $n = $count(); $j = $jrn();
    check($name, $st($o) === 'failed' && $count() === $n && $jrn() === $j);
};
$refused('31 February as the invoice date is refused', ['invoice_date' => '2026-02-31']);
$refused('31 April as the invoice date is refused', ['invoice_date' => '2026-04-31', 'due_date' => '2026-05-31']);
$refused('text as the invoice date is refused', ['invoice_date' => 'today-ish']);
$refused('31 June as the due date is refused', ['due_date' => '2026-06-31']);
$refused('a due date before the invoice date is refused', ['due_date' => '2026-03-01']);
foreach (['paid', 'partially_paid', 'hacked', 'overdue'] as $bad) $refused("a new invoice saved with status '$bad' is refused", ['status' => $bad]);
$refused('cancelling an invoice that does not exist yet is refused', ['status' => 'cancelled']);
$refused('an invoice with no lines is refused', ['item_name' => [''], 'subtotal' => '0', 'tax_amount' => '0', 'total' => '0']);
foreach ([['item_qty', '0'], ['item_qty', '1e1'], ['item_qty', 'abc'], ['item_price', '1e2'], ['item_price', 'abc'], ['item_discount_pct', '1e1'], ['item_tax_rate', 'x']] as [$f, $bad]) {
    $refused("line $f of '$bad' is refused", [$f => [$bad]]);
}
$refused('a list as the customer is refused, not a crash', ['party_id' => ['1']]);
$refused('a list as the invoice date is refused, not a crash', ['invoice_date' => ['2026-03-10']]);
$refused('a list as the status is refused, not a crash', ['status' => ['unpaid']]);
$refused('a list as the notes is refused, not a crash', ['notes' => ['x']]);
$refused('a list as the discount is refused, not a crash', ['discount' => ['0']]);
$refused('a list inside a line quantity is refused, not a crash', ['item_qty' => [['2']]]);
$refused("another company's customer is refused", ['party_id' => '2']);
$refused('an invoice number over 100 characters is refused', ['invoice_no' => str_repeat('I', 101)]);
$refused('totals that do not match the lines are refused', ['total' => '1']);

$n = $count();
$r = $save();
check('a good invoice is saved', ($r['status'] ?? '') === 'success' && $count() === $n + 1);
$id = (int)($r['id'] ?? 0);
check('a draft is saved too', $st(['status' => 'draft']) === 'success');
check('an edit may keep the status paid or partially paid (it is worked out from receipts)', $st(['id' => (string)$id, 'status' => 'paid']) === 'success');
check('an edit with status cancelled cancels it', $st(['id' => (string)$id, 'status' => 'cancelled']) === 'success');
