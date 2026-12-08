<?php
// Loan form values: plain amounts, an instalment of at least one cent, and a real pay-out date.
$root = dirname(__DIR__);
require_once $root . '/src/Services/PayrollLoanService.php';
$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }
$v = fn(array $o) => \App\Services\PayrollLoanService::validate($o + ['kind' => 'loan', 'principal' => '1000', 'installment' => '100', 'start_date' => '2026-03-01']);
check('a good loan has no errors', $v([]) === []);
check('a principal of 1e3 is refused', $v(['principal' => '1e3']) !== []);
check('an instalment of 1e2 is refused', $v(['installment' => '1e2']) !== []);
check('an instalment that rounds to zero is refused', $v(['installment' => '0.001']) !== []);
check('a start date of 31 April is refused', $v(['start_date' => '2026-04-31']) !== []);
check('a principal of 1,000.50 style text is refused', $v(['principal' => '1,000']) !== []);
exit($fail ? 1 : 0);
