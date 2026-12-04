<?php
/** On a phone each invoice line becomes a stacked card instead of a sideways-scrolling table. Run: php tests/test_invoice_lines_on_phones.php */
$passed = 0;
function check(bool $c, string $l): void { global $passed; if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } $passed++; echo "  ✓ $l\n"; }
$f = (string)file_get_contents(dirname(__DIR__) . '/admin/invoices/manage_invoice.php');
check(preg_match('/@media \(max-width: 767px\)\s*\{[^@]*#items-table tbody tr\.item-row\s*\{[^}]*display:\s*grid/s', $f) === 1, 'lines become cards under 768px');
foreach (['Item', 'Description', 'Qty', 'Price', 'Disc', 'Tax', 'Amount'] as $l) {
    check(strpos($f, "content: '$l") !== false, "the $l field keeps its label on a phone");
}
echo "\nAll $passed checks passed.\n";
