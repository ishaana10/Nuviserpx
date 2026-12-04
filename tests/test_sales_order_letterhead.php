<?php
/** The on-screen quote / proforma carries the company's own letterhead, not the platform's. Run: php tests/test_sales_order_letterhead.php */
$passed = 0;
function check(bool $c, string $l): void { global $passed; if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } $passed++; echo "  ✓ $l\n"; }
$v = (string)file_get_contents(dirname(__DIR__) . '/admin/sales_orders/view.php');
check(strpos($v, 'tenant_branding()') !== false, 'header reads the company letterhead');
check(strpos($v, 'FROM `system_info`') === false, 'header no longer reads platform system_info');
check(strpos($v, "\$sys['name']") === false && strpos($v, "\$sys['email']") === false, 'platform name and email are not printed');
check(strpos($v, 'validate_image(') !== false, 'the company logo is shown when set');
echo "\nAll $passed checks passed.\n";
