<?php
require_once(__DIR__ . '/../../config.php');

if(!isset($_GET['id']) || !is_numeric($_GET['id'])){
    echo "<script>alert('Invalid Invoice ID'); location.replace('./?page=invoices');</script>";
    exit;
}

$tenant_id = $_settings->active_tenant_id();
$id = intval($_GET['id']);

$qry = $conn->query("
    SELECT i.*,
           p.party_code, p.name AS party_name, p.email AS party_email, p.phone AS party_phone, p.tin AS party_tin, p.address AS party_address,
           u.firstname, u.lastname
    FROM `invoice_list` i
    INNER JOIN `party_list` p ON p.id = i.party_id
    LEFT JOIN `users` u ON u.id = i.created_by
    WHERE i.id = '{$id}' AND i.tenant_id = '{$tenant_id}'
");

if($qry->num_rows <= 0){
    echo "<script>alert('Invoice not found'); location.replace('./?page=invoices');</script>";
    exit;
}

$invoice = $qry->fetch_assoc();

$items = $conn->query("SELECT * FROM `invoice_items` WHERE invoice_id = '{$id}' ORDER BY id ASC");

// A foreign-currency invoice is shown in its own currency; the books hold the base-currency equivalent.
$is_fc = !empty($invoice['currency']);
$fx_base = (new \App\Services\FxService($conn, $_settings))->baseCurrency();
if($is_fc){
    $fcq = $conn->query("SELECT COALESCE(SUM(qty*unit_price),0) s, COALESCE(SUM(tax_amount),0) t FROM `invoice_items` WHERE invoice_id = '{$id}'")->fetch_assoc();
    $fc_total = (float)$invoice['total_fc'];
    $fc_sub = round((float)$fcq['s'], 2);
    $fc_tax = round((float)$fcq['t'], 2);
    $fc_disc = max(0, round($fc_sub + $fc_tax - $fc_total, 2));
    $fc_paid = (float)$invoice['paid_fc'];
    $fc_bal = max(0, round($fc_total - $fc_paid - (float)$invoice['credited_fc'], 2));
    $cc = htmlspecialchars($invoice['currency']) . ' ';
}

// Get payment history / allocations for this invoice
$payments = $conn->query("
    SELECT pa.amount AS allocated_amount, p.payment_no, p.payment_date, p.method, p.reference
    FROM `payment_allocations` pa
    INNER JOIN `payment_list` p ON p.id = pa.payment_id
    WHERE pa.invoice_id = '{$id}'
    ORDER BY p.payment_date DESC
");


// Fetch active tenant customized invoice template
$tmpl = [
    'template_name' => 'standard',
    'bg_color'      => '#ffffff',
    'label_color'   => '#0f172a',
    'font_color'    => '#334155',
    'font_family'   => 'sans-serif',
    'logo_path'     => $_settings->tenant_branding()['logo'] ?: ''
];

$tmpl_qry = $conn->query("SELECT * FROM `invoice_templates` WHERE tenant_id = '{$tenant_id}' LIMIT 1");
if ($tmpl_qry && $tmpl_qry->num_rows > 0) {
    $trow = $tmpl_qry->fetch_assoc();
    $tmpl['template_name'] = $trow['template_name'] ?: 'standard';
    $tmpl['bg_color']      = $trow['bg_color'] ?: '#ffffff';
    $tmpl['label_color']   = $trow['label_color'] ?: '#0f172a';
    $tmpl['font_color']    = $trow['font_color'] ?: '#334155';
    $tmpl['font_family']   = $trow['font_family'] ?: 'sans-serif';
    $tmpl['footer_notes']  = (string)($trow['footer_notes'] ?? '');
    if (!empty($trow['logo_path'])) {
        $tmpl['logo_path'] = $trow['logo_path'];
    }
}

// Overrides via GET parameters
if (isset($_GET['view'])) $tmpl['template_name'] = \App\Support\InvoiceStyle::layout($_GET['view']) ?? $tmpl['template_name'];
if (isset($_GET['color'])) $tmpl['label_color'] = \App\Support\InvoiceStyle::colour($_GET['color']) ?? $tmpl['label_color'];
// Anything stored that is not a plain colour / known font falls back to the default look.
$tmpl['bg_color']    = \App\Support\InvoiceStyle::colour($tmpl['bg_color']) ?? '#ffffff';
$tmpl['label_color'] = \App\Support\InvoiceStyle::colour($tmpl['label_color']) ?? '#0f172a';
$tmpl['font_color']  = \App\Support\InvoiceStyle::colour($tmpl['font_color']) ?? '#334155';
$tmpl['font_family'] = \App\Support\InvoiceStyle::family($tmpl['font_family']) ?? 'sans-serif';

$status_class = [
    'draft'          => 'warning',
    'unpaid'         => 'danger',
    'partially_paid' => 'warning',
    'paid'           => 'success',
    'cancelled'      => 'dark'
][$invoice['status']] ?? 'secondary';
?>

<style>
    :root {
        --inv-bg: <?= htmlspecialchars($tmpl['bg_color']) ?>;
        --inv-label: <?= htmlspecialchars($tmpl['label_color']) ?>;
        --inv-font-color: <?= htmlspecialchars($tmpl['font_color']) ?>;
        --inv-font-family: <?= htmlspecialchars($tmpl['font_family']) ?>;
    }
    @media print {
        .no-print { display: none !important; }
        .card { border: none !important; box-shadow: none !important; }
        .card-header, .card-footer { display: none !important; }
        body { background: #fff !important; }
    }
    #print-area {
        background-color: var(--inv-bg) !important;
        color: var(--inv-font-color) !important;
        font-family: var(--inv-font-family) !important;
    }
    .invoice-title { font-size: 1.8rem; font-weight: 700; color: var(--inv-label); }
    .text-inv-label { color: var(--inv-label) !important; }
    .bg-inv-label { background-color: var(--inv-label) !important; color: #ffffff !important; }

    /* Template Specific Styling */
    <?php if ($tmpl['template_name'] == 'spreadsheet'): ?>
        .inv-table { border: 1px solid #cbd5e1 !important; }
        .inv-table th { background: #f1f5f9 !important; color: var(--inv-font-color) !important; border: 1px solid #cbd5e1 !important; }
        .inv-table td { border: 1px solid #cbd5e1 !important; }
    <?php elseif ($tmpl['template_name'] == 'continental'): ?>
        .inv-header-banner { background: var(--inv-label) !important; color: #ffffff !important; padding: 1.5rem; border-radius: 8px; }
        .inv-header-banner h3, .inv-header-banner h4, .inv-header-banner p, .inv-header-banner .invoice-title { color: #ffffff !important; }
        .inv-table th { background: #1e293b !important; color: #ffffff !important; }
    <?php elseif ($tmpl['template_name'] == 'compact'): ?>
        #print-area { padding: 1.25rem !important; }
        .inv-table th, .inv-table td { padding: 0.3rem 0.5rem !important; }
        .inv-table th { background: #0f172a !important; color: #ffffff !important; }
    <?php else: ?>
        .inv-table th { background: var(--inv-label) !important; color: #ffffff !important; }
    <?php endif; ?>
</style>

<div class="card card-outline card-primary">
    <div class="card-header no-print d-flex justify-content-between align-items-center">
        <h3 class="card-title m-0">
            Invoice <strong>#<?= htmlspecialchars($invoice['invoice_no']) ?></strong>
        </h3>
        <div class="card-tools d-flex align-items-center gap-2">
            <!-- View Selector Dropdown -->
            <div class="btn-group mr-2">
                <button type="button" class="btn btn-sm btn-outline-navy dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-palette mr-1"></i> Template: <?= ucfirst($tmpl['template_name']) ?>
                </button>
                <div class="dropdown-menu dropdown-menu-right">
                    <a class="dropdown-item" href="./?page=templates/manage_template"><i class="fas fa-sliders-h mr-1 text-primary"></i> Customize Layout & Colors</a>
                    <div class="dropdown-divider"></div>
                    <a class="dropdown-item <?= $tmpl['template_name'] == 'standard' ? 'active' : '' ?>" href="./?page=invoices/view&id=<?= $id ?>&view=standard">Standard Layout</a>
                    <a class="dropdown-item <?= $tmpl['template_name'] == 'spreadsheet' ? 'active' : '' ?>" href="./?page=invoices/view&id=<?= $id ?>&view=spreadsheet">Spreadsheet Layout</a>
                    <a class="dropdown-item <?= $tmpl['template_name'] == 'continental' ? 'active' : '' ?>" href="./?page=invoices/view&id=<?= $id ?>&view=continental">Continental Layout</a>
                    <a class="dropdown-item <?= $tmpl['template_name'] == 'compact' ? 'active' : '' ?>" href="./?page=invoices/view&id=<?= $id ?>&view=compact">Compact Layout</a>
                </div>
            </div>

            <?php if($invoice['status'] === 'draft'): ?>
            <a href="./?page=invoices/manage_invoice&id=<?= (int)$invoice['id'] ?>" class="btn btn-sm btn-success">
                <i class="fa fa-paper-plane"></i> Review and post
            </a>
            <?php endif; ?>
            <?php if($invoice['balance'] > 0 && $invoice['status'] !== 'draft'): ?>
            <a href="./?page=payments/manage_payment&party_id=<?= $invoice['party_id'] ?>&invoice_id=<?= $invoice['id'] ?>" class="btn btn-sm btn-success">
                <i class="fa fa-money-bill-wave"></i> Record Receipt
            </a>
            <?php endif; ?>
            <?php if(!in_array($invoice['status'], ['cancelled', 'draft'], true)): ?>
            <button type="button" id="btn_cancel_invoice" class="btn btn-sm btn-outline-danger" title="Reverse this invoice in the ledger">
                <i class="fa fa-ban"></i> Cancel invoice
            </button>
            <?php endif; ?>
            <?php if($invoice['status'] !== 'draft'): ?>
            <button type="button" id="btn_email_inv" class="btn btn-sm btn-warning">
                <i class="fa fa-envelope"></i> Email Invoice
            </button>
            <?php endif; ?>
            <a href="invoices/invoice_pdf.php?id=<?= (int)$invoice['id'] ?>" target="_blank" rel="noopener" class="btn btn-sm btn-info">
                <i class="fa fa-file-pdf"></i> View PDF
            </a>
            <a href="invoices/invoice_pdf.php?id=<?= (int)$invoice['id'] ?>&download=1" class="btn btn-sm btn-outline-info">
                <i class="fa fa-download"></i> Download
            </a>
            <a href="./?page=invoices/manage_invoice&clone=<?= (int)$invoice['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Start a new invoice with the same customer and lines">
                <i class="fa fa-clone"></i> Clone
            </a>
            <button onclick="nvPrintInvoice()" class="btn btn-sm btn-secondary">
                <i class="fa fa-print"></i> Print Invoice
            </button>
            <a href="./?page=invoices" class="btn btn-sm btn-default">
                <i class="fa fa-arrow-left"></i> Back to List
            </a>
        </div>
    </div>

    <div class="card-body p-4" id="print-area">
        <!-- Header Banner -->
        <div class="row border-bottom pb-3 mb-4 align-items-center <?= $tmpl['template_name'] == 'continental' ? 'inv-header-banner' : '' ?>">
            <div class="col-md-6 d-flex align-items-center">
                <?php if(!empty($tmpl['logo_path'])): ?>
                    <img src="<?= validate_image($tmpl['logo_path']) ?>" alt="Logo" class="mr-3 rounded" style="max-height: 75px; width: auto; object-fit: contain;">
                <?php endif; ?>
                <div>
                    <?php $nv_brand = $_settings->tenant_branding(); ?>
                    <h3 class="font-weight-bold text-inv-label mb-1"><?= htmlspecialchars($nv_brand['name']) ?></h3>
                    <p class="mb-0 text-muted small"><?= htmlspecialchars($nv_brand['address']) ?></p>
                    <p class="mb-0 text-muted small">
                        <b>Email:</b> <?= htmlspecialchars($nv_brand['email']) ?> | <b>Phone:</b> <?= htmlspecialchars($nv_brand['phone']) ?>
                    </p>
                    <?php if(!empty($nv_brand['website'])): ?><p class="mb-0 text-muted small"><?= htmlspecialchars(preg_replace('#^https?://#i', '', $nv_brand['website'])) ?></p><?php endif; ?>
                    <?php if(!empty($nv_brand['tin']) || !empty($nv_brand['vat_no'])): ?>
                    <p class="mb-0 text-muted small"><?php if(!empty($nv_brand['tin'])): ?><b>TIN:</b> <?= htmlspecialchars($nv_brand['tin']) ?><?php endif; ?><?php if(!empty($nv_brand['tin']) && !empty($nv_brand['vat_no'])): ?> | <?php endif; ?><?php if(!empty($nv_brand['vat_no'])): ?><b>VAT reg.:</b> <?= htmlspecialchars($nv_brand['vat_no']) ?><?php endif; ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-6 text-right">
                <div class="invoice-title">TAX INVOICE</div>
                <h4 class="font-weight-bold mb-1">#<?= htmlspecialchars($invoice['invoice_no']) ?></h4>
                <p class="mb-1 text-muted small"><b>Invoice Date:</b> <?= date('d M Y', strtotime($invoice['invoice_date'])) ?></p>
                <p class="mb-1 text-muted small"><b>Due Date:</b> <?= $invoice['due_date'] ? date('d M Y', strtotime($invoice['due_date'])) : '—' ?></p>
                <span class="badge badge-<?= $status_class ?> px-3 py-1 font-weight-normal mt-1">
                    <?= strtoupper(str_replace('_', ' ', $invoice['status'])) ?>
                </span>
            </div>
        </div>

        <!-- Customer / Billed To Info -->
        <div class="row mb-4 p-3 rounded" style="background-color: rgba(15, 23, 42, 0.03); border: 1px solid rgba(15, 23, 42, 0.08);">
            <div class="col-md-6">
                <h6 class="text-uppercase font-weight-bold text-inv-label mb-2">Billed To:</h6>
                <h5 class="font-weight-bold mb-1"><?= htmlspecialchars($invoice['party_name']) ?></h5>
                <p class="mb-1 text-muted small"><b>Code:</b> <?= htmlspecialchars($invoice['party_code']) ?></p>
                <?php if($invoice['party_tin']): ?>
                    <p class="mb-1 text-muted small"><b>TIN:</b> <?= htmlspecialchars($invoice['party_tin']) ?></p>
                <?php endif; ?>
                <?php if($invoice['party_email']): ?>
                    <p class="mb-1 text-muted small"><b>Email:</b> <?= htmlspecialchars($invoice['party_email']) ?></p>
                <?php endif; ?>
                <?php if($invoice['party_phone']): ?>
                    <p class="mb-1 text-muted small"><b>Phone:</b> <?= htmlspecialchars($invoice['party_phone']) ?></p>
                <?php endif; ?>
            </div>
            <div class="col-md-6 text-right">
                <h6 class="text-uppercase font-weight-bold text-inv-label mb-2">Billing Address:</h6>
                <p class="mb-0 text-muted small"><?= nl2br(htmlspecialchars($invoice['party_address'] ?? 'N/A')) ?></p>
            </div>
        </div>

        <!-- Line Items Table -->
        <div class="table-responsive mb-4">
            <table class="table inv-table table-striped table-sm">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Item & Description</th>
                        <th class="text-center" width="80">Qty</th>
                        <th class="text-right" width="120">Unit Price</th>
                        <th class="text-center" width="90">Tax Rate</th>
                        <th class="text-right" width="130">Total<?php echo $_settings->currency_tag() ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $i = 1;
                    while($row = $items->fetch_assoc()):
                    ?>
                    <tr>
                        <td class="text-center"><?= $i++ ?></td>
                        <td>
                            <strong><?= htmlspecialchars($row['item_name']) ?></strong>
                            <?php if($row['description']): ?>
                                <br><small class="text-muted"><?= htmlspecialchars($row['description']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?= number_format($row['qty'], 2) ?></td>
                        <td class="text-right"><?= number_format($row['unit_price'], 2) ?></td>
                        <td class="text-center"><?= number_format($row['tax_rate'], 1) ?>%</td>
                        <td class="text-right font-weight-bold"><?= number_format($row['amount'], 2) ?></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

        <!-- Totals Summary -->
        <div class="row">
            <div class="col-md-7">
                <?= \App\Services\ExtrafieldService::viewBlock('invoice', (int)$invoice['id'], $conn, $_settings) ?>
                <?php if(!empty($invoice['notes'])): ?>
                <div class="border p-3 rounded mb-3 bg-light">
                    <h6 class="font-weight-bold text-inv-label mb-1"><i class="fas fa-sticky-note"></i> Notes & Terms:</h6>
                    <p class="mb-0 small text-muted"><?= nl2br(htmlspecialchars($invoice['notes'])) ?></p>
                </div>
                <?php endif; ?>

                <?php if(trim((string)($tmpl['footer_notes'] ?? '')) !== ''): ?>
                <p class="small text-muted mb-3"><?= nl2br(htmlspecialchars($tmpl['footer_notes'])) ?></p>
                <?php endif; ?>

                <?php if(!empty($nv_brand['bank_details'])): ?>
                <div class="border p-3 rounded mb-3 bg-light">
                    <h6 class="font-weight-bold text-inv-label mb-1"><i class="fas fa-university"></i> How to pay:</h6>
                    <p class="mb-0 small text-muted"><?= nl2br(htmlspecialchars($nv_brand['bank_details'])) ?></p>
                </div>
                <?php endif; ?>

                <?php if($payments->num_rows > 0): ?>
                <div class="border p-3 rounded bg-light">
                    <h6 class="font-weight-bold text-success mb-2"><i class="fas fa-history"></i> Payment History:</h6>
                    <table class="table table-sm table-borderless m-0 small">
                        <thead>
                            <tr class="border-bottom">
                                <th>Receipt No</th>
                                <th>Date</th>
                                <th>Method</th>
                                <th class="text-right">Amount Paid</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($pay = $payments->fetch_assoc()): ?>
                            <tr>
                                <td><b><?= htmlspecialchars($pay['payment_no']) ?></b></td>
                                <td><?= date('d M Y', strtotime($pay['payment_date'])) ?></td>
                                <td><?= ucfirst($pay['method']) ?></td>
                                <td class="text-right font-weight-bold text-success">$<?= number_format($pay['allocated_amount'], 2) ?></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

            <div class="col-md-5">
                <div class="card border shadow-none bg-light p-3">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Subtotal:</span>
                        <strong class="text-dark"><?= $is_fc ? $cc.number_format($fc_sub, 2) : '$'.number_format($invoice['subtotal'], 2) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Tax / VAT Amount:</span>
                        <strong class="text-dark"><?= $is_fc ? $cc.number_format($fc_tax, 2) : '$'.number_format($invoice['tax_amount'], 2) ?></strong>
                    </div>
                    <?php if($invoice['discount'] > 0): ?>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Discount:</span>
                        <strong class="text-danger">-<?= $is_fc ? $cc.number_format($fc_disc, 2) : '$'.number_format($invoice['discount'], 2) ?></strong>
                    </div>
                    <?php endif; ?>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="font-weight-bold h6">Grand Total:</span>
                        <strong class="font-weight-bold h5 text-inv-label"><?= $is_fc ? $cc.number_format($fc_total, 2) : '$'.number_format($invoice['total'], 2) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Amount Paid:</span>
                        <strong class="text-success"><?= $is_fc ? $cc.number_format($fc_paid, 2) : '$'.number_format($invoice['paid_amount'], 2) ?></strong>
                    </div>
                    <?php if($is_fc): ?>
                    <div class="text-muted small text-right mb-2">Recorded at <?= rtrim(rtrim(number_format((float)$invoice['fx_rate'], 8, '.', ''), '0'), '.') ?> = <?= htmlspecialchars($fx_base) ?> <?= number_format($invoice['total'], 2) ?> (balance <?= number_format($invoice['balance'], 2) ?>)</div>
                    <?php endif; ?>
                    <div class="d-flex justify-content-between pt-2 border-top">
                        <span class="font-weight-bold h6 text-danger">Balance Due:</span>
                        <strong class="font-weight-bold h5 text-danger"><?= $is_fc ? $cc.number_format($fc_bal, 2) : '$'.number_format($invoice['balance'], 2) ?></strong>
                    </div>
                </div>
            </div>
        </div>

        <script>
        $(document).ready(function(){
            $('#btn_cancel_invoice').click(function(){
                nvConfirm("Cancel this invoice? It is reversed in the ledger, its stock is returned and nothing stays owing. The invoice stays on record as cancelled.", function(){
                    start_loader();
                    $.ajax({ url: _base_url_ + "classes/Master.php?f=cancel_invoice", method: "POST", data: {id: <?= (int)$invoice['id'] ?>}, dataType: "json",
                        error: function(){ alert_toast("An error occurred.", "error"); end_loader(); },
                        success: function(resp){
                            if (resp && resp.status == 'success') { location.reload(); }
                            else { alert_toast((resp && resp.msg) || "An error occurred.", "error"); end_loader(); }
                        } });
                });
            });
            $('#btn_email_inv').click(function(){
                nvPrompt("Enter customer email address:", "<?= htmlspecialchars($invoice['party_email'] ?? '') ?>", function(email){
                    if(email){
                        start_loader();
                        $.ajax({
                            url: _base_url_ + "classes/Master.php?f=email_invoice",
                            method: "POST",
                            data: { id: "<?= $invoice['id'] ?>", custom_email: email },
                            dataType: "json",
                            error: err => {
                                console.log(err);
                                alert_toast("An error occurred.", 'error');
                                end_loader();
                            },
                            success: function(resp){
                                end_loader();
                                if(resp.status == 'success'){
                                    alert_toast(resp.msg, 'success');
                                } else {
                                    alert_toast(resp.msg || "Failed to send email.", 'error');
                                }
                            }
                        });
                    }
                }.bind(this), {required: 'Enter an email address.'});
            });
        });
        </script>
        <div class="row mt-5 pt-4">
            <div class="col-6 text-center">
                <p class="border-top pt-2 mb-0 font-weight-bold">Customer Signature</p>
            </div>
            <div class="col-6 text-center">
                <p class="border-top pt-2 mb-0 font-weight-bold">Authorized Signature</p>
            </div>
        </div>
    </div>

    <div class="card-footer text-center no-print">
        <button onclick="nvPrintInvoice()" class="btn btn-primary">
            <i class="fa fa-print"></i> Print Invoice
        </button>
        <a href="./?page=invoices" class="btn btn-default">
            <i class="fa fa-arrow-left"></i> Back to Invoices
        </a>
    </div>
</div>
<script>
// "Save as PDF" from the print dialog names the file after the page title: Customer-InvoiceNo.
function nvPrintInvoice(){
    var t = document.title, n = <?= json_encode(trim(preg_replace('/[^A-Za-z0-9.]+/', '-', $invoice['party_name'] . ' ' . $invoice['invoice_no']), '-.')) ?>;
    var back = function(){ document.title = t; window.removeEventListener('afterprint', back); };
    window.addEventListener('afterprint', back);
    document.title = n.replace(/ /g,'-');
    window.print();
}
</script>
