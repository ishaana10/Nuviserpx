<?php
/**
 * The ready-made Accountant works on the books, bills, invoices, banking and reports; payroll and employee records
 * (pay, leave, attendance, loans, claims) stay with HR, so the template must not carry any of those permissions.
 *
 * Run: php tests/test_role_template_accountant.php
 */
require_once(__DIR__ . '/../vendor/autoload.php');
$fail = 0;
function check($name, $ok) { global $fail; echo ($ok ? 'PASS' : 'FAIL') . " - $name\n"; if (!$ok) $fail++; }

$acc = null;
foreach (\App\Support\RoleTemplates::all() as $code => $t) {
    if (strcasecmp((string)($t['name'] ?? $code), 'Accountant') === 0 || strcasecmp((string)$code, 'accountant') === 0) { $acc = $t; break; }
}
check('the Accountant template exists', is_array($acc));
$perms = (array)($acc['permissions'] ?? []);
check('it has permissions', count($perms) > 10);
$bad = array_filter($perms, fn($p) => (bool)preg_match('/^(payroll|employees|attendance|leaves|staff_loans|expense_claims|retro_pay)/', (string)$p));
check('no payroll, employee, attendance, leave, loan or claim permission (' . implode(',', $bad) . ')', $bad === []);
check('it can still see the ledger', in_array('journals_view', $perms, true) || in_array('accounts_view', $perms, true));
exit($fail ? 1 : 0);
