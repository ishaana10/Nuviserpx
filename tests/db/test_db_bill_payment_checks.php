<?php
// Paying vendor bills books a journal entry, so every check runs before anything is booked: a real payment date, plain
// amounts, a bank account of this company, list values refused, and a refused payment leaves no payment, journal or bill change.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public static int $tenant = 1;
    public function active_tenant_id() { return self::$tenant; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function currency_tag($t = null) { return ' (USD)'; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();   // what the app does on its first request
$c->query("DELETE FROM account_list WHERE tenant_id = 1"); \App\Services\ChartProvisioner::provision($c, 1);
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
\App\Services\ChartProvisioner::provision($c, 2);
$c->query("INSERT INTO party_list (id, tenant_id, party_code, name, type) VALUES (10, 1, 'V1', 'Vendor One', 'vendor'), (20, 2, 'V2', 'Other Vendor', 'vendor')");
$pur = new \App\Services\PurchaseService($c, new SystemSettings());
$bill = $pur->saveVendorBill(['vendor_id' => '10', 'bill_date' => '2026-03-02', 'due_date' => '2026-04-01', 'status' => 'unpaid',
    'item_name' => ['Bolts'], 'item_desc' => [''], 'item_qty' => ['10'], 'item_price' => ['10'], 'item_tax_rate' => ['0'], 'product_id' => ['']]);
$billId = (int)json_decode($bill, true)['id'];
$bank2 = (int)$c->query("SELECT id FROM account_list WHERE tenant_id = 2 AND type = 'Bank' LIMIT 1")->fetch_row()[0];
$svc = new \App\Services\BillPaymentService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);
$good = ['vendor_id' => '10', 'payment_date' => '2026-03-05', 'amount' => '40', 'method' => 'bank_transfer', 'reference' => '', 'notes' => '', 'wht_amount' => '0', 'alloc' => [$billId => '40']];
$pay = function (array $o = []) use ($svc, $j, $good) {
    try { return $j($svc->pay($o + $good)); } catch (\Throwable $e) { return ['status' => 'CRASH ' . get_class($e) . ' ' . $e->getMessage()]; }
};
$st = fn(array $o = []) => $pay($o)['status'] ?? '';
$pays = fn() => (int)$c->query("SELECT COUNT(*) FROM bill_payments")->fetch_row()[0];
$jrn = fn() => (int)$c->query("SELECT COUNT(*) FROM journal_entries")->fetch_row()[0];
$paid = fn() => (float)$c->query("SELECT paid_amount FROM vendor_bill_list WHERE id = $billId")->fetch_row()[0];
$refused = function (string $name, array $o) use ($st, $pays, $jrn, $paid) {
    $p = $pays(); $jn = $jrn(); $pd = $paid();
    check($name, $st($o) === 'failed' && $pays() === $p && $jrn() === $jn && $paid() === $pd);
};

$refused('31 February as the payment date is refused', ['payment_date' => '2026-02-31']);
$refused('text as the payment date is refused', ['payment_date' => 'next week']);
foreach (['1e3', 'abc', '-5', '0', ''] as $bad) {
    $refused("an amount of '$bad' is refused", ['amount' => $bad]);
}
$refused('an allocation typed as 4e1 is refused', ['alloc' => [$billId => '4e1']]);
$refused('an allocation of text is refused', ['alloc' => [$billId => 'abc']]);
$refused('tax withheld typed as 1e1 is refused', ['wht_amount' => '1e1']);
$refused('tax withheld of text is refused', ['wht_amount' => 'abc']);
$refused('a list as the vendor is refused, not a crash', ['vendor_id' => ['10']]);
$refused('a list as the date is refused, not a crash', ['payment_date' => ['2026-03-05']]);
$refused('a list as the amount is refused, not a crash', ['amount' => ['40']]);
$refused('a list as the method is refused, not a crash', ['method' => ['x']]);
$refused('a list as the reference is refused, not a crash', ['reference' => ['x']]);
$refused('a list as the notes is refused, not a crash', ['notes' => ['x']]);
$refused('a list as the bank account is refused, not a crash', ['bank_account_id' => ['1']]);
$refused('a list inside the allocations is refused, not a crash', ['alloc' => [$billId => ['40']]]);
$refused("another company's bank account is refused", ['bank_account_id' => (string)$bank2]);
$refused("another company's vendor is refused", ['vendor_id' => '20']);
$refused('a payment larger than the bill is refused', ['amount' => '500', 'alloc' => [$billId => '500']]);
$refused('an amount that does not match the allocations is refused', ['amount' => '41']);
$refused('a payment dated in the far future is refused', ['payment_date' => '2099-01-01']);

$before = $pays();
check('a good payment is recorded', $st() === 'success' && $pays() === $before + 1);
check('a payment date of 31 February was not rolled over into March', (int)$c->query("SELECT COUNT(*) FROM bill_payments WHERE payment_date = '2026-03-03'")->fetch_row()[0] === 0);
