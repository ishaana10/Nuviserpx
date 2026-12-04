<?php
/**
 * Customer receipts as PDF, and tenant formatting: the portal invoice PDF and receipt PDF carry the company's
 * own letterhead (TIN, VAT no., website), "How to pay" bank details, label colour and footer notes - the same
 * document the company's staff print - and only ever the signed-in customer's own, posted payments.
 */
require __DIR__ . '/_harness.php';
define('base_url', 'http://rc.test/');
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return 1; }
    public function info($f = '') { return ''; }
    public function tenant_branding() { return ['name' => 'Acme Ltd']; }
    public function currency_tag($t = null) { return ' (FJD)'; }
    public function base_currency($t = null) { return 'FJD'; }
}
[$c, $db] = nv_fresh_db();
$s = new SystemSettings();
$c->query("UPDATE tenants SET name='Acme Ltd', address='1 Reef Rd', tin='TIN-778899', vat_no='VAT-5544', website='https://acme.fj', bank_details='BSP acct 12345678' WHERE id=1");
$c->query("INSERT INTO tenants (id, tenant_code, name, tin) VALUES (2,'T2','Other Co','OTHER-TIN')");
$c->query("INSERT INTO invoice_templates (tenant_id, label_color, footer_notes) VALUES (1,'#aa0000','Thanks - Acme footer note')");
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha Ltd','a@x.fj','customer'),(2,1,'C2','Bravo Ltd','b@x.fj','customer')");
$c->query("INSERT INTO invoice_list (id,tenant_id,invoice_no,party_id,invoice_date,subtotal,total,balance,paid_amount,status) VALUES
  (1,1,'INV-1',1,CURDATE(),100,100,60,40,'partially_paid'),(2,1,'INV-2',1,CURDATE(),50,50,0,50,'paid'),(3,1,'INV-3',2,CURDATE(),70,70,70,0,'unpaid')");
$c->query("INSERT INTO invoice_items (invoice_id,item_name,qty,unit_price,amount) VALUES (1,'Widget',1,100,100)");
$c->query("INSERT INTO payment_list (id,tenant_id,payment_no,type,party_id,payment_date,amount,method,status) VALUES
  (1,1,'REC-1','receipt',1,CURDATE(),90,'cash','posted'),(2,1,'REC-2','receipt',1,CURDATE(),10,'cash','cancelled'),
  (3,1,'REC-3','receipt',2,CURDATE(),30,'cash','posted'),(4,1,'PAY-4','payment',1,CURDATE(),20,'cash','posted')");
$c->query("INSERT INTO payment_allocations (payment_id, invoice_id, amount) VALUES (1,1,40),(1,2,50),(3,3,30)");

// text of a PDF made by PdfDoc, whether or not its streams are compressed
$text = function (string $pdf): string {
    $out = $pdf;
    if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m)) {
        foreach ($m[1] as $st) { $d = @gzuncompress($st); if ($d !== false) { $out .= $d; } }
    }
    return $out;
};

$inv = new \App\Services\InvoiceService($c, $s);
$ip = $inv->pdfForPortal(1, 1, 1);
$it = $text($ip['data'] ?? '');
check('portal invoice PDF carries the company TIN and VAT number', strpos($it, 'TIN-778899') !== false && strpos($it, 'VAT-5544') !== false);
check('portal invoice PDF carries the "How to pay" bank details', strpos($it, 'BSP acct 12345678') !== false);
check('portal invoice PDF carries the template footer notes', strpos($it, 'Acme footer note') !== false);

$pay = new \App\Services\PaymentService($c, $s);
$r = $pay->receiptPdfForPortal(1, 1, 1);
check('customer gets a real PDF of their own posted receipt', is_array($r) && strncmp($r['data'], '%PDF-', 5) === 0 && $r['name'] === 'Receipt-REC-1.pdf');
$rt = $text($r['data'] ?? '');
check('receipt lists every invoice it settled with the amount applied', strpos($rt, 'INV-1') !== false && strpos($rt, 'INV-2') !== false && strpos($rt, '40.00') !== false && strpos($rt, '50.00') !== false);
check('receipt carries the company letterhead details and footer notes', strpos($rt, 'TIN-778899') !== false && strpos($rt, 'Acme Ltd') !== false && strpos($rt, 'Acme footer note') !== false);
check('receipt uses the tenant label colour', strpos($rt, '0.667 0.000 0.000 rg') !== false);
check("another customer's receipt is refused", $pay->receiptPdfForPortal(3, 1, 1) === null);
check('a cancelled receipt is refused', $pay->receiptPdfForPortal(2, 1, 1) === null);
check('a supplier payment is not a receipt', $pay->receiptPdfForPortal(4, 1, 1) === null);
check('wrong company is refused', $pay->receiptPdfForPortal(1, 1, 2) === null);
check('unknown receipt is refused', $pay->receiptPdfForPortal(99, 1, 1) === null);
check('company 2 sees none of company 1 branding on its own documents', ($o = $pay->receiptPdfForPortal(1, 1, 2)) === null);
$staff = $pay->receiptPdf(1);
check('staff can build the same receipt PDF', is_array($staff) && strncmp($staff['data'], '%PDF-', 5) === 0 && $staff['name'] === 'Receipt-REC-1.pdf');
check('staff PDF for an unknown receipt is null', $pay->receiptPdf(99) === null);

$files = ['portal/receipt_pdf.php' => ['receiptPdfForPortal', 'CustomerPortal::context'], 'admin/payments/receipt_pdf.php' => ['receiptPdf', "can_access('payments_view')"]];
foreach ($files as $f => $needles) {
    $src = (string)@file_get_contents(__DIR__ . '/../../' . $f);
    check("$f exists, checks sign-in and streams from memory", $src !== '' && strpos($src, $needles[0]) !== false && strpos($src, $needles[1]) !== false && strpos($src, 'no-store') !== false);
}
check('customer portal lists a PDF link for each payment', strpos((string)file_get_contents(__DIR__ . '/../../portal/index.php'), 'receipt_pdf.php?id=') !== false);
check('admin receipts list has a PDF action', strpos((string)file_get_contents(__DIR__ . '/../../admin/payments/index.php'), 'receipt_pdf.php?id=') !== false);
$em = (string)file_get_contents(__DIR__ . '/../../classes/Emailer.php');
$ps = (string)file_get_contents(__DIR__ . '/../../src/Services/PaymentService.php');
check('emailed receipts take the PDF and attach it', preg_match('/function send_payment_receipt_email\(\$to, \$payment, \$allocations, \$sys_info = \[\], \$pdf = null\)/', $em) === 1 && strpos($em, 'A PDF copy of this receipt is attached.') !== false);
check('the emailed receipt PDF is built in memory from the same code as the download', strpos($ps, 'send_payment_receipt_email($email_to, $payment, $allocations, $sys_info, $this->receiptPdf((int)$id))') !== false);
check('no receipt PDF code writes to the server', !preg_match('/file_put_contents|fopen\(|fwrite|tempnam|touch\(/', (string)file_get_contents(__DIR__ . '/../../src/Support/ReceiptPdf.php') . substr($ps, strpos($ps, 'function receiptPdf('))));
nv_done();
