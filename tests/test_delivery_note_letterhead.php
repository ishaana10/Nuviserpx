<?php
/** The on-screen / printed delivery note carries the company's own letterhead. Run: php tests/test_delivery_note_letterhead.php */
$passed = 0;
function check(bool $c, string $l): void { global $passed; if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } $passed++; echo "  ✓ $l\n"; }
$v = (string)file_get_contents(dirname(__DIR__) . '/admin/delivery_notes/view.php');
check(strpos($v, 'tenant_branding()') !== false, 'header reads the company letterhead');
check(strpos($v, 'FROM `system_info`') === false, 'header does not read platform system_info');
check(strpos($v, 'validate_image(') !== false, 'the company logo is shown when set');
check(strpos($v, "['tin']") !== false && strpos($v, "['vat_no']") !== false, 'TIN and VAT number are printed when set');
check(strpos($v, "['address']") !== false, 'company address is printed');
echo "\nAll $passed checks passed.\n";
