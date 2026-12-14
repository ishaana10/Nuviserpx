<?php
// Saving a vendor bill books a journal entry, so every check runs before anything is booked: real dates, plain numbers on every line,
// totals worked out from the lines, listed status, own vendor, and an edit may only touch this company's bills and ledger.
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
$c->query("DELETE FROM account_list WHERE tenant_id = 1"); \App\Services\ChartProvisioner::provision($c, 1);
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
\App\Services\ChartProvisioner::provision($c, 2);
$c->query("INSERT INTO party_list (id, tenant_id, party_code, name, type) VALUES (10, 1, 'V1', 'Vendor One', 'vendor'), (20, 2, 'V2', 'Other Vendor', 'vendor')");
$pur = new \App\Services\PurchaseService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);
$good = ['vendor_id' => '10', 'bill_date' => '2026-03-02', 'due_date' => '2026-04-01', 'status' => 'unpaid', 'discount' => '0',
    'subtotal' => '999', 'tax_amount' => '999', 'total' => '999',   // the browser's totals are not trusted
    'item_name' => ['Bolts'], 'item_desc' => [''], 'item_qty' => ['10'], 'item_price' => ['2.50'], 'item_tax_rate' => ['10'], 'product_id' => ['']];
$save = function (array $o = []) use ($pur, $j, $good) {
    try { return $j($pur->saveVendorBill($o + $good)); } catch (\Throwable $e) { return ['status' => 'CRASH ' . get_class($e) . ' ' . $e->getMessage()]; }
};
$st = fn(array $o = []) => $save($o)['status'] ?? '';
$bills = fn() => (int)$c->query("SELECT COUNT(*) FROM vendor_bill_list WHERE tenant_id = 1")->fetch_row()[0];
$jrn = fn() => (int)$c->query("SELECT COUNT(*) FROM journal_entries")->fetch_row()[0];
$refused = function (string $name, array $o) use ($st, $bills, $jrn) {
    $b = $bills(); $jn = $jrn();
    check($name, $st($o) === 'failed' && $bills() === $b && $jrn() === $jn);   // refused, no bill, and no journal booked either
};

$r = $save();
check('a good bill is saved', ($r['status'] ?? '') === 'success');
$row = $c->query("SELECT subtotal, tax_amount, total, balance, journal_id FROM vendor_bill_list WHERE id = " . (int)($r['id'] ?? 0))->fetch_assoc();
check('totals come from the lines (25.00 + 2.50 = 27.50), not from the browser', $row && (float)$row['subtotal'] === 25.0 && (float)$row['tax_amount'] === 2.5 && (float)$row['total'] === 27.5 && (float)$row['balance'] === 27.5);
check('the journal books the 27.50 worked out from the lines (credit to payables)', $row && abs((float)$c->query("SELECT COALESCE(SUM(amount),0) FROM journal_items WHERE journal_id = {$row['journal_id']} AND entry_side = 'credit'")->fetch_row()[0] - 27.5) < 0.005);
$r2 = $save(['discount' => '2.50', 'bill_no' => '']);
check('a discount comes off the total', (float)$c->query("SELECT total FROM vendor_bill_list WHERE id = " . (int)($r2['id'] ?? 0))->fetch_row()[0] === 25.0);

$refused('a discount bigger than the bill is refused', ['discount' => '500']);
$refused('a negative discount is refused', ['discount' => '-1']);
$refused('a discount typed as 1e3 is refused', ['discount' => '1e3']);
$refused('31 April as the bill date is refused', ['bill_date' => '2026-04-31']);
$refused('text as the bill date is refused', ['bill_date' => 'yesterday']);
$refused('a due date that does not exist is refused', ['due_date' => '2026-02-30']);
$refused('a due date before the bill date is refused', ['due_date' => '2026-03-01']);
$refused('a status that is not listed is refused', ['status' => 'zzz']);
$refused('a new bill cannot be saved as cancelled', ['status' => 'cancelled']);
$refused("another company's vendor is refused", ['vendor_id' => '20']);
$refused('a list as the vendor is refused', ['vendor_id' => ['10']]);
$refused('a bill number over 100 characters is refused', ['bill_no' => str_repeat('B', 101)]);
$refused('a supplier reference over 100 characters is refused', ['vendor_ref' => str_repeat('R', 101)]);
$refused('a bill with no lines is refused', ['item_name' => ['  ']]);
foreach ([['item_qty', '0'], ['item_qty', '-2'], ['item_qty', '1e3'], ['item_qty', 'abc'], ['item_qty', ''], ['item_price', '-1'], ['item_price', 'abc'], ['item_price', '1e2'], ['item_tax_rate', '101'], ['item_tax_rate', '-5'], ['item_tax_rate', 'x']] as [$f, $bad]) {
    $refused("line $f of '$bad' is refused", [$f => [$bad]]);
}
$refused('a list inside a line value is refused, not a crash', ['item_qty' => [['5']]]);
check('a blank bill date still means today and a blank due date 30 days on', $st(['bill_date' => '', 'due_date' => '']) === 'success');

// edits
$id = (int)$r['id'];
check('a good edit changes the lines and re-books the journal', $st(['id' => (string)$id, 'item_name' => ['Nuts', 'Washers'], 'item_qty' => ['1', '2'], 'item_price' => ['3', '4'], 'item_tax_rate' => ['0', '0'], 'item_desc' => ['', ''], 'product_id' => ['', '']]) === 'success'
    && (int)$c->query("SELECT COUNT(*) FROM vendor_bill_items WHERE vendor_bill_id = $id")->fetch_row()[0] === 2
    && (float)$c->query("SELECT total FROM vendor_bill_list WHERE id = $id")->fetch_row()[0] === 11.0);
check('an edit of a bill that does not exist is refused', $st(['id' => '99999']) === 'failed');

// another company's bill and ledger entry
SystemSettings::$tenant = 2;
$t2 = $j($pur->saveVendorBill(['vendor_id' => '20', 'bill_date' => '2026-03-02', 'due_date' => '2026-04-01', 'status' => 'unpaid', 'discount' => '0',
    'item_name' => ['Their line'], 'item_desc' => [''], 'item_qty' => ['1'], 'item_price' => ['50'], 'item_tax_rate' => ['0'], 'product_id' => ['']]));
SystemSettings::$tenant = 1;
$t2id = (int)($t2['id'] ?? 0);
$t2j = (int)$c->query("SELECT journal_id FROM vendor_bill_list WHERE id = $t2id")->fetch_row()[0];
$snap = fn() => [$c->query("SELECT COUNT(*), COALESCE(SUM(amount),0) FROM journal_items WHERE journal_id = $t2j")->fetch_row(), $c->query("SELECT description, journal_date FROM journal_entries WHERE id = $t2j")->fetch_row(),
    $c->query("SELECT COUNT(*), MIN(item_name) FROM vendor_bill_items WHERE vendor_bill_id = $t2id")->fetch_row(), $c->query("SELECT total, status FROM vendor_bill_list WHERE id = $t2id")->fetch_row()];
check("the other company's bill exists for the test", $t2id > 0 && $t2j > 0);
$before = $snap();
check("an edit of another company's bill is refused", $st(['id' => (string)$t2id]) === 'failed');
check("the other company's ledger entry, lines and bill are left exactly as they were", $snap() === $before);

// cancelling still works on an own bill
check('cancelling an own bill still works', $st(['id' => (string)$id, 'status' => 'cancelled']) === 'success' && $c->query("SELECT status FROM vendor_bill_list WHERE id = $id")->fetch_row()[0] === 'cancelled');
exit($GLOBALS['nv_fail'] ? 1 : 0);
