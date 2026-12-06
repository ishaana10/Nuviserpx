<?php
require_once(__DIR__ . '/../../config.php');

$can_create = $_settings->can_access('employees_create');
$can_edit   = $_settings->can_access('employees_edit');
$scope      = $_settings->employee_scope('employees');

if(isset($_GET['id']) && $_GET['id'] > 0){
    $id_clean = intval($_GET['id']);
    $tenant_id = $_settings->active_tenant_id();
    // Standard users may only view/edit their own employee record
    $where = "id = '{$id_clean}' AND tenant_id = '{$tenant_id}' AND delete_flag = 0";
    if ($scope !== null) {
        $scope_id = intval($scope);
        $where .= " AND id = '{$scope_id}'";
    }
    $qry = $conn->query("SELECT * from `employee_list` where {$where}");
    if($qry && $qry->num_rows > 0){
        foreach($qry->fetch_assoc() as $k => $v){
            $$k=$v;
        }
    } else {
        echo '<div class="alert alert-danger m-3"><i class="fas fa-ban mr-2"></i>You do not have permission to view this employee record.</div>';
        return;
    }
} else {
    // Creating a new employee requires employees_create
    if(!$can_create){
        echo '<div class="alert alert-danger m-3"><i class="fas fa-ban mr-2"></i>You do not have permission to add employees.</div>';
        return;
    }
}

// Read-only mode for standard users viewing their own record without edit permission
$readonly = isset($id) && !$can_edit && $scope !== null;
// A new employee gets the next free staff number suggested (EMP-0001, EMP-0002 ...); they can overtype it.
$suggested_code = '';
if (!isset($id)) {
    $tq = (int)$_settings->active_tenant_id();
    $max = 0;
    $rq = $conn->query("SELECT employee_code FROM employee_list WHERE tenant_id = '{$tq}' AND employee_code REGEXP '^EMP-[0-9]+$'");
    while ($rq && ($rw = $rq->fetch_row())) { $max = max($max, (int)substr($rw[0], 4)); }
    $suggested_code = 'EMP-' . str_pad((string)($max + 1), 4, '0', STR_PAD_LEFT);
}
?>
<div class="container-fluid">
	<form action="" id="employee-form">
		<input type="hidden" name="id" value="<?php echo isset($id) ? $id : '' ?>">
		<div class="form-group">
			<label for="employee_code" class="control-label">Employee Code / Staff No</label>
			<input type="text" name="employee_code" id="employee_code" class="form-control form-control-sm rounded-0" value="<?php echo isset($employee_code) ? htmlspecialchars((string)($employee_code), ENT_QUOTES) : $suggested_code; ?>" required/>
		</div>
		<div class="row">
			<div class="col-md-6 form-group">
				<label for="firstname" class="control-label">First Name</label>
				<input type="text" name="firstname" id="firstname" class="form-control form-control-sm rounded-0" value="<?php echo isset($firstname) ? htmlspecialchars((string)($firstname), ENT_QUOTES) : ''; ?>" required/>
			</div>
			<div class="col-md-6 form-group">
				<label for="lastname" class="control-label">Last Name</label>
				<input type="text" name="lastname" id="lastname" class="form-control form-control-sm rounded-0" value="<?php echo isset($lastname) ? htmlspecialchars((string)($lastname), ENT_QUOTES) : ''; ?>" required/>
			</div>
		</div>
		<div class="row">
			<div class="col-md-6 form-group">
				<label for="email" class="control-label">Email <small class="text-muted">(used for payslip self-service)</small></label>
				<input type="email" name="email" id="email" maxlength="150" class="form-control form-control-sm rounded-0" value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>" />
			</div>
			<div class="col-md-6 form-group">
				<label for="phone" class="control-label">Phone</label>
				<input type="text" name="phone" id="phone" class="form-control form-control-sm rounded-0" value="<?php echo isset($phone) ? htmlspecialchars((string)($phone), ENT_QUOTES) : ''; ?>" />
			</div>
		</div>
		<?php if(empty($id) && $_settings->can_access('users_manage')): $__ropts = \App\Support\RoleTemplates::options($conn, (int)$_settings->active_tenant_id()); ?>
		<div class="form-group border rounded p-2 bg-light" id="access-block">
			<label for="access_mode" class="control-label">System access</label>
			<select name="access_mode" id="access_mode" class="form-control form-control-sm rounded-0">
				<option value="none">No login (employee record only)</option>
				<option value="portal">Self-service only (payslips and leave, no access to the books)</option>
				<option value="staff">Staff login (works in the system with a role)</option>
			</select>
			<div id="access-role" style="display:none" class="mt-2">
				<label for="access_role" class="control-label">Role</label>
				<select name="access_role" id="access_role" class="form-control form-control-sm rounded-0">
					<?php foreach($__ropts as $__o): ?>
					<option value="<?php echo $__o['template'] !== '' ? 't:' . htmlspecialchars($__o['template']) : (int)$__o['id'] ?>"><?php echo htmlspecialchars($__o['name']) . ($__o['template'] !== '' ? ' (ready-made)' : '') ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<small class="form-text text-muted" id="access-help">The person is emailed a link to choose their own password. Uses the email address above.</small>
		</div>
		<?php endif; ?>
		<div class="row">
			<div class="col-md-6 form-group">
				<label for="annual_salary" class="control-label">Annual Gross Salary<?php echo $_settings->currency_tag() ?></label>
				<input type="number" step="any" min="0" name="annual_salary" id="annual_salary" class="form-control form-control-sm rounded-0 text-right" value="<?php echo isset($annual_salary) && $annual_salary !== null && $annual_salary !== '' ? $annual_salary : (isset($salary) && (float)$salary > 0 ? number_format((float)$salary * 12, 2, '.', '') : 0); ?>" required/>
				<small class="text-muted" id="salary-breakdown"></small>
				<script>
					$(function(){
						function nv_breakdown(){
							var a = parseFloat($('#annual_salary').val()) || 0;
							$('#salary-breakdown').text(a > 0
								? '≈ ' + (a/12).toFixed(2) + ' monthly · ' + (a/26).toFixed(2) + ' fortnightly · ' + (a/52).toFixed(2) + ' weekly'
								: 'Per-period pay is worked out from this figure at run time.');
						}
						$('#annual_salary').on('input', nv_breakdown); nv_breakdown();
					});
				</script>
			</div>
		</div>

		<hr class="my-3">
		<h6 class="text-navy font-weight-bold"><i class="fas fa-sliders-h"></i> Fixed Allowances & Deductions</h6>
		<?php if(!empty($id) && (int)$id > 0):
			$nv_comp_svc = new \App\Services\PayrollComponentService($conn, $_settings);
			// This employee's current assignments only
			$nv_assigned = array_values(array_filter($nv_comp_svc->assignments(), fn($a) => (int)($a['employee_id'] ?? 0) === (int)$id));
			$nv_comp_opts = $conn->query("SELECT id, code, name, type, default_amount FROM `salary_components` WHERE tenant_id = '".(int)$_settings->active_tenant_id()."' AND status = 1 ORDER BY type, name");
		?>
		<p class="text-muted small mb-2">Recurring pay items for this employee - e.g. an acting allowance or an insurance deduction. Each applies to every new payroll and prints on the payslip with its description.</p>
		<table class="table table-sm table-bordered mb-2" id="emp-components">
			<thead><tr><th>Component</th><th class="text-right">Amount</th><th>Note</th><th style="width:40px"></th></tr></thead>
			<tbody>
				<?php foreach($nv_assigned as $nv_a): ?>
				<tr>
					<td><?php echo htmlspecialchars($nv_a['comp_name']) ?> <small class="text-muted">(<?php echo $nv_a['type'] === 'deduction' ? 'deduction' : 'allowance' ?>)</small>
						<?php if(!empty($nv_a['description'])): ?><br><small class="text-muted"><?php echo htmlspecialchars($nv_a['description']) ?></small><?php endif; ?>
					</td>
					<td class="text-right"><?php echo number_format((float)($nv_a['amount'] ?? $nv_a['default_amount']), 2) ?><?php echo $nv_a['amount'] === null ? ' <small class="text-muted">default</small>' : '' ?></td>
					<td><small><?php echo htmlspecialchars((string)($nv_a['note'] ?? '')) ?></small></td>
					<td class="text-center"><button type="button" class="btn btn-xs btn-outline-danger emp-unassign" data-id="<?php echo (int)$nv_a['id'] ?>"><i class="fas fa-unlink"></i></button></td>
				</tr>
				<?php endforeach; if(!$nv_assigned): ?>
				<tr><td colspan="4" class="text-center text-muted py-2">None yet.</td></tr>
				<?php endif; ?>
			</tbody>
		</table>
		<div class="form-row align-items-end mb-2">
			<div class="col-md-4 form-group mb-1">
				<select id="emp-comp-id" class="form-control form-control-sm rounded-0">
					<option value="">Add a component...</option>
					<?php while($nv_comp_opts && $nv_c = $nv_comp_opts->fetch_assoc()): ?>
						<option value="<?php echo (int)$nv_c['id'] ?>"><?php echo htmlspecialchars($nv_c['name'] . ($nv_c['type'] === 'deduction' ? ' (deduction)' : ' (allowance)')) ?></option>
					<?php endwhile; ?>
				</select>
			</div>
			<div class="col-md-2 form-group mb-1"><input type="number" step="0.01" min="0" id="emp-comp-amount" class="form-control form-control-sm rounded-0 text-right" placeholder="default amt"></div>
			<div class="col-md-4 form-group mb-1"><input type="text" id="emp-comp-note" maxlength="255" class="form-control form-control-sm rounded-0" placeholder="Note, e.g. Policy FC-20331"></div>
			<div class="col-md-2 form-group mb-1"><button type="button" id="emp-comp-add" class="btn btn-sm btn-info btn-block rounded-0"><i class="fas fa-plus"></i> Add</button></div>
		</div>
		<script>
			$(function(){
				$('#emp-comp-add').click(function(){
					var cid = $('#emp-comp-id').val();
					if(!cid){ alert_toast('Pick a component first.', 'error'); return; }
					start_loader();
					$.post(_base_url_ + 'classes/Master.php?f=assign_salary_component', {
						employee_id: <?php echo (int)$id ?>, component_id: cid,
						amount: $('#emp-comp-amount').val(), note: $('#emp-comp-note').val()
					}, function(resp){
						alert_toast(resp.msg || 'Done', resp.status === 'success' ? 'success' : 'error');
						end_loader();
						if(resp.status === 'success'){ setTimeout(function(){ location.reload(); }, 900); }
					}, 'json').fail(function(){ alert_toast('An error occurred.', 'error'); end_loader(); });
				});
				$('.emp-unassign').click(function(){
					start_loader();
					$.post(_base_url_ + 'classes/Master.php?f=unassign_salary_component', {id: $(this).data('id')}, function(resp){
						alert_toast(resp.msg || 'Done', resp.status === 'success' ? 'success' : 'error');
						end_loader();
						if(resp.status === 'success'){ setTimeout(function(){ location.reload(); }, 900); }
					}, 'json').fail(function(){ alert_toast('An error occurred.', 'error'); end_loader(); });
				});
			});
		</script>
		<?php else: ?>
		<p class="text-muted small">Save the employee first, then reopen to add recurring allowances and deductions (managed too under Payroll &gt; Salary Components).</p>
		<?php endif; ?>

		<hr class="my-3">
		<h6 class="text-navy font-weight-bold"><i class="fas fa-file-invoice"></i> Tax & FNPF Information</h6>

		<div class="row">
			<div class="col-md-6 form-group">
				<label for="tin" class="control-label">Tax Identification Number (TIN)</label>
				<input type="text" name="tin" id="tin" class="form-control form-control-sm rounded-0" value="<?php echo isset($tin) ? htmlspecialchars((string)($tin), ENT_QUOTES) : ''; ?>" placeholder="e.g. 99-99999-9" />
			</div>
			<div class="col-md-6 form-group">
				<label for="fnpf_no" class="control-label">FNPF Number</label>
				<input type="text" name="fnpf_no" id="fnpf_no" class="form-control form-control-sm rounded-0" value="<?php echo isset($fnpf_no) ? htmlspecialchars((string)($fnpf_no), ENT_QUOTES) : ''; ?>" placeholder="e.g. 1234567" />
			</div>
		</div>

		<div class="row">
			<div class="col-md-6 form-group">
				<label for="tax_code" class="control-label">Tax Code</label>
				<select name="tax_code" id="tax_code" class="form-control form-control-sm rounded-0" required>
					<option value="P" <?php echo !isset($tax_code) || $tax_code == 'P' ? 'selected' : '' ?>>P - Primary Employment</option>
					<option value="S" <?php echo isset($tax_code) && $tax_code == 'S' ? 'selected' : '' ?>>S - Secondary Employment</option>
				</select>
			</div>
			<div class="col-md-6 form-group">
				<label for="is_resident" class="control-label">Residency Status</label>
				<select name="is_resident" id="is_resident" class="form-control form-control-sm rounded-0" required>
					<option value="1" <?php echo !isset($is_resident) || $is_resident == 1 ? 'selected' : '' ?>>Resident (Progressive PAYE + SRT)</option>
					<option value="0" <?php echo isset($is_resident) && $is_resident == 0 ? 'selected' : '' ?>>Non-Resident (Flat 20% Tax)</option>
				</select>
			</div>
		</div>

		<hr class="my-3">
		<h6 class="text-navy font-weight-bold"><i class="fas fa-university"></i> Banking Details for Direct Salary Credits</h6>

		<div class="row">
			<div class="col-md-6 form-group">
				<label for="bank_code" class="control-label">Bank</label>
				<select name="bank_code" id="bank_code" class="form-control form-control-sm rounded-0" required>
					<option value="bsp" <?php echo !isset($bank_code) || $bank_code == 'bsp' ? 'selected' : '' ?>>Bank of South Pacific (BSP)</option>
					<option value="anz" <?php echo isset($bank_code) && $bank_code == 'anz' ? 'selected' : '' ?>>ANZ</option>
					<option value="hfc" <?php echo isset($bank_code) && $bank_code == 'hfc' ? 'selected' : '' ?>>HFC Bank</option>
					<option value="bred" <?php echo isset($bank_code) && $bank_code == 'bred' ? 'selected' : '' ?>>BRED Bank</option>
					<option value="generic" <?php echo isset($bank_code) && $bank_code == 'generic' ? 'selected' : '' ?>>Generic / Other Bank</option>
				</select>
			</div>
			<div class="col-md-6 form-group">
				<label for="bank_account" class="control-label">Bank Account Number</label>
				<input type="text" name="bank_account" id="bank_account" class="form-control form-control-sm rounded-0" value="<?php echo isset($bank_account) ? htmlspecialchars((string)($bank_account), ENT_QUOTES) : ''; ?>" placeholder="Account Number" />
			</div>
		</div>

		<hr class="my-3">

		<div class="row">
			<div class="col-md-4 form-group">
				<label for="department" class="control-label">Department</label>
				<input type="text" name="department" id="department" class="form-control form-control-sm rounded-0" value="<?php echo isset($department) ? htmlspecialchars((string)($department), ENT_QUOTES) : ''; ?>" />
			</div>
			<div class="col-md-4 form-group">
				<label for="designation" class="control-label">Designation</label>
				<input type="text" name="designation" id="designation" class="form-control form-control-sm rounded-0" value="<?php echo isset($designation) ? htmlspecialchars((string)($designation), ENT_QUOTES) : ''; ?>" />
			</div>
			<div class="col-md-4 form-group">
				<label for="date_of_joining" class="control-label">Date of Joining</label>
				<input type="date" name="date_of_joining" id="date_of_joining" class="form-control form-control-sm rounded-0" value="<?php echo isset($date_of_joining) ? htmlspecialchars((string)($date_of_joining), ENT_QUOTES) : ''; ?>" />
				<small class="text-muted">Used for leave accrual and to pay a new starter only from this date.</small>
			</div>
			<div class="col-md-4 form-group">
				<label for="termination_date" class="control-label">Last Day of Employment</label>
				<input type="date" name="termination_date" id="termination_date" class="form-control form-control-sm rounded-0" value="<?php echo !empty($termination_date) ? htmlspecialchars($termination_date) : ''; ?>" />
				<small class="text-muted">Leave blank while employed. Pay stops after this date; the last payroll is part-paid, and leave payout and redundancy can be added to it.</small>
			</div>
		</div>

		<hr class="my-3">
		<h6 class="text-navy font-weight-bold"><i class="fas fa-user-check"></i> Leave Approval</h6>
		<div class="form-group">
			<label for="approver_id" class="control-label">Assigned Leave Approver</label>
			<select name="approver_id" id="approver_id" class="form-control form-control-sm rounded-0">
				<option value="">None (Super Administrator approves)</option>
				<?php
				$__apr_tenant = $_settings->active_tenant_id();
				$__self = isset($id) ? (int)$id : 0;
				$__apr_qry = $conn->query("SELECT id, employee_code, concat(firstname,' ',lastname) as name FROM `employee_list` WHERE tenant_id = '{$__apr_tenant}' AND delete_flag = 0 " . ($__self > 0 ? " AND id != '{$__self}'" : "") . " ORDER BY firstname ASC");
				if($__apr_qry): while($__apr = $__apr_qry->fetch_assoc()):
				?>
				<option value="<?php echo $__apr['id'] ?>" <?php echo isset($approver_id) && $approver_id == $__apr['id'] ? 'selected' : '' ?>><?php echo htmlspecialchars($__apr['employee_code'].' - '.$__apr['name']) ?></option>
				<?php endwhile; endif; ?>
			</select>
			<small class="text-muted"><i>This employee's leave requests are approved or rejected by the person selected here.</i></small>
		</div>

		<div class="form-group">
			<label for="status" class="control-label">Status</label>
			<select name="status" id="status" class="form-control form-control-sm rounded-0" required>
				<option value="1" <?php echo isset($status) && $status == 1 ? 'selected' : '' ?>>Active</option>
				<option value="0" <?php echo isset($status) && $status == 0 ? 'selected' : '' ?>>Inactive</option>
			</select>
		</div>
	</form>
</div>
<?php if($readonly): ?>
<script>
	// Read-only mode: disable all form fields for standard users viewing their own record
	$(document).ready(function(){
		$('#employee-form :input').prop('disabled', true);
	});
</script>
<?php else: ?>
<script>
	$(document).ready(function(){
		$('#access_mode').on('change', function(){
			var v = $(this).val();
			$('#access-role').toggle(v === 'staff');
			$('#access-help').toggle(v !== 'none');
		}).trigger('change');
		$('#employee-form').submit(function(e){
			e.preventDefault();
            var _this = $(this)
			 $('.err-msg').remove();
			start_loader();
			$.ajax({
				url:_base_url_+"classes/Master.php?f=save_employee",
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
						var mode = $('#access_mode').val();
						if(mode && mode !== 'none' && resp.id){
							var data = {employee_id: resp.id, email: $('#email').val(), name: $('#firstname').val()};
							var fn = 'invite_employee_portal';
							if(mode === 'staff'){
								fn = 'grant_staff_login';
								var role = String($('#access_role').val() || '');
								if(role.indexOf('t:') === 0){ data.template = role.substring(2); } else { data.role_id = role; }
							}
							$.post(_base_url_+'classes/Master.php?f='+fn, data, function(r){
								alert_toast((r && r.msg) ? r.msg : 'Employee saved.', (r && r.status === 'success') ? 'success' : 'warning');
								setTimeout(function(){ location.reload(); }, 1800);
							}, 'json').fail(function(){ alert_toast('Employee saved, but the login could not be created. Use Give staff login on the list.', 'warning'); setTimeout(function(){ location.reload(); }, 2500); });
							return;
						}
						location.reload()
					}else if(resp.status == 'failed' && !!resp.msg){
                        var el = $('<div>')
                            el.addClass("alert alert-danger err-msg").text(resp.msg)
                            _this.prepend(el)
                            el.show('slow')
                            end_loader()
                    }else{
						alert_toast("An error occurred",'error');
						end_loader();
                        console.log(resp)
					}
				}
			})
		})
	})
<?php endif; ?>
</script>