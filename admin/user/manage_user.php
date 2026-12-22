<?php
require_once(__DIR__ . '/../../config.php');

if(!$_settings->can_access('users_manage')){
	echo '<div class="alert alert-danger m-3"><i class="fas fa-ban mr-2"></i>You don\'t have permission to manage system users.</div>';
	return;
}

$tenant_id = $_settings->active_tenant_id();

if(isset($_GET['id']) && $_GET['id'] > 0){
    $user_id_clean = intval($_GET['id']);
    $scope = $_settings->is_super_admin() ? '' : " AND tenant_id = '".(int)$tenant_id."' AND type != 1";
    $user = $conn->query("SELECT * FROM users WHERE id ='{$user_id_clean}'{$scope}");
    if($user && $user->num_rows > 0){
        foreach($user->fetch_array() as $k => $v){
            $meta[$k] = $v;
        }
    }
}

$user_tenant_id = isset($meta['tenant_id']) ? $meta['tenant_id'] : $tenant_id;

// Current leave approver of this user's linked employee (if any)
$current_approver_id = '';
if(isset($meta['employee_id']) && (int)$meta['employee_id'] > 0){
    $__ap = $conn->query("SELECT approver_id FROM `employee_list` WHERE id = '".(int)$meta['employee_id']."'");
    if($__ap && $__ap->num_rows){ $__apr = $__ap->fetch_assoc(); $current_approver_id = $__apr['approver_id'] !== null ? (int)$__apr['approver_id'] : ''; }
}
?>
<?php if($_settings->chk_flashdata('success')): ?>
<script>
	alert_toast("<?php echo $_settings->flashdata('success') ?>",'success')
</script>
<?php endif;?>

<style>
	img#cimg{
		height: 120px;
		width: 120px;
		object-fit: cover;
		border-radius: 50%;
	}
</style>

<div class="card card-outline card-primary shadow-sm">
	<div class="card-header py-2">
		<h4 class="card-title font-weight-bold text-navy m-0">
			<i class="fas <?= isset($_GET['id']) ? 'fa-user-edit text-primary' : 'fa-user-plus text-success' ?> mr-2"></i>
			<?= isset($_GET['id']) ? 'Edit System User Profile' : 'Create New System User' ?>
		</h4>
	</div>
	<div class="card-body">
		<div class="container-fluid">
			<div id="msg"></div>
			<form action="" id="manage-user">	
				<input type="hidden" name="id" value="<?php echo isset($meta['id']) ? $meta['id']: '' ?>">
				<input type="hidden" name="csrf_token" value="<?php echo $_settings->csrf_token() ?>">

				<div class="row">
					<div class="form-group col-md-6 col-12">
						<label for="firstname" class="control-label font-weight-bold text-navy">First Name</label>
						<input type="text" name="firstname" id="firstname" class="form-control form-control-sm rounded-0" value="<?php echo isset($meta['firstname']) ? htmlspecialchars($meta['firstname']): '' ?>" required>
					</div>
					<div class="form-group col-md-6 col-12">
						<label for="lastname" class="control-label font-weight-bold text-navy">Last Name</label>
						<input type="text" name="lastname" id="lastname" class="form-control form-control-sm rounded-0" value="<?php echo isset($meta['lastname']) ? htmlspecialchars($meta['lastname']): '' ?>" required>
					</div>
				</div>

				<div class="row">
					<div class="form-group col-md-6 col-12">
						<label for="email" class="control-label font-weight-bold text-navy">Email Address
						<?php if(!empty($meta['email']) && !empty($meta['email_verified_at'])): ?>
							<span class="badge badge-success ml-1"><i class="fas fa-check-circle mr-1"></i>Verified</span>
						<?php elseif(!empty($meta['email'])): ?>
							<span class="badge badge-warning ml-1"><i class="fas fa-clock mr-1"></i>Not verified</span>
						<?php endif; ?>
						</label>
						<input type="email" name="email" id="email" class="form-control form-control-sm rounded-0" value="<?php echo isset($meta['email']) ? htmlspecialchars((string)$meta['email']): '' ?>" required autocomplete="off" placeholder="user@example.com">
						<small class="text-muted">The user receives a welcome email here with a verification link.</small>
					</div>
					<div class="form-group col-md-6 col-12">
						<label for="username" class="control-label font-weight-bold text-navy">Username / Login ID</label>
						<input type="text" name="username" id="username" class="form-control form-control-sm rounded-0" value="<?php echo isset($meta['username']) ? htmlspecialchars($meta['username']): '' ?>" required autocomplete="off">
					</div>
					<div class="form-group col-md-6 col-12">
						<label for="password" class="control-label font-weight-bold text-navy">Password</label>
						<div class="input-group input-group-sm">
							<input type="password" name="password" id="password" class="form-control rounded-0" value="" autocomplete="off" maxlength="72" <?php echo isset($meta['id']) ? "": 'required' ?>>
							<div class="input-group-append">
								<button class="btn btn-outline-secondary btn-flat" type="button" id="toggle-pass"><i class="fas fa-eye"></i></button>
							</div>
						</div>
						<?php if(isset($_GET['id'])): ?>
							<small class="text-muted"><i>Leave blank if you do not want to change the password. Otherwise use 8 to 72 characters.</i></small>
						<?php endif; ?>
					</div>
				</div>

				<div class="row">
					<div class="form-group col-md-6 col-12">
						<label for="type" class="control-label font-weight-bold text-navy">User Privilege Level</label>
						<select name="type" id="type" class="form-control form-control-sm rounded-0" required>
							<?php if($_settings->is_super_admin()): ?>
							<option value="1" <?php echo isset($meta['type']) && $meta['type'] == 1 ? 'selected': '' ?>>Super Administrator (Developer: every company + Developer tools)</option>
							<?php endif; ?>
							<option value="2" <?php echo !isset($meta['type']) || $meta['type'] == 2 ? 'selected': '' ?>>Staff User / Company Administrator (Role-Based Permissions)</option>
						</select>
						<?php if($_settings->is_super_admin()): ?>
						<div id="super-warning" class="alert alert-danger py-1 px-2 mt-1 mb-1 text-sm" style="<?php echo isset($meta['type']) && $meta['type'] == 1 ? '' : 'display:none' ?>"><i class="fas fa-exclamation-triangle mr-1"></i> <b>Developer level.</b> This account can open every company, switch between them and use the Developer tools. For a company's own administrator choose Staff User and the Company Administrator role.</div>
						<small class="text-muted d-block"><i>For a company's own administrator choose <b>Staff User</b> and assign the <b>Company Administrator</b> role. They see only their company, with no company switcher, Tenants or Developer menu. Super Administrator is for the developer only.</i></small>
						<?php endif; ?>
						<?php if(!$_settings->is_super_admin()): ?>
						<small class="text-muted"><i>Only super administrators can grant full system access.</i></small>
						<?php endif; ?>
					</div>

					<div class="form-group col-md-6 col-12" id="role-group" style="<?php echo isset($meta['type']) && $meta['type'] == 1 ? 'display:none;' : '' ?>">
						<label for="role_id" class="control-label font-weight-bold text-navy">Assigned Custom Role</label>
						<select name="role_id" id="role_id" class="form-control form-control-sm rounded-0 select2">
							<option value="0">Default Staff Permissions</option>
							<?php
							// Every company has a Company Administrator role to give its administrator (created here for older companies).
							if($_settings->is_super_admin()){ \App\Services\CompanyAdminService::ensureRole($conn, (int)$user_tenant_id); }
							\App\Support\RoleTemplates::provisionOnce($conn, (int)$user_tenant_id);   // the ready-made access levels, once per company
							$roles = $conn->query("SELECT * FROM `roles` WHERE tenant_id = '{$user_tenant_id}' AND delete_flag = 0 AND status = 1 ORDER BY name ASC");
							while($r = $roles->fetch_assoc()):
							?>
							<option value="<?php echo $r['id'] ?>" <?php echo (isset($meta['role_id']) && $meta['role_id'] == $r['id']) || (!isset($meta['role_id']) && $r['name'] === 'Read Only') ? 'selected' : '' ?>>
								<?php echo htmlspecialchars($r['name']) ?>
							</option>
							<?php endwhile; ?>
						</select>
					</div>
				</div>

				<div class="row">
					<!-- Tenant Selection for Superadmin or Tenant auto-binding -->
					<div class="form-group col-md-6 col-12">
						<label for="tenant_id" class="control-label font-weight-bold text-navy">Tenant / Company Isolation</label>
						<?php if ($_settings->userdata('type') == 1): ?>
							<select name="tenant_id" id="tenant_id" class="form-control form-control-sm rounded-0 select2" required>
								<?php
								$tenants_qry = $conn->query("SELECT * FROM `tenants` WHERE delete_flag = 0 AND status = 1 ORDER BY name ASC");
								while($trow = $tenants_qry->fetch_assoc()):
								?>
								<option value="<?php echo $trow['id'] ?>" <?php echo $user_tenant_id == $trow['id'] ? 'selected' : '' ?>>
									<?php echo htmlspecialchars($trow['name']) ?>
								</option>
								<?php endwhile; ?>
							</select>
						<?php else: ?>
							<input type="hidden" name="tenant_id" value="<?php echo $user_tenant_id ?>">
							<input type="text" class="form-control form-control-sm rounded-0 bg-light" value="<?php echo htmlspecialchars($_settings->info('name')) ?>" readonly>
						<?php endif; ?>
					</div>

					<!-- Linked Employee Profile -->
					<div class="form-group col-md-6 col-12">
						<label for="employee_id" class="control-label font-weight-bold text-navy">Link to Employee Profile (Payroll & HR)</label>
						<select name="employee_id" id="employee_id" class="form-control form-control-sm rounded-0 select2">
							<option value="">None (Standalone User Account)</option>
							<?php
							$__links = \App\Support\EmployeeLink::staffLogins($conn, (int)$user_tenant_id);
							$__me = (int)($meta['id'] ?? 0);
							$employees_qry = $conn->query("SELECT * FROM `employee_list` WHERE tenant_id = '{$user_tenant_id}' AND delete_flag = 0 ORDER BY firstname ASC");
							while($emp = $employees_qry->fetch_assoc()):
								$__taken = ($__links[(int)$emp['id']]['username'] ?? '');
								$__selected = isset($meta['employee_id']) && $meta['employee_id'] == $emp['id'];
								$__other = $__taken !== '' && !$__selected;
							?>
							<option value="<?php echo $emp['id'] ?>" <?php echo $__selected ? 'selected' : '' ?> <?php echo $__other ? 'disabled' : '' ?>>
								<?php echo htmlspecialchars($emp['employee_code'] . ' - ' . $emp['firstname'] . ' ' . $emp['lastname'] . ($__other ? ' (already linked to ' . $__taken . ')' : '')) ?>
							</option>
							<?php endwhile; ?>
						</select>
						<?php $__suggest = empty($meta['employee_id']) ? \App\Support\EmployeeLink::suggestFor($conn, (int)$user_tenant_id, (string)($meta['email'] ?? '')) : null; ?>
						<?php if($__suggest): ?>
						<div class="alert alert-info py-1 px-2 mt-2 mb-1 small" id="emp-suggest">This email matches an employee record. <a href="javascript:void(0)" id="emp-suggest-use" data-id="<?php echo (int)$__suggest ?>">Link to it</a></div>
						<script>$(function(){ $('#emp-suggest-use').on('click', function(){ $('#employee_id').val($(this).data('id')).trigger('change'); $('#emp-suggest').remove(); }); });</script>
						<?php endif; ?>
						<small class="form-text text-muted">Employee = the person in payroll. Staff login = access to the company's books. Linking the two lets this login see its own payslips, leave and expense claims; people without a staff login can use the employee portal instead.</small>
					</div>
				</div>

				<div class="row">
					<!-- Leave Approver for this user's linked employee -->
					<div class="form-group col-md-6 col-12">
						<label for="approver_id" class="control-label font-weight-bold text-navy">Leave Approver</label>
						<select name="approver_id" id="approver_id" class="form-control form-control-sm rounded-0 select2">
							<option value="">Administrator (System Default)</option>
							<?php
							$approver_qry = $conn->query("SELECT * FROM `employee_list` WHERE tenant_id = '{$user_tenant_id}' AND delete_flag = 0 ORDER BY firstname ASC");
							while($ap = $approver_qry->fetch_assoc()):
							?>
							<option value="<?php echo $ap['id'] ?>" <?php echo $current_approver_id !== '' && $current_approver_id == $ap['id'] ? 'selected' : '' ?>>
								<?php echo htmlspecialchars($ap['employee_code'] . ' - ' . $ap['firstname'] . ' ' . $ap['lastname']) ?>
							</option>
							<?php endwhile; ?>
						</select>
						<small class="text-muted"><i>Who approves this user's leave requests. If no other employee is available, the administrator approves by default.</i></small>
					</div>
				</div>

				<div class="row align-items-center mt-3">
					<div class="form-group col-md-6 col-12">
						<label for="customFile" class="control-label font-weight-bold text-navy">User Avatar Photo</label>
						<div class="custom-file">
							<input type="file" class="custom-file-input" id="customFile" name="img" onchange="displayImg(this,$(this))">
							<label class="custom-file-label rounded-0" for="customFile">Choose avatar file</label>
						</div>
					</div>
					<div class="form-group col-md-6 col-12 text-center">
						<img src="<?php echo validate_image(isset($meta['avatar']) ? $meta['avatar'] :'') ?>" alt="User Avatar" id="cimg" class="img-fluid img-thumbnail shadow-sm">
					</div>
				</div>
			</form>
		</div>
	</div>
	<div class="card-footer text-right bg-transparent border-top">
		<button class="btn btn-primary font-weight-bold px-4" form="manage-user"><i class="fas fa-save mr-1"></i> Save User Profile</button>
		<a class="btn btn-default border font-weight-bold" href="./?page=user/list"><i class="fas fa-times mr-1"></i> Cancel</a>
	</div>
</div>

<script>
	function displayImg(input,_this) {
	    if (input.files && input.files[0]) {
	        var reader = new FileReader();
	        reader.onload = function (e) {
	        	$('#cimg').attr('src', e.target.result);
	        }
	        reader.readAsDataURL(input.files[0]);
	    }
	}

	$(function(){
		$('.select2').select2({ width:'100%' });

		// Remember the initially-selected role/employee/approver (for edit mode)
		// so a dynamic reload can keep the current assignment.
		var initRole = $('#role_id').val() || '0';
		var initEmp  = $('#employee_id').val() || '';
		var initApprover = <?php echo $current_approver_id === '' ? "''" : (int)$current_approver_id ?>;

		// Rebuild the approver list from the tenant's employees, excluding the
		// employee this user is linked to (nobody approves their own leave).
		function rebuildApprovers(employees, selApprover){
			var linkedEmp = $('#employee_id').val();
			var $ap = $('#approver_id');
			var prev = selApprover !== undefined ? selApprover : $ap.val();
			$ap.empty().append($('<option>').val('').text('Administrator (System Default)'));
			$.each(employees, function(i, e){
				if(String(e.id) === String(linkedEmp)) return; // can't approve own leave
				$ap.append($('<option>').val(e.id).text(e.label));
			});
			$ap.val(prev && $ap.find('option[value="'+prev+'"]').length ? prev : '').trigger('change');
		}

		// Cache the latest employee list so the approver list can be rebuilt when
		// the linked employee changes.
		var lastEmployees = [];

		// Dynamically load the roles and employees that belong to a tenant, so
		// the "Assigned Custom Role" list always matches the selected company.
		function loadTenantOptions(tenantId, selRole, selEmp, selApprover){
			if(!tenantId) return;
			$('#role_id').prop('disabled', true);
			$('#employee_id').prop('disabled', true);
			$('#approver_id').prop('disabled', true);
			$.ajax({
				url: _base_url_+'classes/Users.php?f=get_tenant_options',
				method: 'POST', dataType: 'json',
				data: { tenant_id: tenantId },
				success: function(resp){
					if(!resp || resp.status !== 'success') return;
					var $role = $('#role_id');
					$role.empty().append($('<option>').val('0').text('Default Staff Permissions'));
					$.each(resp.roles, function(i, r){
						$role.append($('<option>').val(r.id).text(r.name));
					});
					$role.val(selRole && $role.find('option[value="'+selRole+'"]').length ? selRole : '0').trigger('change');

					var $emp = $('#employee_id');
					$emp.empty().append($('<option>').val('').text('None (Standalone User Account)'));
					$.each(resp.employees, function(i, e){
						$emp.append($('<option>').val(e.id).text(e.label));
					});
					$emp.val(selEmp && $emp.find('option[value="'+selEmp+'"]').length ? selEmp : '').trigger('change');

					lastEmployees = resp.employees || [];
					rebuildApprovers(lastEmployees, selApprover);
				},
				complete: function(){
					$('#role_id').prop('disabled', false);
					$('#employee_id').prop('disabled', false);
					$('#approver_id').prop('disabled', false);
				}
			});
		}

		// When a super administrator changes the company, refresh the lists.
		$('#tenant_id').on('change', function(){
			loadTenantOptions($(this).val(), '0', '', '');
		});

		// When the linked employee changes, keep them out of their own approver list.
		$('#employee_id').on('change', function(){
			if(lastEmployees.length){ rebuildApprovers(lastEmployees); }
		});

		// On load, sync the lists to the shown tenant (keeps the current
		// assignment when editing an existing user).
		if($('#tenant_id').is('select')){
			loadTenantOptions($('#tenant_id').val(), initRole, initEmp, initApprover);
		} else {
			// Non-super admin: tenant is fixed, employees already server-rendered.
			$('#employee_id').on('change', function(){});
		}

		$('#type').change(function(){
			$('#super-warning').toggle($(this).val() == 1);
			if($(this).val() == 1){
				$('#role-group').slideUp();
			} else {
				$('#role-group').slideDown();
			}
		});

		$('#toggle-pass').click(function(){
			var field = $('#password');
			var icon = $(this).find('i');
			if(field.attr('type') === 'password'){
				field.attr('type', 'text');
				icon.removeClass('fa-eye').addClass('fa-eye-slash');
			} else {
				field.attr('type', 'password');
				icon.removeClass('fa-eye-slash').addClass('fa-eye');
			}
		});

		$('#manage-user').submit(function(e){
			e.preventDefault();
			var _this = $(this)
			start_loader()
			$.ajax({
				url:_base_url_+'classes/Users.php?f=save',
				data: new FormData($(this)[0]),
				cache: false,
				contentType: false,
				processData: false,
				method: 'POST',
				type: 'POST',
				success:function(resp){
					var code = $.trim(String(resp));
					if(code == '1'){
						location.href = './?page=user/list';
					}else{
						var msg = 'Failed to save user. Please try again.';
						if(code == '3'){ msg = 'That username is already taken. Please choose another.'; }
						else if(code == '5'){ msg = 'Please enter a valid email address.'; }
						else if(code == '6'){ msg = 'That email address is already registered to another user.'; }
						else if(code == '4'){ msg = 'Your current password is incorrect.'; }
						else if(code == '2'){ msg = 'Could not save the user. Please check the details and try again.'; }
						$('#msg').html('<div class="alert alert-danger">'+msg+'</div>')
						$("html, body").animate({ scrollTop: 0 }, "fast");
					}
					end_loader()
				}
			})
		});
	});
</script>
