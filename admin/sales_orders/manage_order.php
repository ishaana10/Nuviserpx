<?php
require_once(__DIR__ . '/../../config.php');

$tenant_id = $_settings->active_tenant_id();

$page_type = isset($_GET['type']) && is_string($_GET['type']) ? strtolower(trim($_GET['type'])) : '';

if(isset($_GET['id']) && is_numeric($_GET['id']) && $_GET['id'] > 0){
    $so_id_clean = intval($_GET['id']);
    $qry = $conn->query("SELECT * from `sales_order_list` where id = '{$so_id_clean}' and tenant_id = '{$tenant_id}' ");
    if($qry->num_rows > 0){
        foreach($qry->fetch_assoc() as $k => $v){
            $$k=$v;
        }
    }
}

// Determine default doc type and prefix if not editing existing
if (!isset($type) || empty($type)) {
    if ($page_type === 'po' || $page_type === 'purchase_order') {
        $type = 'purchase_order';
    } elseif ($page_type === 'quote') {
        $type = 'quote';
    } else {
        $type = 'proforma';
    }
}

$is_po = ($page_type === 'po' || $page_type === 'purchase_order' || (isset($type) && ($type === 'po' || $type === 'purchase_order')));

if (!isset($order_no)) {
    $order_no = '';   // numbered automatically when saved
}

// Preload active product catalog for fast product select
$products_qry = $conn->query("SELECT * FROM `product_list` WHERE tenant_id = '{$tenant_id}' AND delete_flag = 0 AND status = 1 AND is_sold = 1 ORDER BY name ASC");
$products_data = [];
while($p = $products_qry->fetch_assoc()){
    $products_data[$p['id']] = $p;
}
?>

<style>
    @media (max-width: 767.98px) {
        .card-body { padding: 0.75rem !important; }
        .table-responsive { border: 0; }
        .btn-mobile-block { width: 100%; margin-bottom: 0.5rem; }
    }
</style>

<div class="card card-outline card-primary shadow-sm">
	<div class="card-header py-2">
		<h3 class="card-title font-weight-bold text-primary m-0">
			<i class="fas <?= $is_po ? 'fa-shopping-bag text-secondary' : 'fa-mobile-alt text-primary' ?>"></i>
			<?= $is_po ? 'Purchase Order Creator' : 'On-The-Go Order, Quote & Proforma Creator' ?>
		</h3>
	</div>
	<div class="card-body">
		<form action="" id="sales-order-form">
			<input type="hidden" name="id" value="<?php echo isset($id) ? $id : '' ?>">

			<div class="row">
				<div class="col-md-4 col-12 form-group">
					<label for="party_id" class="control-label"><?= $is_po ? 'Supplier / Vendor / Party' : 'Customer / Party' ?></label>
					<select name="party_id" id="party_id" class="form-control form-control-sm rounded-0 select2" required>
						<option value="" disabled <?php echo !isset($party_id) ? 'selected' : '' ?>></option>
						<?php
						$parties = $conn->query("SELECT * FROM `party_list` WHERE tenant_id = '{$tenant_id}' AND delete_flag = 0 ORDER BY name ASC");
						while($p = $parties->fetch_assoc()):
						?>
						<option value="<?php echo $p['id'] ?>" <?php echo isset($party_id) && $party_id == $p['id'] ? 'selected' : '' ?>>
							<?php echo $p['party_code'] . ' - ' . $p['name'] ?>
						</option>
						<?php endwhile; ?>
					</select>
				</div>
				<div class="col-md-3 col-6 form-group">
					<label for="order_no" class="control-label"><?= $is_po ? 'Purchase Order No' : 'Order / Quote / Proforma No' ?></label>
					<input type="text" name="order_no" id="order_no" class="form-control form-control-sm rounded-0" value="<?php echo htmlspecialchars($order_no); ?>" placeholder="Automatic"/>
				</div>
				<div class="col-md-3 col-6 form-group">
					<label for="order_date" class="control-label">Order Date</label>
					<input type="date" name="order_date" id="order_date" class="form-control form-control-sm rounded-0" value="<?php echo isset($order_date) ? $order_date : date('Y-m-d'); ?>" required/>
				</div>
				<?php if (!$is_po): ?>
				<div class="col-md-2 col-6 form-group">
					<label for="valid_until" class="control-label">Valid until <small class="text-muted">(quotes)</small></label>
					<input type="date" name="valid_until" id="valid_until" class="form-control form-control-sm rounded-0" value="<?php echo !empty($valid_until) ? htmlspecialchars($valid_until) : ''; ?>"/>
				</div>
				<?php endif; ?>
				<div class="col-md-2 col-12 form-group">
					<label for="type" class="control-label">Order Type</label>
					<select name="type" id="type" class="form-control form-control-sm rounded-0" required>
						<?php if ($is_po): ?>
							<option value="purchase_order" <?php echo $type === 'purchase_order' || $type === 'po' ? 'selected' : '' ?>>Purchase Order</option>
						<?php else: ?>
							<option value="proforma" <?php echo $type === 'proforma' ? 'selected' : '' ?>>Proforma Invoice</option>
							<option value="quote" <?php echo $type === 'quote' ? 'selected' : '' ?>>Sales Quote</option>
							<option value="sales_order" <?php echo $type === 'sales_order' ? 'selected' : '' ?>>Sales Order</option>
						<?php endif; ?>
					</select>
				</div>
			</div>

			<?php if (!$is_po): ?>
			<div class="row">
				<div class="col-md-4 col-12 form-group">
					<label for="warehouse_id" class="control-label">Fulfil Stock From</label>
					<select name="warehouse_id" id="warehouse_id" class="form-control form-control-sm rounded-0">
						<option value="0" <?php echo (!isset($warehouse_id) || (int)$warehouse_id === 0) ? 'selected' : '' ?>>Main / Unassigned</option>
						<?php
						$wh_q = @$conn->query("SELECT id, name FROM `warehouses` WHERE tenant_id = '{$tenant_id}' AND status = 1 ORDER BY name ASC");
						if ($wh_q): while ($w = $wh_q->fetch_assoc()):
						?>
						<option value="<?php echo (int)$w['id'] ?>" <?php echo isset($warehouse_id) && (int)$warehouse_id === (int)$w['id'] ? 'selected' : '' ?>><?php echo htmlspecialchars($w['name']) ?></option>
						<?php endwhile; endif; ?>
					</select>
					<small class="text-muted">Stock is drawn from this warehouse when the sale is confirmed.</small>
				</div>
			</div>
			<?php endif; ?>

			<hr class="my-2">
			<div class="d-flex justify-content-between align-items-center mb-2">
				<h6 class="font-weight-bold text-navy m-0"><i class="fas fa-boxes"></i> Select Products / Items</h6>
				<div>
					<button type="button" class="btn btn-xs btn-outline-primary font-weight-bold mr-1" id="btn_open_manage_items">
						<i class="fas fa-edit mr-1"></i> Option to Edit Item List
					</button>
					<button type="button" class="btn btn-xs btn-success" id="add_item_row"><i class="fas fa-plus"></i> Add Item Line</button>
				</div>
			</div>

			<div class="table-responsive mb-3">
				<table class="table table-bordered table-sm m-0" id="items-table">
					<thead class="bg-light">
						<tr>
							<th width="30%">Product / Item</th>
							<th width="10%">Qty</th>
							<th width="15%">Price<?php echo $_settings->currency_tag() ?></th>
							<th width="10%">Tax (%)</th>
							<th width="15%" class="text-right">Amount</th>
							<th width="5%" class="text-center">Action</th>
						</tr>
					</thead>
					<tbody>
						<?php
						if(isset($id)):
							$items = $conn->query("SELECT * FROM `sales_order_items` WHERE sales_order_id = '{$id}' ORDER BY id ASC");
							while($item = $items->fetch_assoc()):
						?>
						<tr>
							<td>
								<select name="product_id[]" class="form-control form-control-sm rounded-0 product-select select2-item">
									<option value="">Custom Item</option>
									<option value="__new_item__" class="font-weight-bold text-primary">+ Create new item...</option>
									<?php foreach($products_data as $pid => $prod): ?>
									<option value="<?= $pid ?>"
										data-price="<?= $is_po ? ($prod['buying_price'] ?? $prod['selling_price']) : $prod['selling_price'] ?>"
										data-name="<?= htmlspecialchars($prod['name']) ?>"
										data-stock="<?= $prod['stock_quantity'] ?>"
										data-desc="<?= htmlspecialchars($prod['description'] ?? '') ?>"
										<?= $item['product_id'] == $pid ? 'selected' : '' ?>>
										<?= $prod['product_code'] ?> - <?= $prod['name'] ?> (Stock: <?= $prod['stock_quantity'] ?>)
									</option>
									<?php endforeach; ?>
								</select>
								<input type="text" name="item_name[]" class="form-control form-control-sm rounded-0 mt-1 item-name" value="<?= htmlspecialchars($item['item_name']) ?>" placeholder="Item Name" required>
								<input type="hidden" name="item_desc[]" class="item-desc" value="<?= htmlspecialchars($item['description'] ?? '') ?>">
							</td>
							<td><input type="number" step="any" name="item_qty[]" class="form-control form-control-sm rounded-0 text-center calc-item qty" value="<?= $item['qty'] ?>" required></td>
							<td><input type="number" step="any" name="item_price[]" class="form-control form-control-sm rounded-0 text-right calc-item price" value="<?= $item['unit_price'] ?>" required></td>
							<td><input type="number" step="any" name="item_tax_rate[]" class="form-control form-control-sm rounded-0 text-center calc-item tax_rate" value="<?= $item['tax_rate'] ?>"></td>
							<td><input type="number" step="any" name="item_amount[]" class="form-control form-control-sm rounded-0 text-right amount bg-light" value="<?= $item['amount'] ?>" readonly></td>
							<td class="text-center align-middle"><button type="button" class="btn btn-xs btn-danger remove_row"><i class="fas fa-trash"></i></button></td>
						</tr>
						<?php
							endwhile;
						else:
						?>
						<tr>
							<td>
								<select name="product_id[]" class="form-control form-control-sm rounded-0 product-select select2-item">
									<option value="">Select from Catalog or Custom</option>
									<option value="__new_item__" class="font-weight-bold text-primary">+ Create new item...</option>
									<?php foreach($products_data as $pid => $prod): ?>
									<option value="<?= $pid ?>"
										data-price="<?= $is_po ? ($prod['buying_price'] ?? $prod['selling_price']) : $prod['selling_price'] ?>"
										data-name="<?= htmlspecialchars($prod['name']) ?>"
										data-stock="<?= $prod['stock_quantity'] ?>"
										data-desc="<?= htmlspecialchars($prod['description'] ?? '') ?>">
										<?= $prod['product_code'] ?> - <?= $prod['name'] ?> (Stock: <?= $prod['stock_quantity'] ?>)
									</option>
									<?php endforeach; ?>
								</select>
								<input type="text" name="item_name[]" class="form-control form-control-sm rounded-0 mt-1 item-name" placeholder="Item Name" required>
								<input type="hidden" name="item_desc[]" class="item-desc" value="">
							</td>
							<td><input type="number" step="any" name="item_qty[]" class="form-control form-control-sm rounded-0 text-center calc-item qty" value="1" required></td>
							<td><input type="number" step="any" name="item_price[]" class="form-control form-control-sm rounded-0 text-right calc-item price" value="0.00" required></td>
							<td><input type="number" step="any" name="item_tax_rate[]" class="form-control form-control-sm rounded-0 text-center calc-item tax_rate" value="15.00"></td>
							<td><input type="number" step="any" name="item_amount[]" class="form-control form-control-sm rounded-0 text-right amount bg-light" value="0.00" readonly></td>
							<td class="text-center align-middle"><button type="button" class="btn btn-xs btn-danger remove_row"><i class="fas fa-trash"></i></button></td>
						</tr>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<div class="row">
				<div class="col-md-6 col-12 form-group">
					<label for="notes" class="control-label">Order Notes / Terms</label>
					<textarea name="notes" id="notes" rows="3" class="form-control form-control-sm rounded-0" placeholder="Special delivery instructions or order terms..."><?php echo isset($notes) ? $notes : ''; ?></textarea>
				</div>
				<div class="col-md-6 col-12">
					<div class="card bg-light border p-3">
						<div class="d-flex justify-content-between mb-2">
							<span class="font-weight-bold">Subtotal:</span>
							<input type="number" step="any" name="subtotal" id="subtotal" class="form-control form-control-sm text-right bg-white rounded-0 border-0 font-weight-bold" style="width: 140px;" value="<?php echo isset($subtotal) ? $subtotal : '0.00'; ?>" readonly>
						</div>
						<div class="d-flex justify-content-between mb-2">
							<span class="font-weight-bold">Tax / VAT Amount:</span>
							<input type="number" step="any" name="tax_amount" id="tax_amount" class="form-control form-control-sm text-right bg-white rounded-0 border-0 font-weight-bold" style="width: 140px;" value="<?php echo isset($tax_amount) ? $tax_amount : '0.00'; ?>" readonly>
						</div>
						<div class="d-flex justify-content-between mb-2 align-items-center">
							<span class="font-weight-bold">Discount:</span>
							<input type="number" step="any" name="discount" id="discount" class="form-control form-control-sm text-right rounded-0 calc-totals" style="width: 140px;" value="<?php echo isset($discount) ? $discount : '0.00'; ?>">
						</div>
						<hr class="my-2">
						<div class="d-flex justify-content-between align-items-center">
							<h5 class="font-weight-bold text-navy m-0">Total Amount<?php echo $_settings->currency_tag() ?>:</h5>
							<input type="number" step="any" name="total" id="total" class="form-control form-control-lg text-right bg-white rounded-0 border-0 font-weight-bold text-primary" style="width: 160px; font-size: 1.4rem;" value="<?php echo isset($total) ? $total : '0.00'; ?>" readonly>
						</div>
					</div>
				</div>
			</div>

			<div class="card-footer text-right bg-transparent border-top mt-3 px-0">
				<input type="hidden" name="status" id="order_status" value="<?php echo isset($status) ? $status : ($is_po ? 'purchase_order' : 'proforma'); ?>">
				<?php if ($is_po): ?>
					<button class="btn btn-primary btn-flat btn-mobile-block" type="submit" onclick="$('#order_status').val('purchase_order')"><i class="fas fa-save"></i> Save Purchase Order</button>
				<?php else: ?>
					<button class="btn btn-info btn-flat btn-mobile-block" type="submit" onclick="$('#order_status').val('proforma')"><i class="fas fa-file-invoice"></i> Save Proforma / Quote</button>
					<button class="btn btn-success btn-flat btn-mobile-block" type="submit" onclick="$('#order_status').val('confirmed')"><i class="fas fa-check-circle"></i> Confirm Sale & Auto Adjust Stock</button>
				<?php endif; ?>
				<a href="./?page=sales_orders" class="btn btn-default btn-flat btn-mobile-block"><i class="fas fa-arrow-left"></i> Cancel</a>
			</div>
		</form>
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
                            <label class="control-label font-weight-bold text-xs">Code <span class="text-muted">(required)</span></label>
                            <input type="text" name="product_code" id="item_modal_code" class="form-control form-control-sm rounded-0" value="ITEM-<?php echo rand(100,999) ?>" required>
                        </div>
                        <div class="col-md-7 form-group">
                            <label class="control-label font-weight-bold text-xs">Name</label>
                            <input type="text" name="name" id="item_modal_name" class="form-control form-control-sm rounded-0" placeholder="e.g. Consulting Fee / Product A" required>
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
                            <div class="col-md-6 form-group">
                                <label class="control-label font-weight-bold text-xs">Sale price<?php echo $_settings->currency_tag() ?></label>
                                <input type="number" step="any" name="selling_price" id="item_modal_price" class="form-control form-control-sm rounded-0" value="0.00" required>
                            </div>
                            <div class="col-md-6 form-group">
                                <label class="control-label font-weight-bold text-xs">Tax rate</label>
                                <select name="tax_rate_value" id="item_modal_tax" class="form-control form-control-sm rounded-0">
                                    <option value="15.00" selected>15% VAT on Income</option>
                                    <option value="0.00">0% VAT Exempt</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label class="control-label font-weight-bold text-xs">Description</label>
                        <textarea name="description" id="item_modal_desc" rows="2" class="form-control form-control-sm rounded-0" placeholder="Item description..."></textarea>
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
                        <?php foreach($products_data as $pid => $pr): ?>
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
	function calculate_order_totals(){
		var subtotal = 0;
		var total_tax = 0;

		$('#items-table tbody tr').each(function(){
			var qty = parseFloat($(this).find('.qty').val()) || 0;
			var price = parseFloat($(this).find('.price').val()) || 0;
			var tax_rate = parseFloat($(this).find('.tax_rate').val()) || 0;

			var line_sub = qty * price;
			var line_tax = line_sub * (tax_rate / 100);
			var line_total = line_sub + line_tax;

			$(this).find('.amount').val(line_total.toFixed(2));

			subtotal += line_sub;
			total_tax += line_tax;
		});

		var discount = parseFloat($('#discount').val()) || 0;
		var grand_total = (subtotal + total_tax) - discount;

		$('#subtotal').val(subtotal.toFixed(2));
		$('#tax_amount').val(total_tax.toFixed(2));
		$('#total').val(grand_total.toFixed(2));
	}

	$(document).ready(function(){
		$('.select2').select2({ placeholder:"Select party", width:'100%' });

		// One combobox per line: search the catalog, or type a name for a
		// custom item (posts a non-numeric product_id, stored with NULL
		// product). The item_name input stays in the form, hidden and synced.
		function init_item_select(){
			$('.product-select').each(function(){
				var sel = $(this), tr = sel.closest('tr');
				if(sel.hasClass('select2-hidden-accessible')) return;
				var name = tr.find('.item-name').val();
				if(name && !sel.val()){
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

		var active_row_for_new_item = null;

		$(document).on('change', '.product-select', function(){
			var option = $(this).find(':selected');
			var row = $(this).closest('tr');

			if(option.val() === "__new_item__"){
				active_row_for_new_item = row;
				$('#form_quick_product')[0].reset();
				$('#item_modal_id').val('');
				$('#item_modal_code').val('ITEM-' + Math.floor(100 + Math.random() * 900));
				$('#modal_quick_product').modal('show');
			} else if(String(option.val()).indexOf('custom:') === 0){
				// A typed custom item: the name is the tag text itself.
				row.find('.item-name').val(option.text().trim());
			} else {
				var price = option.attr('data-price');
				var name = option.attr('data-name');
				var desc = option.attr('data-desc');

				if(price){
					row.find('.price').val(parseFloat(price).toFixed(2));
				}
				if(name){
					row.find('.item-name').val(name);
				}
				if(desc){
					row.find('.item-desc').val(desc);
				}
				calculate_order_totals();
			}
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

						if (new_id) {
							$('.product-select').each(function(){
								var sel = $(this);
								if (sel.find('option[value="' + new_id + '"]').length > 0) {
									var opt = sel.find('option[value="' + new_id + '"]');
									opt.text(new_name).attr('data-price', new_price).attr('data-name', new_name).attr('data-desc', new_desc);
								} else {
									sel.append('<option value="' + new_id + '" data-price="' + new_price + '" data-name="' + new_name + '" data-desc="' + new_desc + '">' + new_name + '</option>');
								}
							});

							if (active_row_for_new_item) {
								var sel = active_row_for_new_item.find('.product-select');
								sel.val(new_id).trigger('change.select2');
								active_row_for_new_item.find('.item-name').val(new_name);
								active_row_for_new_item.find('.price').val(new_price);
								active_row_for_new_item.find('.item-desc').val(new_desc);
								calculate_order_totals();
							}
						}
					} else {
						alert_toast(resp.msg || "Failed to save product.", 'error');
					}
				}
			});
		});

		$('#add_item_row').click(function(){
			var first_select_options = $('.product-select').first().find('option').not('[value^="custom:"]').clone().removeAttr('selected');
			var row = `<tr>
				<td>
					<select name="product_id[]" class="form-control form-control-sm rounded-0 product-select"></select>
					<input type="text" name="item_name[]" class="form-control form-control-sm rounded-0 mt-1 item-name" placeholder="Item Name" required>
					<input type="hidden" name="item_desc[]" class="item-desc" value="">
				</td>
				<td><input type="number" step="any" name="item_qty[]" class="form-control form-control-sm rounded-0 text-center calc-item qty" value="1" required></td>
				<td><input type="number" step="any" name="item_price[]" class="form-control form-control-sm rounded-0 text-right calc-item price" value="0.00" required></td>
				<td><input type="number" step="any" name="item_tax_rate[]" class="form-control form-control-sm rounded-0 text-center calc-item tax_rate" value="15.00"></td>
				<td><input type="number" step="any" name="item_amount[]" class="form-control form-control-sm rounded-0 text-right amount bg-light" value="0.00" readonly></td>
				<td class="text-center align-middle"><button type="button" class="btn btn-xs btn-danger remove_row"><i class="fas fa-trash"></i></button></td>
			</tr>`;
			var tr = $(row);
			tr.find('.product-select').empty().append(first_select_options).val('');
			$('#items-table tbody').append(tr);
			init_item_select();
		});

		$(document).on('click', '.remove_row', function(){
			if($('#items-table tbody tr').length > 1){
				$(this).closest('tr').remove();
				calculate_order_totals();
			} else {
				alert_toast("Order must contain at least one product.", 'warning');
			}
		});

		$(document).on('input change', '.calc-item, .calc-totals', function(){
			calculate_order_totals();
		});

		calculate_order_totals();

		$('#sales-order-form').submit(function(e){
			e.preventDefault();
            var _this = $(this)
			$('.err-msg').remove();
			start_loader();
			$.ajax({
				url:_base_url_+"classes/Master.php?f=save_sales_order",
				data: new FormData($(this)[0]),
                cache: false,
                contentType: false,
                processData: false,
                method: 'POST',
                type: 'POST',
                dataType: 'json',
				error:err=>{
					console.log(err)
					alert_toast("An error occurred",'error');
					end_loader();
				},
				success:function(resp){
					if(typeof resp =='object' && resp.status == 'success'){
						location.href = './?page=sales_orders';
					}else if(resp.status == 'failed' && !!resp.msg){
                        var el = $('<div>')
                            el.addClass("alert alert-danger err-msg").text(resp.msg)
                            _this.prepend(el)
                            el.show('slow')
                            end_loader()
                    }else{
						alert_toast("An error occurred",'error');
						end_loader();
					}
				}
			})
		});
	});
</script>
