<?php
// Shared invoice/receipt template: the PDF look follows layout, font, colours and background; the receipt has no
// signature lines; the footer text is saved and shown.
$root = dirname(__DIR__);
require_once "$root/vendor/autoload.php";
use App\Support\InvoicePdf;
use App\Support\ReceiptPdf;
use App\Support\PdfTemplate;
$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }

$d = PdfTemplate::from([]);
check('defaults: standard layout, Helvetica, no background', $d->layout === 'standard' && $d->font === 'Helvetica' && $d->bg === null);
$t = PdfTemplate::from(['template_name' => 'continental', 'font_family' => 'serif', 'label_color' => '#0af', 'font_color' => '#112233', 'bg_color' => '#fafafa']);
check('layout and fonts map to PDF fonts', $t->layout === 'continental' && $t->font === 'Times' && PdfTemplate::from(['font_family' => 'monospace'])->font === 'Courier');
check('a 3-digit colour is expanded', $t->label === [0, 170, 255]);
check('body text colour comes from the template', $t->text === [17, 34, 51]);
check('a tinted background is used, white is not painted', $t->bg === [250, 250, 250] && PdfTemplate::from(['bg_color' => '#ffffff'])->bg === null && PdfTemplate::from(['bg_color' => '#FFF'])->bg === null);
check('junk falls back to defaults', PdfTemplate::from(['template_name' => 'x', 'font_family' => ['a'], 'label_color' => 'red', 'bg_color' => '<b>'])->layout === 'standard');

$items = [['item_name' => 'Fogging', 'description' => 'per m2', 'qty' => 2, 'unit_price' => 50, 'tax_rate' => 15, 'amount' => 100]];
$inv = ['invoice_no' => 'INV-1', 'invoice_date' => '2026-12-01', 'due_date' => '2027-01-01', 'subtotal' => 100, 'discount' => 0, 'tax_amount' => 15, 'total' => 115, 'paid_amount' => 0, 'balance' => 115, 'status' => 'unpaid', 'notes' => ''];
$pay = ['payment_no' => 'RCT-1', 'payment_date' => '2026-12-05', 'method' => 'cash', 'reference' => '', 'amount' => 115];
$applied = [['invoice_no' => 'INV-1', 'applied' => 115, 'balance' => 0, 'status' => 'paid']];
$looks = [];
foreach (['standard', 'spreadsheet', 'continental', 'compact'] as $layout) {
    foreach (['sans-serif', 'serif', 'monospace'] as $fam) {
        $tm = ['template_name' => $layout, 'font_family' => $fam, 'label_color' => '#1e3a8a', 'font_color' => '#334155', 'bg_color' => '#f8fafc', 'footer_notes' => 'Bank: XYZ'];
        $i = InvoicePdf::render($inv, $items, ['name' => 'Coral Bay'], ['name' => 'Acme'], $tm, 'FJD');
        $r = ReceiptPdf::render($pay, $inv, ['name' => 'Coral Bay'], ['name' => 'Acme'], 'FJD', $tm, $applied);
        $looks[$layout . $fam] = md5($i);
        check("$layout / $fam invoice and receipt render", str_starts_with($i, '%PDF-') && str_starts_with($r, '%PDF-'));
    }
}
check('the four layouts really look different', count(array_unique(array_intersect_key($looks, array_flip(['standardsans-serif', 'spreadsheetsans-serif', 'continentalsans-serif', 'compactsans-serif'])))) === 4);
check('the three fonts really look different', count(array_unique([$looks['standardsans-serif'], $looks['standardserif'], $looks['standardmonospace']])) === 3);

$view = file_get_contents("$root/admin/payments/view.php");
check('the receipt screen has no signature lines', !str_contains($view, 'signature-area') && !str_contains($view, 'Customer Signature') && !str_contains($view, 'Authorized Signature'));
check('the receipt screen still says it is valid without a signature', str_contains($view, 'valid without a'));
check('the receipt screen follows the template', str_contains($view, 'invoice_templates') && str_contains($view, 'InvoiceStyle::'));
$page = file_get_contents("$root/admin/templates/manage_template.php");
check('the template page is for invoices and receipts', str_contains($page, 'Invoice &amp; Receipt') || str_contains($page, 'Invoice & Receipt'));
check('the template page has a footer text box', str_contains($page, 'name="footer_notes"'));
check('the template page previews a receipt too', str_contains($page, 'receipt_live_preview'));
exit($fail ? 1 : 0);
