<?php
/** "Paid from" lists show only bank/cash accounts, and the services refuse anything else. Run: php tests/test_paid_from_bank_accounts.php */
$passed = 0;
function check(bool $c, string $l): void { global $passed; if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } $passed++; echo "  ✓ $l\n"; }
$root = dirname(__DIR__);
$src = fn(string $p) => (string)file_get_contents($root . '/' . $p);

echo "=== Pickers ===\n";
foreach (['admin/purchases/bill_payments.php', 'admin/credit_notes/index.php'] as $f) {
    check(preg_match("/FROM `account_list`[^;]*AND type = 'Bank'/", $src($f)) === 1, "$f lists only Bank accounts");
}

echo "\n=== Services ===\n";
foreach (['src/Services/BillPaymentService.php', 'src/Services/CreditNoteService.php'] as $f) {
    check(preg_match("/id = \?[^;]*type = 'Bank'|type = 'Bank'[^;]*id = \?/", $src($f)) === 1
        || strpos($src($f), 'isBankAccount(') !== false, "$f checks the chosen account is a bank account");
}
echo "\nAll $passed checks passed.\n";
