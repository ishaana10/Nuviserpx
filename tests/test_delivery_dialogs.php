<?php
/** Delivery actions use the app's own confirm dialog, not the browser's. Run: php tests/test_delivery_dialogs.php */
$passed = 0;
function check(bool $c, string $l): void { global $passed; if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } $passed++; echo "  ✓ $l\n"; }
$d = (string)file_get_contents(dirname(__DIR__) . '/admin/delivery_notes/index.php');
$o = (string)file_get_contents(dirname(__DIR__) . '/admin/sales_orders/index.php');
check(strpos($d, 'window.confirm(') === false, 'delivery notes list has no native confirm()');
check(substr_count($d, '_conf(') === 2, 'invoice and cancel both use _conf');
check(strpos($o, 'window.confirm(') === false, 'orders list has no native confirm()');
check(strpos($o, "'confirm_for_delivery', [") !== false, 'confirm for delivery uses _conf');
echo "\nAll $passed checks passed.\n";
