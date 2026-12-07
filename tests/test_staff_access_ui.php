<?php
/** The employee screens offer a staff login with a role, and the actions are wired and permission-gated. Run: php tests/test_staff_access_ui.php */
$root = dirname(__DIR__);
function check(bool $c, string $l): void { if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } echo "  ✓ $l\n"; }
$f = (string)file_get_contents("$root/admin/employees/manage_employee.php");
$i = (string)file_get_contents("$root/admin/employees/index.php");
$m = (string)file_get_contents("$root/classes/Master.php");
$p = (string)file_get_contents("$root/src/Support/Permissions.php");
check(strpos($f, 'name="access_mode"') !== false, 'the new-employee form has a System access choice');
check(strpos($f, 'RoleTemplates::options(') !== false, 'the role picker lists the company roles and the ready-made ones');
check(strpos($f, "can_access('users_manage')") !== false, 'only people who manage users see the access choice');
check(strpos($f, 'grant_staff_login') !== false && strpos($f, 'invite_employee_portal') !== false, 'saving follows up with the chosen access');
check(strpos($i, 'grant_staff_login') !== false && strpos($i, 'Give staff login') !== false, 'the Employees list can give an existing employee a staff login');
check(strpos($i, 'resend_staff_login') !== false && strpos($i, 'EmployeeLink::awaitingPassword(') !== false, 'a pending sign-in link can be sent again');
check(strpos($m, "'grant_staff_login', 'resend_staff_login', 'disable_leaver_login', 'staff_set_password'") !== false, 'the actions are allowed in the dispatcher');
check(strpos($p, "'grant_staff_login'     => ['users_manage']") !== false && strpos($p, "'resend_staff_login'    => ['users_manage']") !== false, 'granting a login needs the user-management permission');
check(strpos($p, "'staff_set_password', 'employee_portal_login'") !== false, 'choosing a password from the emailed link is public (the link is the secret)');
check(is_file("$root/set_password.php") && strpos((string)file_get_contents("$root/set_password.php"), 'staff_set_password') !== false, 'the set-password page exists');
$u = (string)file_get_contents("$root/classes/Users.php");
check(strpos($m, 'RoleGrant::beyond') !== false && strpos($m, 'RoleGrant::beyondTemplate') !== false, 'giving a staff login a role is limited to access the granter holds');
check(strpos($u, 'RoleGrant::beyond(') !== false, 'assigning a role on the user form is limited the same way');
check(strpos($m, 'New sign-in link sent to') !== false, 'resending says a link was sent, not that a login was created');
$l = (string)file_get_contents("$root/portal/_employee_layout.php");
$n = (string)file_get_contents("$root/src/Support/PortalNotifyAuth.php");
$pl = (string)file_get_contents("$root/portal/employee_login.php");
check(substr_count($m, "(string)(\$p['kind'] ?? 'portal')") >= 1 && strpos($l, "(string)(\$__p['kind'] ?? 'portal')") !== false && strpos($n, "(string)(\$p['kind'] ?? 'portal')") !== false, 'every portal session check passes whether it is a staff login or a portal account');
check(strpos($m, "(string)(\$_SESSION['employee_portal']['kind'] ?? 'portal')") !== false, 'changing a password at the portal knows which kind of account it is');
check(strpos($l, "'staff'") !== false && strpos($l, 'Change Password') !== false, 'the portal hides Change Password for a staff login');
check(strpos($pl, 'staff username') !== false || strpos($pl, 'staff login') !== false, 'the portal sign-in page says a staff login works here');
check(strpos($i, 'leaversWithLogin(') !== false && strpos($i, 'Left, still has a staff login') !== false, 'the Employees list flags leavers who still have a staff login');
check(strpos($i, 'switch_off_staff') !== false && strpos($m, 'function disable_leaver_login') !== false, 'a leaver\'s login can be switched off from the list');
check(strpos($p, "'disable_leaver_login'   => ['employees', 'edit']") !== false, 'HR (employee edit) or an administrator can switch it off');
check(strpos($i, "\$can_users && isset(\$awaiting[(int)\$row['id']]) && !isset(\$leavers[(int)\$row['id']])") !== false, 'a leaver is not offered a new sign-in link');
echo "All checks passed.\n";
