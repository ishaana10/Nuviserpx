<?php
/** Quote page polish: app dialog instead of a browser confirm box; open proforma not shown as "PROFORMA" twice. Run: php tests/test_sales_order_polish.php */
$passed = 0;
function check(bool $c, string $l): void { global $passed; if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } $passed++; echo "  ✓ $l\n"; }
$root = dirname(__DIR__);
$view = (string)file_get_contents("$root/admin/sales_orders/view.php");
$list = (string)file_get_contents("$root/admin/sales_orders/index.php");
check(strpos($view, 'confirm("') === false, 'view page has no browser confirm box');
check(strpos($view, '_conf(') !== false, 'view page asks with the app dialog');
check(strpos($list, "'proforma' ? 'OPEN'") !== false, 'an open proforma shows status OPEN, not PROFORMA twice');
$mp = (string)file_get_contents("$root/admin/parties/manage_party.php");
check(strpos($mp, "VEN-") !== false, 'party form switches an automatic code to VEN- for vendors');
check(strpos($list, 'str_replace(\'_\', \' \', (string)$row[\'type\'])') !== false, 'the type badge reads SALES ORDER, not SALES_ORDER');
echo "\nAll $passed checks passed.\n";
