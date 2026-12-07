<?php
/** A row added to the invoice form offers the same items as the first row, including "+ Create new item..." and items created since the page loaded. Run: php tests/test_invoice_new_rows_items.php */
$root = dirname(__DIR__);
$src = (string)file_get_contents("$root/admin/invoices/manage_invoice.php");
$fail = [];
$p = strpos($src, "$('#add_item_row').click(function(){");
if ($p === false) { fwrite(STDERR, "FAIL: no Add Row handler found\n"); exit(1); }
$end = strpos($src, "init_item_select();", $p);
$handler = substr($src, $p, $end - $p);
if (strpos($handler, '<?php foreach($products') !== false) { $fail[] = 'the new row lists items from the page-load PHP list, so items created since are missing'; }
if (!preg_match('/\.product-select.*\.first\(\)\.find\(.option.\)/s', $handler)) { $fail[] = 'the new row does not copy its items from the existing row'; }
if (strpos($handler, 'custom:') === false) { $fail[] = 'the copy must leave out the first row\'s custom-line option'; }
if ($fail) { fwrite(STDERR, "FAIL: " . implode("\n      ", $fail) . "\n"); exit(1); }
echo "  ✓ a new invoice row copies the first row's item list (create-new option and newly created items included)\n\nAll checks passed.\n";
