<?php
/** The invoice list warns about invoices missing from the ledger and offers the repair. Run: php tests/test_ledger_check_ui.php */
$passed = 0;
function check(bool $c, string $l): void { global $passed; if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } $passed++; echo "  ✓ $l\n"; }
$root = dirname(__DIR__);
$i = (string)file_get_contents("$root/admin/invoices/index.php");
$m = (string)file_get_contents("$root/classes/Master.php");
check(strpos($i, 'missingFromLedger(') !== false, 'invoice list checks for invoices missing from the ledger');
check(strpos($i, 'repost_invoices_to_ledger') !== false, 'invoice list offers the Post to ledger action');
check(strpos($m, "'repost_invoices_to_ledger'") !== false && strpos($m, 'function repost_invoices_to_ledger') !== false, 'the action is registered and permission-checked');
check(preg_match('/function repost_invoices_to_ledger\(\)\s*\{\s*if \(!\$this->settings->can_access\(\'invoices_edit\'\)\)/', $m) === 1, 'it needs invoice edit permission');
echo "\nAll $passed checks passed.\n";
