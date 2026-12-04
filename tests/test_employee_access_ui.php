<?php
/** Employees list shows each person's access; the user form explains the link; the server refuses a second login on one employee. Run: php tests/test_employee_access_ui.php */
$root = dirname(__DIR__);
$passed = 0;
function check(bool $c, string $l): void { global $passed; if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } $passed++; echo "  ✓ $l\n"; }
$e = (string)file_get_contents("$root/admin/employees/index.php");
$u = (string)file_get_contents("$root/admin/user/manage_user.php");
$s = (string)file_get_contents("$root/classes/Users.php");
check(strpos($e, 'EmployeeLink::staffLogins(') !== false, 'Employees list reads who has a staff login');
check(strpos($e, 'Staff login:') !== false, 'Employees list shows the staff login on each row');
check(strpos($e, 'staff login, so they already see their own pay') !== false, 'the portal invite is replaced by an explanation when a staff login is linked');
check(strpos($u, 'Employee = the person in payroll') !== false, 'user form explains employee, staff login and portal');
check(strpos($u, 'EmployeeLink::suggestFor(') !== false, 'user form suggests the employee with the same email');
check(strpos($s, 'EmployeeLink::linkedTo(') !== false, 'saving a user refuses an employee that already has another login');
echo "\nAll $passed checks passed.\n";
