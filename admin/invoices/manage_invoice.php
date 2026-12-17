<?php
require_once(__DIR__ . '/../../config.php');

$tenant_id = $_settings->active_tenant_id();
$default_tax_rate = number_format((new \App\Services\TaxService($conn, $_settings))->defaultRate('sale'), 2, '.', '');

if(isset($_GET['id']) && is_numeric($_GET['id']) && $_GET['id'] > 0){
    $inv_id_clean = intval($_GET['id']);
    $qry = $conn->query("SELECT * from `invoice_list` where id = '{$inv_id_clean}' and tenant_id = '{$tenant_id}' ");
    if($qry->num_rows > 0){
        foreach($qry->fetch_assoc() as $k => $v){
            $$k=$v;
        }
    }
}

// New invoices and drafts can be saved as a draft or posted; an invoice that is already posted is only ever saved as is.
$nv_is_posted_edit = isset($id) && (($status ?? '') !== 'draft');

// Clone: start a new invoice from an existing one (same customer, lines, notes and terms; new number, dates and no payments).
$clone_of = null;
if (!isset($id) && isset($_GET['clone']) && is_numeric($_GET['clone']) && $_GET['clone'] > 0) {
    $cl = $conn->query("SELECT * FROM `invoice_list` WHERE id = '" . intval($_GET['clone']) . "' AND tenant_id = '{$tenant_id}' LIMIT 1");
    if ($cl && ($src = $cl->fetch_assoc())) {
        $clone_of = (int)$src['id'];
        $clone_no = $src['invoice_no'];
        $terms_days = max(0, (int)round((strtotime($src['due_date'] ?: $src['invoice_date']) - strtotime($src['invoice_date'])) / 86400));
        foreach (['party_id', 'reference', 'currency', 'fx_rate', 'tax_type', 'notes', 'discount'] as $k) {
            if (array_key_exists($k, $src)) { $$k = $src[$k]; }
        }
        $invoice_date = date('Y-m-d');
        $due_date = date('Y-m-d', strtotime("+{$terms_days} days"));
        unset($fx_rate); // the rate on the new date applies
    }
}

$fx_svc = new \App\Services\FxService($conn, $_settings);
$fx_base = $fx_svc->baseCurrency();
$fx_currencies = $fx_svc->foreignCurrencies();

// Fetch products for line item dropdowns
$products_qry = $conn->query("SELECT * FROM `product_list` WHERE tenant_id = '{$tenant_id}' AND delete_flag = 0 AND status = 1 AND is_sold = 1 ORDER BY name ASC");
$products = [];
while($pr = $products_qry->fetch_assoc()){
    $products[$pr['id']] = $pr;
}

// Fetch GL accounts for line item accounting
$accounts_qry = $conn->query("SELECT * FROM `account_list` WHERE tenant_id = '{$tenant_id}' AND delete_flag = 0 AND status = 1 ORDER BY name ASC");
$accounts = [];
while($ac = $accounts_qry->fetch_assoc()){
    $accounts[] = $ac;
}
?>

<style>
.invoice-builder-card {
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 12px rgba(0,0,0,0.03);
    background: #ffffff;
}

.invoice-header-bar {
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    padding: 16px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-radius: 12px 12px 0 0;
}

.invoice-header-title {
    font-size: 1.25rem;
    font-weight: 700;
    color: #0f172a;
    margin: 0;
}

.form-label-custom {
    font-size: 0.82rem;
    font-weight: 600;
    color: #475569;
    margin-bottom: 5px;
}

.form-control-modern {
    border-radius: 6px;
    border: 1px solid #cbd5e1;
    font-size: 0.88rem;
    padding: 6px 10px;
    height: auto;
}

.form-control-modern:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
}

.items-table th {
    background-color: #f1f5f9;
    color: #334155;
    font-size: 0.8rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 10px;
    border-bottom: 1px solid #cbd5e1;
}

.items-table td {
    padding: 8px 6px;
    vertical-align: middle;
}

/* Phones: each invoice line is a stacked card, so nothing scrolls sideways. */
@media (max-width: 767px) {
    #items-table thead { display: none; }
    #items-table, #items-table tbody { display: block; width: 100%; }
    #items-table tbody tr.item-row {
        display: grid; grid-template-columns: 1fr 1fr; gap: 6px 10px;
        border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px; margin-bottom: 12px; background: #fff;
    }
    #items-table tbody tr.item-row td { display: block; border: 0; padding: 0; width: auto !important; }
    #items-table tbody tr.item-row td:nth-child(1), #items-table tbody tr.item-row td:nth-child(2) { grid-column: 1 / -1; }
    #items-table tbody tr.item-row td:nth-child(8) { grid-column: 1 / -1; text-align: right; }
    #items-table tbody tr.item-row td:not(:last-child)::before {
        display: block; font-size: 0.7rem; font-weight: 700; color: #64748b; margin-bottom: 2px;
    }
    #items-table tbody tr.item-row td:nth-child(1)::before { content: 'Item'; }
    #items-table tbody tr.item-row td:nth-child(2)::before { content: 'Description'; }
    #items-table tbody tr.item-row td:nth-child(3)::before { content: 'Qty'; }
    #items-table tbody tr.item-row td:nth-child(4)::before { content: 'Price'; }
    #items-table tbody tr.item-row td:nth-child(5)::before { content: 'Disc (%)'; }
    #items-table tbody tr.item-row td:nth-child(6)::before { content: 'Tax rate'; }
    #items-table tbody tr.item-row td:nth-child(7)::before { content: 'Amount'; }
}

.payment-badge-box {
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    border-radius: 8px;
    padding: 8px 12px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 0.82rem;
    color: #1d4ed8;
    font-weight: 600;
}

.totals-card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 18px 24px;
}
</style>

<div class="invoice-builder-card mb-4">
    <!-- Header Banner Bar -->
    <div class="invoice-header-bar">
        <h3 class="invoice-header-title">
            <i class="fas fa-file-invoice text-primary mr-2"></i>
            <?php echo isset($id) ? 'Edit Sales Invoice #'.$invoice_no : ($clone_of ? 'New invoice, copied from #'.htmlspecialchars($clone_no) : 'Set Up New Sales Invoice') ?>
        </h3>
        <div class="d-flex align-items-center gap-2">
            <a href="./?page=invoices" class="btn btn-sm btn-outline-secondary font-weight-bold mr-2">
                <i class="fas fa-times mr-1"></i> Cancel / Skip
            </a>
            <button type="button" class="btn btn-sm btn-outline-primary font-weight-bold" onclick="window.print()">
                <i class="fas fa-print mr-1"></i> Print Preview
            </button>
        </div>
    </div>

    <div class="p-4">
        <form action="" id="invoice-form" enctype="multipart/form-data">
            <input type="hidden" name="id" value="<?php echo isset($id) ? $id : '' ?>">
            <input type="hidden" name="status" id="inv_status" value="">

            <!-- First Form Row: Contact, Issue Date, Due Date, Invoice Number, Reference -->
            <div class="row mb-3">
                <!-- Customer / Contact -->
                <div class="col-lg-3 col-md-6 form-group">
                    <div class="d-flex justify-content-between align-items-center">
                        <label for="party_id" class="form-label-custom">Customer / Contact <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-xs btn-link p-0 text-primary font-weight-bold" id="btn_open_customer_modal">
                            <i class="fas fa-plus-circle mr-1"></i> Add Customer
                        </button>
                    </div>
                    <select name="party_id" id="party_id" class="form-control form-control-modern select2" required>
                        <option value="" disabled <?php echo !isset($party_id) ? 'selected' : '' ?>></option>
                        <?php
                        $parties = $conn->query("SELECT * FROM `party_list` WHERE tenant_id = '{$tenant_id}' AND delete_flag = 0 ORDER BY name ASC");
                        while($p = $parties->fetch_assoc()):
                        ?>
                        <option value="<?php echo $p['id'] ?>" data-limit="<?php echo isset($p['credit_limit']) ? htmlspecialchars((string)$p['credit_limit']) : '' ?>" data-terms="<?php echo isset($p['payment_terms_days']) ? (int)$p['payment_terms_days'] : '' ?>" <?php echo isset($party_id) && $party_id == $p['id'] ? 'selected' : '' ?>>
                            <?php echo htmlspecialchars($p['name']) . ($p['party_code'] ? ' ('.$p['party_code'].')' : '') ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                    <small class="text-muted d-block" id="credit_hint"></small>
                    <?php if ($_settings->can_access('settings_manage')): ?>
                    <label class="text-sm mt-1 mb-0 d-none" id="credit_override_box"><input type="checkbox" name="credit_override" value="1"> Allow over credit limit</label>
                    <?php endif; ?>
                </div>

                <!-- Issue Date -->
                <div class="col-lg-2 col-md-3 form-group">
                    <label for="invoice_date" class="form-label-custom">Issue Date <span class="text-danger">*</span></label>
                    <input type="date" name="invoice_date" id="invoice_date" class="form-control form-control-modern" value="<?php echo isset($invoice_date) ? $invoice_date : date('Y-m-d'); ?>" required/>
                </div>

                <!-- Due Date -->
                <div class="col-lg-2 col-md-3 form-group">
                    <label for="due_date" class="form-label-custom">Due Date <span class="text-danger">*</span></label>
                    <input type="date" name="due_date" id="due_date" class="form-control form-control-modern" value="<?php echo isset($due_date) ? $due_date : date('Y-m-d', strtotime('+30 days')); ?>" required/>
                </div>

                <!-- Invoice Number -->
                <div class="col-lg-2 col-md-6 form-group">
                    <label for="invoice_no" class="form-label-custom">Invoice Number <span class="text-danger">*</span></label>
                    <input type="text" name="invoice_no" id="invoice_no" class="form-control form-control-modern font-weight-bold" value="<?php echo isset($invoice_no) ? $invoice_no : ''; ?>" placeholder="Automatic (next number)"/>
                </div>

                <!-- Reference -->
                <div class="col-lg-3 col-md-6 form-group">
                    <label for="reference" class="form-label-custom">Reference / PO #</label>
                    <input type="text" name="reference" id="reference" class="form-control form-control-modern" placeholder="e.g. PO-98421" value="<?php echo isset($reference) ? htmlspecialchars($reference) : ''; ?>"/>
                </div>
            </div>

            <!-- Second Form Row: Currency, Amounts Are, Online Payments Banner -->
            <div class="row align-items-center mb-4 pb-3 border-bottom">
                <div class="col-md-3 form-group mb-md-0">
                    <label for="currency" class="form-label-custom">Currency</label>
                    <select name="currency" id="currency" class="form-control form-control-modern" <?php echo (!empty($currency) && (float)($paid_amount ?? 0) + (float)($credited_amount ?? 0) > 0) ? 'data-locked="1"' : '' ?>>
                        <option value="<?php echo htmlspecialchars($fx_base) ?>"><?php echo htmlspecialchars($fx_base) ?> (company currency)</option>
                        <?php foreach($fx_currencies as $fc): ?>
                        <option value="<?php echo htmlspecialchars($fc['code']) ?>" <?php echo (!empty($currency) && strtoupper($currency) === strtoupper($fc['code'])) ? 'selected' : '' ?>><?php echo htmlspecialchars($fc['code'] . ' - ' . $fc['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div id="fx_rate_box" class="mt-2" style="display:none">
                        <input type="number" step="any" min="0" name="fx_rate" id="fx_rate" class="form-control form-control-modern" placeholder="Rate (blank = rate on invoice date)" value="<?php echo !empty($fx_rate) ? htmlspecialchars(rtrim(rtrim((string)$fx_rate, '0'), '.')) : '' ?>">
                        <small class="text-muted">1 <span class="fx-cur-name"></span> = ? <?php echo htmlspecialchars($fx_base) ?>. Amounts on this invoice are in <span class="fx-cur-name"></span>.</small>
                    </div>
                </div>

                <div class="col-md-3 form-group mb-md-0">
                    <label for="tax_type" class="form-label-custom">Amounts Are</label>
                    <select name="tax_type" id="tax_type" class="form-control form-control-modern">
                        <option value="exclusive" selected>Tax exclusive (15% VAT added)</option>
                        <option value="inclusive">Tax inclusive (VAT included)</option>
                        <option value="none">No tax (0% Exempt)</option>
                    </select>
                </div>
            </div>

            <!-- Line Items Table Section -->
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="font-weight-bold text-navy m-0"><i class="fas fa-list mr-1"></i> Line Items</h6>
                <div>
                    <button type="button" class="btn btn-xs btn-outline-primary font-weight-bold mr-1" id="btn_open_manage_items">
                        <i class="fas fa-edit mr-1"></i> Option to Edit Item List
                    </button>
                    <button type="button" class="btn btn-xs btn-success font-weight-bold" id="btn_open_product_modal">
                        <i class="fas fa-plus-circle mr-1"></i> + Create New Item
                    </button>
                </div>
            </div>

            <div class="table-responsive mb-3">
                <table class="table table-bordered items-table" id="items-table">
                    <thead>
                        <tr>
                            <th width="26%">Item / Product</th>
                            <th width="30%">Description</th>
                            <th width="8%" class="text-center">Qty</th>
                            <th width="11%" class="text-right">Price</th>
                            <th width="8%" class="text-center">Disc (%)</th>
                            <th width="8%" class="text-center">Tax Rate</th>
                            <th width="10%" class="text-right">Amount<?php echo $_settings->currency_tag() ?></th>
                            <th width="4%" class="text-center"><i class="fas fa-cog"></i></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if(isset($id) || $clone_of):
                            $items = $conn->query("SELECT * FROM `invoice_items` WHERE invoice_id = '" . (isset($id) ? $id : $clone_of) . "' ORDER BY id ASC");
                            while($item = $items->fetch_assoc()):
                        ?>
                        <tr class="item-row">
                            <td>
                                <select name="product_id[]" class="form-control form-control-modern product-select mb-1">
                                    <option value=""></option>
                                    <option value="__new_item__" class="font-weight-bold text-primary">+ Create new item...</option>
                                    <?php foreach($products as $pid => $pr): ?>
                                        <option value="<?php echo $pid ?>" <?php echo (isset($item['product_id']) && $item['product_id'] == $pid) ? 'selected' : '' ?> data-price="<?php echo $pr['selling_price'] ?>" data-desc="<?php echo htmlspecialchars($pr['description']) ?>" data-code="<?php echo htmlspecialchars($pr['product_code']) ?>">
                                            <?php echo htmlspecialchars($pr['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="text" name="item_name[]" class="form-control form-control-modern item-name" placeholder="Item Name" value="<?php echo htmlspecialchars($item['item_name']) ?>" required>
                            </td>
                            <td><input type="text" name="item_desc[]" class="form-control form-control-modern" placeholder="Description" value="<?php echo htmlspecialchars($item['description']) ?>"></td>
                            <td><input type="number" step="any" name="item_qty[]" class="form-control form-control-modern text-center calc-item qty" value="<?php echo $item['qty'] ?>" required></td>
                            <td><input type="number" step="any" name="item_price[]" class="form-control form-control-modern text-right calc-item price" value="<?php echo $item['unit_price'] ?>" required></td>
                            <td><input type="number" step="any" name="item_discount_pct[]" class="form-control form-control-modern text-center calc-item disc_pct" value="<?php echo number_format((float)($item['discount_pct'] ?? 0), 2, '.', '') ?>"></td>
                            <td><input type="number" step="any" name="item_tax_rate[]" class="form-control form-control-modern text-center calc-item tax_rate" value="<?php echo $item['tax_rate'] ?>"></td>
                            <td><input type="number" step="any" name="item_amount[]" class="form-control form-control-modern text-right amount bg-light font-weight-bold" value="<?php echo $item['amount'] ?>" readonly></td>
                            <td class="text-center align-middle"><button type="button" class="btn btn-xs btn-outline-danger remove_row"><i class="fas fa-trash"></i></button></td>
                        </tr>
                        <?php
                            endwhile;
                        else:
                        ?>
                        <tr class="item-row">
                            <td>
                                <select name="product_id[]" class="form-control form-control-modern product-select mb-1">
                                    <option value=""></option>
                                    <option value="__new_item__" class="font-weight-bold text-primary">+ Create new item...</option>
                                    <?php foreach($products as $pid => $pr): ?>
                                        <option value="<?php echo $pid ?>" data-price="<?php echo $pr['selling_price'] ?>" data-desc="<?php echo htmlspecialchars($pr['description']) ?>" data-code="<?php echo htmlspecialchars($pr['product_code']) ?>">
                                            <?php echo htmlspecialchars($pr['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="text" name="item_name[]" class="form-control form-control-modern item-name" placeholder="Item / Service Name" required>
                            </td>
                            <td><input type="text" name="item_desc[]" class="form-control form-control-modern" placeholder="Optional description"></td>
                            <td><input type="number" step="any" name="item_qty[]" class="form-control form-control-modern text-center calc-item qty" value="1" required></td>
                            <td><input type="number" step="any" name="item_price[]" class="form-control form-control-modern text-right calc-item price" value="0.00" required></td>
                            <td><input type="number" step="any" name="item_discount_pct[]" class="form-control form-control-modern text-center calc-item disc_pct" value="0.00"></td>
                            <td><input type="number" step="any" name="item_tax_rate[]" class="form-control form-control-modern text-center calc-item tax_rate" value="<?= $default_tax_rate ?>"></td>
                            <td><input type="number" step="any" name="item_amount[]" class="form-control form-control-modern text-right amount bg-light font-weight-bold" value="0.00" readonly></td>
                            <td class="text-center align-middle"><button type="button" class="btn btn-xs btn-outline-danger remove_row"><i class="fas fa-trash"></i></button></td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Table Actions & File Upload -->
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
                <div class="d-flex align-items-center gap-2 mb-2 mb-sm-0">
                    <button type="button" class="btn btn-sm btn-outline-primary font-weight-bold mr-2" id="add_item_row">
                        <i class="fas fa-plus mr-1"></i> Add Row
                    </button>
                    <label class="btn btn-sm btn-outline-secondary font-weight-bold mb-0 cursor-pointer">
                        <i class="fas fa-paperclip mr-1"></i> Attach Files
                        <input type="file" name="invoice_file" class="d-none" id="invoice_file_input" onchange="$('#file_name_display').text(this.files[0] ? this.files[0].name : '')">
                    </label>
                    <span class="text-muted text-xs ml-2" id="file_name_display"></span>
                </div>
            </div>

            <!-- Lower Section: Notes & Totals Breakdown -->
            <div class="row pt-3 border-top">
                <div class="col-md-6 form-group">
                    <label for="notes" class="form-label-custom">Payment Terms & Notes</label>
                    <textarea name="notes" id="notes" rows="4" class="form-control form-control-modern" placeholder="Payment terms, bank details, or notes..."><?php echo isset($notes) ? htmlspecialchars($notes) : "Payment due within 30 days."; ?></textarea>
                </div>

                <div class="col-md-6">
                    <div class="totals-card">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="font-weight-bold text-muted">Subtotal:</span>
                            <input type="number" step="any" name="subtotal" id="subtotal" class="form-control form-control-sm text-right bg-transparent border-0 font-weight-bold" style="width: 150px;" value="<?php echo isset($subtotal) ? $subtotal : '0.00'; ?>" readonly>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="font-weight-bold text-muted">Total Tax (VAT 15%):</span>
                            <input type="number" step="any" name="tax_amount" id="tax_amount" class="form-control form-control-sm text-right bg-transparent border-0 font-weight-bold" style="width: 150px;" value="<?php echo isset($tax_amount) ? $tax_amount : '0.00'; ?>" readonly>
                        </div>
                        <div class="d-flex justify-content-between mb-2 align-items-center">
                            <span class="font-weight-bold text-muted">Overall Discount:</span>
                            <input type="number" step="any" name="discount" id="discount" class="form-control form-control-modern text-right calc-totals" style="width: 150px;" value="<?php echo isset($discount) ? $discount : '0.00'; ?>">
                        </div>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="font-weight-bold text-navy m-0">Total<?php echo $_settings->currency_tag() ?>:</h5>
                            <input type="number" step="any" name="total" id="total" class="form-control form-control-lg text-right bg-transparent border-0 font-weight-bold text-success" style="width: 200px; font-size: 1.6rem;" value="<?php echo isset($total) ? $total : '0.00'; ?>" readonly>
                        </div>
                    </div>
                </div>
            </div>

            <?php echo \App\Services\ExtrafieldService::formBlock('invoice', isset($id) ? (int)$id : 0, $conn, $_settings); ?>

            <!-- Footer Save Actions Bar -->
            <div class="nv-save-bar">
                <a href="./?page=invoices" class="btn btn-sm btn-outline-secondary font-weight-bold px-4 nv-bar-back" aria-label="Back to Invoices List">
                    <i class="fas fa-arrow-left mr-1"></i> <span class="nv-bar-label">Back to Invoices List</span>
                </a>
                <?php if($nv_is_posted_edit): ?>
                <button type="submit" class="btn btn-primary bg-gradient-primary font-weight-bold px-4 shadow-sm">
                    <i class="fas fa-save mr-1"></i> Save Invoice
                </button>
                <?php else: ?>
                <span class="text-muted small mr-auto ml-3 d-none d-md-inline">A draft is not in the ledger and is not owed by the customer until you post it.</span>
                <button type="button" class="btn btn-outline-secondary font-weight-bold px-4 mr-2" id="btn_save_draft">
                    <i class="fas fa-save mr-1"></i> Save as Draft
                </button>
                <button type="button" class="btn btn-primary bg-gradient-primary font-weight-bold px-4 shadow-sm" id="btn_post_invoice">
                    <i class="fas fa-paper-plane mr-1"></i> Post Invoice
                </button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 1: QUICK ADD CUSTOMER -->
<div class="modal fade" id="modal_quick_customer" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-navy text-white py-2">
                <h5 class="modal-title font-weight-bold"><i class="fas fa-user-plus mr-1"></i> Quick Add New Customer</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="form_quick_customer">
                <div class="modal-body">
                    <div class="form-group mb-2">
                        <label class="form-label-custom">Customer Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control form-control-modern" placeholder="Company or Individual Name" required>
                    </div>
                    <div class="form-group mb-2">
                        <label class="form-label-custom">Customer Code</label>
                        <input type="text" name="party_code" class="form-control form-control-modern" placeholder="Automatic">
                    </div>
                    <div class="row">
                        <div class="col-6 form-group mb-2">
                            <label class="form-label-custom">Email</label>
                            <input type="email" name="email" class="form-control form-control-modern" placeholder="email@domain.com">
                        </div>
                        <div class="col-6 form-group mb-2">
                            <label class="form-label-custom">Phone</label>
                            <input type="text" name="phone" class="form-control form-control-modern" placeholder="+679 000 0000">
                        </div>
                    </div>
                    <div class="form-group mb-0">
                        <label class="form-label-custom">Address / City</label>
                        <input type="text" name="address" class="form-control form-control-modern" placeholder="Billing address">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary font-weight-bold">Save & Select Customer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL 2: NEW ITEM MODAL (Matching User Attachment Screenshot 2) -->
<div class="modal fade" id="modal_quick_product" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content border-0 shadow-lg rounded-lg">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title font-weight-bold text-dark m-0">New item</h5>
                <button type="button" class="close text-muted" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="form_quick_product">
                <input type="hidden" name="id" id="item_modal_id" value="">
                <input type="hidden" name="is_tracked" value="0"><input type="hidden" name="is_sold" value="0"><input type="hidden" name="is_purchased" value="0">
                <div class="modal-body p-4">
                    <div class="row mb-3">
                        <div class="col-md-5 form-group">
                            <label class="form-label-custom">Code <span class="text-muted">(required)</span></label>
                            <input type="text" name="product_code" id="item_modal_code" class="form-control form-control-modern" value="ITEM-<?php echo rand(100,999) ?>" required>
                        </div>
                        <div class="col-md-7 form-group">
                            <label class="form-label-custom">Name</label>
                            <input type="text" name="name" id="item_modal_name" class="form-control form-control-modern" placeholder="e.g. Consulting Fee / Product A" required>
                        </div>
                    </div>

                    <!-- Checkboxes -->
                    <div class="form-group mb-3">
                        <div class="custom-control custom-checkbox mb-2">
                            <input type="checkbox" class="custom-control-input" id="item_is_tracked" name="is_tracked" value="1">
                            <label class="custom-control-label font-weight-bold text-dark" for="item_is_tracked">Track inventory item</label>
                        </div>
                        <small class="text-muted d-block ml-4">
                            Track the quantity and value of stock on hand. This option is suitable for organisations with less than 4,000 products or services.
                        </small>
                    </div>

                    <div class="form-group mb-3">
                        <div class="custom-control custom-checkbox mb-2">
                            <input type="checkbox" class="custom-control-input" id="item_is_purchased" name="is_purchased" value="1" checked>
                            <label class="custom-control-label font-weight-bold text-dark" for="item_is_purchased">Purchase</label>
                        </div>
                        <small class="text-muted d-block ml-4">Add item to bills, purchase orders, and other purchase transactions</small>
                    </div>

                    <div class="form-group mb-3">
                        <div class="custom-control custom-checkbox mb-2">
                            <input type="checkbox" class="custom-control-input" id="item_is_sold" name="is_sold" value="1" checked>
                            <label class="custom-control-label font-weight-bold text-dark" for="item_is_sold">Sell</label>
                        </div>
                        <small class="text-muted d-block ml-4 mb-2">Add item to invoices, quotes, and other sales transactions</small>

                        <div class="row ml-3 pt-2" id="sell_options_container">
                            <div class="col-md-4 form-group">
                                <label class="form-label-custom">Sale price<?php echo $_settings->currency_tag() ?></label>
                                <input type="number" step="any" name="selling_price" id="item_modal_price" class="form-control form-control-modern" value="0.00" required>
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="form-label-custom">Sales account</label>
                                <select name="sales_account_id" id="item_modal_account" class="form-control form-control-modern">
                                    <?php foreach($accounts as $ac): ?>
                                        <option value="<?php echo $ac['id'] ?>"><?php echo htmlspecialchars($ac['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="form-label-custom">Tax rate</label>
                                <select name="tax_rate_value" id="item_modal_tax" class="form-control form-control-modern">
                                    <?php foreach ((new \App\Services\TaxService($conn, $_settings))->codes('sale') as $tc): ?>
                                    <option value="<?= htmlspecialchars(number_format((float)$tc['rate'], 2, '.', '')) ?>"<?= (int)$tc['is_default'] ? ' selected' : '' ?>><?= htmlspecialchars($tc['name']) ?> (<?= rtrim(rtrim(number_format((float)$tc['rate'], 2), '0'), '.') ?>%)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label class="form-label-custom">Description</label>
                        <textarea name="description" id="item_modal_desc" rows="2" class="form-control form-control-modern" placeholder="Item description..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light py-2 justify-content-between">
                    <button type="button" class="btn btn-sm btn-outline-secondary font-weight-bold" data-dismiss="modal">Cancel</button>
                    <div>
                        <button type="submit" class="btn btn-primary bg-gradient-primary font-weight-bold px-4 shadow-sm">Save</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL 3: MANAGE / EDIT ITEM LIST MODAL -->
<div class="modal fade" id="modal_manage_items" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content border-0 shadow-lg rounded-lg">
            <div class="modal-header border-bottom py-3 bg-light">
                <h5 class="modal-title font-weight-bold text-navy m-0"><i class="fas fa-boxes text-primary mr-2"></i> Manage / Edit Item List</h5>
                <button type="button" class="close text-muted" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-3" style="max-height: 450px; overflow-y: auto;">
                <table class="table table-hover table-striped table-bordered table-sm" id="manage_items_table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Item Name</th>
                            <th class="text-right">Sale Price</th>
                            <th>Description</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody id="manage_items_tbody">
                        <?php foreach($products as $pid => $pr): ?>
                        <tr id="item_row_<?php echo $pid ?>">
                            <td><b><?php echo htmlspecialchars($pr['product_code']) ?></b></td>
                            <td class="font-weight-bold text-navy"><?php echo htmlspecialchars($pr['name']) ?></td>
                            <td class="text-right text-success font-weight-bold">$<?php echo number_format($pr['selling_price'], 2) ?></td>
                            <td><small class="text-muted"><?php echo htmlspecialchars($pr['description'] ?: 'N/A') ?></small></td>
                            <td class="text-center">
                                <button type="button" class="btn btn-xs btn-primary edit_item_btn" data-id="<?php echo $pid ?>" data-code="<?php echo htmlspecialchars($pr['product_code']) ?>" data-name="<?php echo htmlspecialchars($pr['name']) ?>" data-price="<?php echo $pr['selling_price'] ?>" data-desc="<?php echo htmlspecialchars($pr['description']) ?>">
                                    <i class="fas fa-edit"></i> Edit
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="modal-footer border-top bg-light py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
    $(function(){
        var base = <?php echo json_encode($fx_base) ?>;
        function sync_fx(){
            var c = $('#currency').val();
            var foreign = c && c !== base;
            $('#fx_rate_box').toggle(!!foreign);
            $('.fx-cur-name').text(c);
            if($('#currency').data('locked')){ $('#currency, #fx_rate').css('pointer-events','none').attr('tabindex','-1'); }
        }
        $('#currency').on('change', sync_fx);
        sync_fx();
    });
    function calculate_invoice_totals(){
        var subtotal = 0;
        var total_tax = 0;
        var tax_mode = $('#tax_type').val() || 'exclusive';

        $('#items-table tbody tr.item-row').each(function(){
            var qty = parseFloat($(this).find('.qty').val()) || 0;
            var price = parseFloat($(this).find('.price').val()) || 0;
            var disc_pct = parseFloat($(this).find('.disc_pct').val()) || 0;
            var tax_rate = (tax_mode === 'none') ? 0 : (parseFloat($(this).find('.tax_rate').val()) || 0);

            var line_raw = qty * price;
            var line_disc = line_raw * (disc_pct / 100);
            var line_sub = line_raw - line_disc;

            var line_tax = 0;
            if(tax_mode === 'exclusive'){
                line_tax = line_sub * (tax_rate / 100);
            } else if(tax_mode === 'inclusive'){
                line_tax = line_sub - (line_sub / (1 + (tax_rate / 100)));
            }

            var line_total = (tax_mode === 'exclusive') ? (line_sub + line_tax) : line_sub;

            $(this).find('.amount').val(line_total.toFixed(2));

            subtotal += line_sub;
            total_tax += line_tax;
        });

        var discount = parseFloat($('#discount').val()) || 0;
        var grand_total = (subtotal + (tax_mode === 'exclusive' ? total_tax : 0)) - discount;

        $('#subtotal').val(subtotal.toFixed(2));
        $('#tax_amount').val(total_tax.toFixed(2));
        $('#total').val(grand_total.toFixed(2));
    }

    $(document).ready(function(){
        $('.select2').select2({
            placeholder: "Please select customer...",
            width: '100%'
        });

        // One combobox per line: search the product list, or type a name to
        // bill a custom item. A typed name posts a non-numeric product_id,
        // which save_invoice already stores as a custom line (product_id NULL).
        // The item_name input stays in the form, hidden and kept in sync.
        function init_item_select(){
            $('.product-select').each(function(){
                var sel = $(this), tr = sel.closest('tr');
                if(sel.hasClass('select2-hidden-accessible')) return;
                var name = tr.find('.item-name').val();
                if(name && !sel.val()){
                    // A saved custom line has a name but no product: show the name.
                    sel.append(new Option(name, 'custom:' + name, true, true));
                }
                tr.find('.item-name').addClass('d-none').prop('required', false);
                sel.select2({
                    width: '100%',
                    tags: true,
                    placeholder: 'Search items, or type a custom item...',
                    createTag: function(p){
                        var t = $.trim(p.term);
                        return t ? { id: 'custom:' + t, text: t, nv_custom: true } : null;
                    },
                    templateResult: function(d){
                        if(d.nv_custom){
                            return $('<span>').append($('<i class="fas fa-plus-circle mr-1 text-primary">'))
                                .append(document.createTextNode('Add "' + d.text + '" as a custom item'));
                        }
                        return d.text;
                    }
                });
            });
        }
        init_item_select();

        // Toggle Product Selection
        var active_row_for_new_item = null;

        $(document).on('change', '.product-select', function(){
            var opt = $(this).find('option:selected');
            var tr = $(this).closest('tr');
            if(opt.val() === "__new_item__"){
                active_row_for_new_item = tr;
                $('#form_quick_product')[0].reset();
                $('#item_modal_id').val('');
                $('#item_modal_code').val('ITEM-' + Math.floor(100 + Math.random() * 900));
                $('#modal_quick_product').modal('show');
            } else if(opt.val() !== ""){
                tr.find('.item-name').val(opt.text().trim());
                if(opt.data('price')) tr.find('.price').val(opt.data('price'));
                if(opt.data('desc')) tr.find('input[name="item_desc[]"]').val(opt.data('desc'));
                calculate_invoice_totals();
            }
        });

        // Customer terms: due date follows the customer's payment terms (until the user sets one), and the credit limit is shown.
        function apply_customer_terms(fromCustomer){
            var opt = $('#party_id option:selected'), terms = opt.data('terms'), limit = opt.data('limit');
            $('#credit_hint').text(limit !== undefined && limit !== '' ? 'Credit limit: ' + parseFloat(limit).toFixed(2) : '');
            $('#credit_override_box').toggleClass('d-none', limit === undefined || limit === '');
            if(terms !== undefined && terms !== '' && $('#invoice_date').val() && (fromCustomer || !$('#due_date').data('manual'))){
                if(!$('#due_date').data('manual')){
                    var d = new Date($('#invoice_date').val() + 'T00:00:00');
                    d.setDate(d.getDate() + parseInt(terms, 10));
                    $('#due_date').val(d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2));
                }
            }
        }
        $('#due_date').on('input', function(){ $(this).data('manual', true); });
        $('#party_id').on('change', function(){ apply_customer_terms(true); });
        $('#invoice_date').on('change', function(){ apply_customer_terms(false); });
        $('#credit_hint').text($('#party_id option:selected').data('limit') ? 'Credit limit: ' + parseFloat($('#party_id option:selected').data('limit')).toFixed(2) : '');
        $('#credit_override_box').toggleClass('d-none', !$('#party_id option:selected').data('limit'));

        // Customer price lists: fill each product line with the price the customer's list gives for that quantity.
        // A price the user has typed is left alone; a line the list no longer prices goes back to the normal price.
        function apply_list_prices(){
            var party = $('#party_id').val();
            if(!party) return;
            var lines = {}, rows = {};
            $('#items-table tbody tr.item-row').each(function(i){
                var pid = $(this).find('.product-select').val();
                if(pid && /^\d+$/.test(pid) && !$(this).find('.price').data('manual')){
                    lines[i] = { product_id: pid, qty: parseFloat($(this).find('.qty').val()) || 1 };
                    rows[i] = $(this);
                }
            });
            if($.isEmptyObject(lines)) return;
            $.post(_base_url_ + 'classes/Master.php?f=lookup_prices', { party_id: party, lines: lines }, function(r){
                if(!r || r.status !== 'success') return;
                $.each(r.prices, function(i, price){
                    var tr = rows[i], inp = tr.find('.price');
                    if(price !== null){
                        inp.val(parseFloat(price).toFixed(2)).data('listed', true);
                    } else if(inp.data('listed')){
                        var d = tr.find('.product-select option:selected').data('price');
                        if(d !== undefined) inp.val(d);
                        inp.data('listed', false);
                    }
                });
                calculate_invoice_totals();
            }, 'json');
        }
        $(document).on('input', '#items-table .price', function(){ $(this).data('manual', true); });
        $(document).on('change', '.product-select', function(){ $(this).closest('tr').find('.price').data('manual', false); setTimeout(apply_list_prices, 0); });
        $(document).on('change', '#items-table .qty', apply_list_prices);
        $('#party_id').on('change', function(){ $('#items-table .price').data('manual', false); apply_list_prices(); });

        $('#btn_open_product_modal').click(function(){
            active_row_for_new_item = $('#items-table tbody tr.item-row').last();
            $('#form_quick_product')[0].reset();
            $('#item_modal_id').val('');
            $('#item_modal_code').val('ITEM-' + Math.floor(100 + Math.random() * 900));
            $('#modal_quick_product').modal('show');
        });

        $('#btn_open_manage_items').click(function(){
            $('#modal_manage_items').modal('show');
        });

        $(document).on('click', '.edit_item_btn', function(){
            var id = $(this).data('id');
            var code = $(this).data('code');
            var name = $(this).data('name');
            var price = $(this).data('price');
            var desc = $(this).data('desc');

            $('#item_modal_id').val(id);
            $('#item_modal_code').val(code);
            $('#item_modal_name').val(name);
            $('#item_modal_price').val(price);
            $('#item_modal_desc').val(desc);

            $('#modal_manage_items').modal('hide');
            $('#modal_quick_product').modal('show');
        });

        // Add Row Button
        $('#add_item_row').click(function(){
            // A new row offers exactly what the first row offers now: "+ Create new item...", and items created since the page loaded.
            var first_select_options = $('.product-select').first().find('option').not('[value^="custom:"]').clone().removeAttr('selected');
            var row = `<tr class="item-row">
                <td>
                    <select name="product_id[]" class="form-control form-control-modern product-select mb-1"></select>
                    <input type="text" name="item_name[]" class="form-control form-control-modern item-name" placeholder="Item / Service Name" required>
                </td>
                <td><input type="text" name="item_desc[]" class="form-control form-control-modern" placeholder="Optional description"></td>
                <td><input type="number" step="any" name="item_qty[]" class="form-control form-control-modern text-center calc-item qty" value="1" required></td>
                <td><input type="number" step="any" name="item_price[]" class="form-control form-control-modern text-right calc-item price" value="0.00" required></td>
                <td><input type="number" step="any" name="item_discount_pct[]" class="form-control form-control-modern text-center calc-item disc_pct" value="0.00"></td>
                <td><input type="number" step="any" name="item_tax_rate[]" class="form-control form-control-modern text-center calc-item tax_rate" value="<?= $default_tax_rate ?>"></td>
                <td><input type="number" step="any" name="item_amount[]" class="form-control form-control-modern text-right amount bg-light font-weight-bold" value="0.00" readonly></td>
                <td class="text-center align-middle"><button type="button" class="btn btn-xs btn-outline-danger remove_row"><i class="fas fa-trash"></i></button></td>
            </tr>`;
            var $row = $(row);
            $row.find('.product-select').empty().append(first_select_options).val('');
            $('#items-table tbody').append($row);
            init_item_select();
        });

        // Remove Row
        $(document).on('click', '.remove_row', function(){
            if($('#items-table tbody tr.item-row').length > 1){
                $(this).closest('tr').remove();
                calculate_invoice_totals();
            } else {
                alert_toast("Invoice must contain at least one line item.", 'warning');
            }
        });

        // Calculate Totals on Change
        $(document).on('input change', '.calc-item, .calc-totals, #tax_type', function(){
            calculate_invoice_totals();
        });

        calculate_invoice_totals();

        // Modal Triggers
        $('#btn_open_customer_modal').click(function(){
            $('#modal_quick_customer').modal('show');
        });
        $('#btn_open_product_modal').click(function(){
            $('#modal_quick_product').modal('show');
        });

        // Quick Customer AJAX
        $('#form_quick_customer').submit(function(e){
            e.preventDefault();
            start_loader();
            $.ajax({
                url: _base_url_ + "classes/Master.php?f=save_party",
                method: "POST",
                data: $(this).serialize(),
                dataType: "json",
                error: err => {
                    console.log(err);
                    alert_toast("An error occurred.", 'error');
                    end_loader();
                },
                success: function(resp){
                    end_loader();
                    if(resp.status == 'success'){
                        alert_toast("Customer added successfully.", 'success');
                        $('#modal_quick_customer').modal('hide');
                        setTimeout(function(){ location.reload(); }, 1000);
                    } else {
                        alert_toast(resp.msg || "Failed to save customer.", 'error');
                    }
                }
            });
        });

        // Quick Product AJAX
        $('#form_quick_product').submit(function(e){
            e.preventDefault();
            start_loader();
            $.ajax({
                url: _base_url_ + "classes/Master.php?f=save_product",
                method: "POST",
                data: $(this).serialize(),
                dataType: "json",
                error: err => {
                    console.log(err);
                    alert_toast("An error occurred.", 'error');
                    end_loader();
                },
                success: function(resp){
                    end_loader();
                    if(resp.status == 'success'){
                        alert_toast(resp.msg || "Item saved successfully.", 'success');
                        $('#modal_quick_product').modal('hide');

                        var new_id = resp.id || '';
                        var new_name = $('#item_modal_name').val();
                        var new_price = parseFloat($('#item_modal_price').val() || 0).toFixed(2);
                        var new_desc = $('#item_modal_desc').val();
                        var new_code = $('#item_modal_code').val();

                        if (new_id) {
                            // Update or append to option in all selects
                            $('.product-select').each(function(){
                                var sel = $(this);
                                if (sel.find('option[value="' + new_id + '"]').length > 0) {
                                    var opt = sel.find('option[value="' + new_id + '"]');
                                    opt.text(new_name).attr('data-price', new_price).attr('data-desc', new_desc);
                                } else {
                                    sel.append('<option value="' + new_id + '" data-price="' + new_price + '" data-desc="' + new_desc + '" data-code="' + new_code + '">' + new_name + '</option>');
                                }
                            });

                            if (active_row_for_new_item) {
                                var sel = active_row_for_new_item.find('.product-select');
                                sel.val(new_id).trigger('change.select2');
                                active_row_for_new_item.find('.item-name').val(new_name);
                                active_row_for_new_item.find('.price').val(new_price);
                                active_row_for_new_item.find('input[name="item_desc[]"]').val(new_desc);
                                calculate_invoice_totals();
                            }
                        }
                    } else {
                        alert_toast(resp.msg || "Failed to save product.", 'error');
                    }
                }
            });
        });

        // Save as draft, or post (after a confirmation). The form is submitted with the chosen status.
        var nvPosting = false;
        $('#btn_save_draft').on('click', function(){
            $('#inv_status').val('draft');
            nvPosting = false;
            $('#invoice-form').trigger('submit');
        });
        $('#btn_post_invoice').on('click', function(){
            nvConfirm("Post this invoice? It is recorded in the ledger (accounts receivable and revenue), stock is taken for any stock items, and the customer owes the amount. After posting it can no longer go back to a draft; it can only be cancelled.", function(){
                $('#inv_status').val('unpaid');
                nvPosting = true;
                $('#invoice-form').trigger('submit');
            });
        });

        // Submit Invoice Form
        $('#invoice-form').submit(function(e){
            e.preventDefault();
            if(!$('#inv_status').val() && $('#btn_post_invoice').length){
                return; // new invoices and drafts are saved with one of the two buttons
            }
            var missing = false;
            $('#items-table tbody tr.item-row').each(function(){
                if(!$.trim($(this).find('.item-name').val())){ missing = true; }
            });
            if(missing){
                alert_toast("Choose an item, or type a name, on every line.", 'warning');
                return;
            }
            start_loader();
            $.ajax({
                url: _base_url_ + "classes/Master.php?f=save_invoice",
                data: new FormData($(this)[0]),
                cache: false,
                contentType: false,
                processData: false,
                method: 'POST',
                type: 'POST',
                dataType: 'json',
                error: err => {
                    console.log(err);
                    alert_toast("An error occurred while saving invoice.", 'error');
                    end_loader();
                },
                success: function(resp){
                    if(typeof resp == 'object' && resp.status == 'success'){
                        alert_toast($('#inv_status').val() === 'draft' ? "Draft saved. It is not in the ledger until you post it." : (nvPosting ? "Invoice posted." : "Invoice saved successfully."), 'success');
                        setTimeout(function(){
                            location.href = './?page=invoices';
                        }, 1000);
                    } else {
                        alert_toast(resp.msg || "Failed to save invoice.", 'error');
                        end_loader();
                    }
                }
            });
        });
    });
</script>
