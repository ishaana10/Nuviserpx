<?php
/** The Cancel invoice action is reachable: endpoint, permission, and a menu item on the list and the invoice page. Run: php tests/test_invoice_cancel_wired.php */
$root = dirname(__DIR__);
function check(bool $c, string $l): void { if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } echo "  ✓ $l\n"; }
$read = fn ($f) => (string)file_get_contents("$root/$f");
$m = $read('classes/Master.php');
check(preg_match('/public function cancel_invoice\(\).*?->cancel\(/s', $m) === 1, 'Master has a cancel_invoice action that calls InvoiceService::cancel');
check(strpos($m, "'cancel_invoice'") !== false, 'cancel_invoice is on the allowed-actions list');
check(preg_match("/'cancel_invoice'\s*=>\s*\[/", $read('src/Support/Permissions.php')) === 1, 'cancel_invoice has a permission rule');
check(strpos($read('admin/invoices/index.php'), 'cancel_invoice') !== false, 'the invoice list has a Cancel invoice item');
check(strpos($read('admin/invoices/view.php'), 'cancel_invoice') !== false, 'the invoice page has a Cancel invoice button');
echo "All checks passed.\n";
