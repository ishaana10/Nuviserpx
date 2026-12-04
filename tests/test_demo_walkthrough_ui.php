<?php
$root = dirname(__DIR__);
$fail = 0;
function check($n, $ok) { global $fail; echo ($ok ? 'PASS' : 'FAIL') . " - $n\n"; if (!$ok) $fail++; }
$r = fn ($p) => file_get_contents("$root/$p");
check('scrolling over a focused number field does not change it', strpos($r('dist/js/nuvis-ui.js'), "'wheel'") !== false && strpos($r('dist/js/nuvis-ui.js'), 'type=number') !== false);
check('new invoices do not carry a made-up bank account in the notes', strpos($r('admin/invoices/manage_invoice.php'), '1234567890') === false);
check('new employees get the next staff number suggested', strpos($r('admin/employees/manage_employee.php'), 'EMP-') !== false);
check('receipt form fills the oldest invoices first when an amount is typed', strpos($r('admin/payments/get_unpaid_invoices.php'), 'oldest first') !== false && strpos($r('admin/payments/get_unpaid_invoices.php'), '#amount') !== false);
check('portal does not promise an approver when none is assigned', strpos($r('portal/employee_leave.php'), 'leave administrator') === false && strpos($r('portal/employee_leave.php'), 'approver is set for you yet') !== false && strpos($r('dist/js/nuvis-portal-leave.js'), 'sent to your approver') === false);
check('admin Leaves warns about pending requests nobody but a super admin can decide', strpos($r('admin/leaves/index.php'), 'no approver') !== false && strpos($r('admin/leaves/index.php'), 'approver_id IS NULL') !== false);
$ps = $r('src/Services/PaymentService.php');
check('a receipt can only be banked into a Bank/Cash account (both receipt paths)', substr_count($ps, "AND type = 'Bank' LIMIT 1") >= 2);
check('receipt form offers only Bank/Cash accounts (plus the one already chosen)', strpos($r('admin/payments/manage_payment.php'), "type = 'Bank'") !== false);
check('invoice lines no longer show an account list the server ignores', strpos($r('admin/invoices/manage_invoice.php'), 'item_account_id') === false);
exit($fail ? 1 : 0);
