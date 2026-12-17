<?php if($_settings->chk_flashdata('success')): ?>
<script>
	alert_toast("<?php echo $_settings->flashdata('success') ?>",'success')
</script>
<?php endif;?>
<div class="card card-outline card-primary">
	<div class="card-header">
		<h3 class="card-title"><i class="fas fa-file-invoice text-primary"></i> Invoices Management</h3>
		<div class="card-tools">
			<a href="./?page=invoices/manage_invoice" class="btn btn-flat btn-primary btn-sm"><span class="fas fa-plus"></span> Create New Invoice</a>
		</div>
	</div>
	<div class="card-body">
		<div class="container-fluid">
			<?php
				$tenant_id = $_settings->active_tenant_id();
				$nv_show = isset($_GET['show']) && is_string($_GET['show']) ? $_GET['show'] : '';
				$nv_filter = \App\Services\InvoiceService::statusFilterSql($nv_show);
				if ($nv_filter === '') { $nv_show = ''; }
				$qry = $conn->query("SELECT i.*, p.name as party_name, p.party_code from `invoice_list` i inner join `party_list` p on i.party_id = p.id where i.tenant_id = '{$tenant_id}'{$nv_filter} order by i.id desc " . \App\Support\ListWindow::limitSql());
				$nv_has_rows = $qry && $qry->num_rows > 0;
				$nv_show_options = ['' => 'All invoices', 'draft' => 'Draft (not posted)', 'posted' => 'Posted (unpaid, part paid or paid)', 'unpaid' => 'Unpaid', 'partially_paid' => 'Partially paid', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];
			?>
			<?php $nv_missing = $_settings->can_access('invoices_edit') ? \App\Services\InvoiceService::missingFromLedger($conn, (int)$tenant_id) : []; ?>
			<?php if($nv_missing): $nv_missing_sum = array_sum(array_column($nv_missing, 'total')); ?>
				<div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between">
					<div class="mr-3">
						<b><?= count($nv_missing) ?> invoice<?= count($nv_missing) === 1 ? ' is' : 's are' ?> not in the ledger</b>
						(<?= htmlspecialchars(implode(', ', array_slice(array_column($nv_missing, 'invoice_no'), 0, 4))) ?><?= count($nv_missing) > 4 ? ' and more' : '' ?>, <?= number_format($nv_missing_sum, 2) ?> in total).
						Accounts Receivable and the reports are short by this amount until they are posted.
					</div>
					<button type="button" class="btn btn-sm btn-warning mt-2 mt-md-0" id="repost_ledger"><i class="fas fa-book"></i> Post to ledger</button>
				</div>
				<script>
					$(function(){
						window.repost_invoices_to_ledger = function(){
							start_loader();
							$.ajax({ url: _base_url_ + "classes/Master.php?f=repost_invoices_to_ledger", method: "POST", dataType: "json",
								error: function(){ alert_toast("An error occurred.", 'error'); end_loader(); },
								success: function(r){ if (r && r.status === 'success') { alert_toast(r.msg, 'success'); setTimeout(function(){ location.reload(); }, 900); } else { alert_toast((r && r.msg) || "Could not post.", 'error'); end_loader(); } } });
						};
						$('#repost_ledger').on('click', function(){ _conf("Post these invoices to the ledger? Each gets a journal dated on its invoice date.", "repost_invoices_to_ledger", []); });
					});
				</script>
			<?php endif; ?>
			<?= \App\Support\ListWindow::banner($conn, 'invoice_list', (int)$tenant_id, 'invoices') ?>
			<form method="get" class="form-inline mb-3" id="invoice-filter">
				<input type="hidden" name="page" value="invoices">
				<label for="show" class="mr-2 font-weight-bold">Show</label>
				<select name="show" id="show" class="form-control form-control-sm mr-2" onchange="this.form.submit()">
					<?php foreach($nv_show_options as $nv_k => $nv_label): ?>
						<option value="<?= htmlspecialchars($nv_k) ?>"<?= $nv_show === $nv_k ? ' selected' : '' ?>><?= htmlspecialchars($nv_label) ?></option>
					<?php endforeach; ?>
				</select>
				<?php if($nv_show !== ''): ?><a href="./?page=invoices" class="btn btn-sm btn-outline-secondary">Clear</a><?php endif; ?>
			</form>
			<?php if(!$nv_has_rows && $nv_show !== ''): ?>
				<div class="alert alert-light border">No <?= htmlspecialchars(strtolower($nv_show_options[$nv_show])) ?> invoices.</div>
			<?php elseif(!$nv_has_rows): ?>
				<div class="nv-empty">
					<div class="nv-empty-icon"><i class="fas fa-file-invoice"></i></div>
					<div class="nv-empty-title">No invoices yet</div>
					<div class="nv-empty-sub mb-3">Create your first invoice and it will show up here.</div>
					<a href="./?page=invoices/manage_invoice" class="btn btn-primary"><span class="fas fa-plus"></span> Create New Invoice</a>
				</div>
			<?php else: ?>
			<table class="table table-hover table-striped table-bordered" id="list" data-nv-cards>
				<colgroup>
					<col width="5%">
					<col width="12%">
					<col width="20%">
					<col width="11%">
					<col width="11%">
					<col width="10%">
					<col width="10%">
					<col width="8%">
					<col width="8%">
					<col width="5%">
				</colgroup>
				<thead>
					<tr>
						<th>#</th>
						<th>Invoice No</th>
						<th>Customer / Party</th>
						<th>Invoice Date</th>
						<th>Due Date</th>
						<th>Total</th>
						<th>Balance Due</th>
						<th>Posting</th>
						<th>Status</th>
						<th>Action</th>
					</tr>
				</thead>
				<tbody>
					<?php
					$i = 1;
						while($row = $qry->fetch_assoc()):
							$nv_overdue_days = 0;
							if(!empty($row['due_date']) && $row['balance'] > 0 && in_array($row['status'], ['unpaid','partially_paid'], true)){
								$nv_due = new DateTime($row['due_date']);
								$nv_today = new DateTime('today');
								if($nv_due < $nv_today){ $nv_overdue_days = (int)$nv_due->diff($nv_today)->days; }
							}
							$badge_class = 'secondary';
							if($row['status'] == 'paid') $badge_class = 'success';
							elseif($row['status'] == 'unpaid') $badge_class = 'danger';
							elseif($row['status'] == 'partially_paid') $badge_class = 'warning';
							elseif($row['status'] == 'cancelled') $badge_class = 'dark';
							elseif($row['status'] == 'draft') $badge_class = 'info';
							$nv_is_draft = $row['status'] === 'draft';
					?>
						<tr>
							<td class="text-center"><?php echo $i++; ?></td>
							<td><a href="./?page=invoices/view&id=<?php echo (int)$row['id'] ?>"><b><?php echo htmlspecialchars($row['invoice_no']) ?></b></a></td>
							<td>
								<p class="m-0 font-weight-bold"><?php echo $row['party_name'] ?></p>
								<small class="text-muted"><?php echo $row['party_code'] ?></small>
							</td>
							<td><?php echo date("d M Y", strtotime($row['invoice_date'])) ?></td>
							<td>
								<?php echo !empty($row['due_date']) ? date("d M Y", strtotime($row['due_date'])) : '—' ?>
								<?php if($nv_overdue_days > 0): ?><br><small class="text-danger font-weight-bold"><i class="fas fa-exclamation-circle"></i> <?php echo $nv_overdue_days ?> day<?php echo $nv_overdue_days === 1 ? '' : 's' ?> overdue</small><?php endif; ?>
							</td>
							<td class="text-right font-weight-bold"><?php echo number_format($row['total'], 2) ?></td>
							<td class="text-right font-weight-bold text-<?php echo $row['balance'] > 0 ? 'danger' : 'success' ?>"><?php echo number_format($row['balance'], 2) ?></td>
							<td class="text-center">
								<?php if($nv_is_draft): ?>
									<span class="badge badge-warning px-2 py-1" title="Not in the ledger yet">DRAFT</span>
								<?php elseif($row['status'] === 'cancelled'): ?>
									<span class="text-muted small">Reversed</span>
								<?php else: ?>
									<span class="badge badge-light border text-success px-2 py-1" title="Recorded in the ledger">POSTED</span>
								<?php endif; ?>
							</td>
							<td class="text-center">
                                <span class="badge badge-<?php echo $badge_class ?> px-2 py-1">
                                    <?php echo strtoupper(str_replace('_', ' ', $row['status'])) ?>
                                </span>
                            </td>
							<td align="center">
								 <button type="button" class="btn btn-flat p-1 btn-default btn-sm dropdown-toggle dropdown-icon" data-toggle="dropdown">
							Action
				                    <span class="sr-only">Toggle Dropdown</span>
				                  </button>
				                  <div class="dropdown-menu" role="menu">
				                    <a class="dropdown-item" href="./?page=invoices/view&id=<?php echo $row['id'] ?>"><span class="fa fa-eye text-info"></span> View Invoice</a>
				                    <a class="dropdown-item" href="invoices/invoice_pdf.php?id=<?php echo (int)$row['id'] ?>" target="_blank" rel="noopener"><span class="fa fa-file-pdf text-danger"></span> View PDF</a>
				                    <?php if($nv_is_draft): ?>
				                    <a class="dropdown-item" href="./?page=invoices/manage_invoice&id=<?php echo (int)$row['id'] ?>"><span class="fa fa-paper-plane text-success"></span> Review and post</a>
				                    <?php else: ?>
				                    <a class="dropdown-item send_email" href="javascript:void(0)" data-id="<?php echo $row['id'] ?>" data-email="<?php echo htmlspecialchars($row['party_email'] ?? '') ?>"><span class="fa fa-envelope text-warning"></span> Send Email</a>
				                    <?php endif; ?>
				                    <a class="dropdown-item" href="./?page=invoices/manage_invoice&id=<?php echo $row['id'] ?>"><span class="fa fa-edit text-primary"></span> Edit</a>
				                    <a class="dropdown-item" href="./?page=invoices/manage_invoice&clone=<?php echo (int)$row['id'] ?>"><span class="fa fa-clone text-secondary"></span> Clone Invoice</a>
				                    <?php if($row['balance'] > 0 && !$nv_is_draft): ?>
				                    <a class="dropdown-item" href="./?page=payments/manage_payment&party_id=<?php echo $row['party_id'] ?>&invoice_id=<?php echo $row['id'] ?>"><span class="fa fa-money-bill-wave text-success"></span> Record Receipt</a>
				                    <?php endif; ?>
				                    <?php if(!in_array($row['status'], ['cancelled', 'draft'], true)): ?>
				                    <a class="dropdown-item cancel_data" href="javascript:void(0)" data-id="<?php echo $row['id'] ?>"><span class="fa fa-ban text-warning"></span> Cancel invoice</a>
				                    <?php endif; ?>
				                    <div class="dropdown-divider"></div>
				                    <a class="dropdown-item delete_data" href="javascript:void(0)" data-id="<?php echo $row['id'] ?>"><span class="fa fa-trash text-danger"></span> Delete</a>
				                  </div>
							</td>
						</tr>
					<?php endwhile; ?>
				</tbody>
			</table>
			<?php endif; ?>
		</div>
	</div>
</div>
<script>
	$(document).ready(function(){
		$('.delete_data').click(function(){
			_conf("Delete this invoice? Only draft and cancelled invoices can be deleted; cancel a posted invoice first (this reverses it in the ledger and returns its stock).","delete_invoice",[$(this).attr('data-id')])
		})
		$('.cancel_data').click(function(){
			var id = $(this).attr('data-id');
			nvConfirm("Cancel this invoice? It is reversed in the ledger, its stock is returned and nothing stays owing. The invoice stays on record as cancelled.", function(){ cancel_invoice(id); });
		})
		$('.send_email').click(function(){
			var id = $(this).attr('data-id');
			var email = $(this).attr('data-email');
			nvPrompt("Enter customer email address:", email, function(target_email){
    			if(target_email){
    				start_loader();
    				$.ajax({
    					url: _base_url_ + "classes/Master.php?f=email_invoice",
    					method: "POST",
    					data: { id: id, custom_email: target_email },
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
		if($('#list').length) $('#list').dataTable({
			columnDefs: [
					{ orderable: false, targets: [9] }
			],
			order: [0, 'asc']
		});
	})
	function cancel_invoice($id){
		start_loader();
		$.ajax({
			url:_base_url_+"classes/Master.php?f=cancel_invoice",
			method:"POST",
			data:{id: $id},
			dataType:"json",
			error:err=>{ console.log(err); alert_toast("An error occurred.",'error'); end_loader(); },
			success:function(resp){
				if(typeof resp== 'object' && resp.status == 'success'){ location.reload(); }
				else{ alert_toast((resp && resp.msg) || "An error occurred.",'error'); end_loader(); }
			}
		})
	}
	function delete_invoice($id){
		start_loader();
		$.ajax({
			url:_base_url_+"classes/Master.php?f=delete_invoice",
			method:"POST",
			data:{id: $id},
			dataType:"json",
			error:err=>{
				console.log(err)
				alert_toast("An error occurred.",'error');
				end_loader();
			},
			success:function(resp){
				if(typeof resp== 'object' && resp.status == 'success'){
					location.reload();
				}else{
					alert_toast((resp && resp.msg) || "An error occurred.",'error');
					end_loader();
				}
			}
		})
	}
</script>