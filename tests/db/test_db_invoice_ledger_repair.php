<?php
// (repair test) An accountant's walk through the books: sales, receipts, purchases, bill payments, credit notes, VAT and journals,
// checking after every step that the ledger balances and that the sub-ledgers and the reports agree with it.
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
use App\Services\{InvoiceService, PaymentService, PurchaseService, BillPaymentService, CreditNoteService, JournalService, LedgerService as L};

[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();   // what the app does on its first request
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("DELETE FROM account_list WHERE tenant_id = 1");
\App\Services\ChartProvisioner::provision($c, 1);
$acc = fn(string $code) => (int)$c->query("SELECT id FROM account_list WHERE tenant_id = 1 AND code = '$code'")->fetch_row()[0];
[$BANK, $AR, $AP, $VATIN, $VATOUT, $SALES, $PURCH, $EXP, $CAP] = [$acc('1010'), $acc('1100'), $acc('2010'), $acc('1110'), $acc('2020'), $acc('4010'), $acc('5020'), $acc('5300'), $acc('3010')];
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha Customer','a@x.fj','customer'),(2,1,'V1','Beta Supplier','b@x.fj','vendor')");
$s = new SystemSettings();
$inv = new InvoiceService($c, $s); $pay = new PaymentService($c, $s); $pur = new PurchaseService($c, $s);
$bp = new BillPaymentService($c, $s); $cn = new CreditNoteService($c, $s); $jr = new JournalService($c, $s);
$res = fn($j) => json_decode($j, true);
$ok = fn($j) => ($res($j)['status'] ?? '') === 'success';
$why = fn($j) => $res($j)['msg'] ?? $j;
$q1 = fn($sql) => $c->query($sql)->fetch_row()[0];
$near = fn($a, $b) => abs((float)$a - (float)$b) < 0.005;


$line = fn(array $names, array $qty, array $price) => ['item_name' => $names, 'item_desc' => array_fill(0, count($names), ''), 'item_qty' => $qty, 'item_price' => $price,
    'item_discount_pct' => array_fill(0, count($names), 0), 'item_tax_rate' => array_fill(0, count($names), 12.5)];
$base = ['party_id' => 1, 'invoice_date' => '2026-03-10', 'due_date' => '2026-04-09', 'tax_type' => 'exclusive', 'discount' => 0, 'status' => 'unpaid'];
foreach ([[100, 112.5], [200, 225.0]] as $k => [$p, $t]) {
    $r = $inv->saveInvoice($base + $line(['Item ' . $k], [1], [$p]) + ['subtotal' => $p, 'tax_amount' => $t - $p, 'total' => $t]);
    check("invoice $k saves (" . $why($r) . ')', $ok($r));
}
$arBal = fn() => (float)$c->query("SELECT COALESCE(SUM(CASE WHEN " . \App\Services\LedgerService::SIDE_SQL . " = 1 THEN ji.amount ELSE -ji.amount END),0) FROM journal_items ji JOIN journal_entries j ON j.id = ji.journal_id LEFT JOIN group_list g ON g.id = ji.group_id WHERE ji.account_id = $AR AND j.tenant_id = 1 AND " . \App\Services\LedgerService::POSTED_SQL)->fetch_row()[0];
check('both invoices are in the ledger', $near($arBal(), 337.5) && InvoiceService::missingFromLedger($c, 1) === []);

// Simulate a ledger reset that left the invoice behind.
$jid = (int)$q1("SELECT journal_id FROM invoice_list WHERE tenant_id = 1 ORDER BY id LIMIT 1");
$c->query("DELETE FROM journal_items WHERE journal_id = $jid");
$c->query("DELETE FROM journal_entries WHERE id = $jid");
$miss = InvoiceService::missingFromLedger($c, 1);
check('the invoice with no journal is reported', count($miss) === 1 && $near($miss[0]['total'], 112.5));
check('AR is short by that invoice', $near($arBal(), 225.0));

$n = $inv->repostMissingToLedger();
check('the repair posts one invoice', $n === 1);
check('AR matches the invoices again', $near($arBal(), 337.5));
check('nothing is reported afterwards', InvoiceService::missingFromLedger($c, 1) === []);
check('running it twice posts nothing more', $inv->repostMissingToLedger() === 0 && $near($arBal(), 337.5));
$vat = (float)$c->query("SELECT COALESCE(SUM(ji.amount),0) FROM journal_items ji JOIN journal_entries j ON j.id = ji.journal_id WHERE ji.account_id = $VATOUT AND j.tenant_id = 1")->fetch_row()[0];
check('VAT was re-posted too', $near($vat, 37.5));
nv_done();
