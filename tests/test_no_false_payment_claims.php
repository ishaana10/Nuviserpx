<?php
/** The invoice form must not claim online card / mobile-money payments: no gateway exists. Run: php tests/test_no_false_payment_claims.php */
$passed = 0;
function check(bool $c, string $l): void { global $passed; if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } $passed++; echo "  ✓ $l\n"; }
$f = (string)file_get_contents(dirname(__DIR__) . '/admin/invoices/manage_invoice.php');
check(stripos($f, 'Online Payments Active') === false, 'no "Online Payments Active" claim');
check(stripos($f, 'M-PAiSA') === false && stripos($f, 'Mastercard') === false, 'no card or mobile-money promise');
echo "\nAll $passed checks passed.\n";
