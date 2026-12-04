<?php
// An accountant's walk through the books: sales, receipts, purchases, bill payments, credit notes, VAT and journals,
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
[$sv, $su, $sp] = nv_db_server();
foreach (['DB_SERVER' => $sv, 'DB_USERNAME' => $su, 'DB_PASSWORD' => $sp, 'DB_NAME' => $db] as $k => $v) { if (!defined($k)) define($k, $v); }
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


use App\Services\CrmService;
$ct = \App\Core\Container::getInstance();
$ct->singleton(\mysqli::class, $c);
$ct->singleton(\SystemSettings::class, $s);
$crm = new CrmService($c, $s);
$mk = function (float $amt) use ($c) {
    $c->query("INSERT INTO crm_opportunities (tenant_id, title, party_id, stage, amount, probability) VALUES (1, 'Deal $amt', 1, 'qualification', $amt, 20)");
    return (int)$c->insert_id;
};
(new \App\Services\TaxService($c, $s))->codes();   // the app seeds its default codes
$c->query("UPDATE tax_codes SET is_default = 0 WHERE tenant_id = 1");   // start with no default sales tax
// No default sales tax rate: the invoice carries no tax.
$o1 = $mk(1000);
$r = $res($crm->convertToInvoice($o1));
check('converts with no default tax (' . ($r['msg'] ?? '') . ')', ($r['status'] ?? '') === 'success');
$i = $c->query("SELECT total, tax_amount FROM invoice_list WHERE id = " . (int)$r['invoice_id'])->fetch_assoc();
check('no default rate means no tax, total = deal (got ' . json_encode($i) . ')', $near($i['total'], 1000) && $near($i['tax_amount'], 0));

// Company default sales tax 15%: the deal value is what the customer pays, VAT included.
$c->query("INSERT INTO tax_codes (tenant_id, name, rate, applies_to, is_default) VALUES (1, 'Test VAT 15%', 15, 'sale', 1)");
$o2 = $mk(1150);
$r = $res($crm->convertToInvoice($o2));
check('converts with a default tax (' . ($r['msg'] ?? '') . ')', ($r['status'] ?? '') === 'success');
$i = $c->query("SELECT total, tax_amount FROM invoice_list WHERE id = " . (int)$r['invoice_id'])->fetch_assoc();
check('invoice total still equals the deal value', $near($i['total'], 1150));
check('the VAT portion (150) is split out using the company default rate', $near($i['tax_amount'], 150));
$vat = (float)$c->query("SELECT COALESCE(SUM(ji.amount),0) FROM journal_items ji JOIN journal_entries j ON j.id = ji.journal_id WHERE ji.account_id = $VATOUT AND j.tenant_id = 1")->fetch_row()[0];
check('output VAT is posted to the ledger', $near($vat, 150));
nv_done();
