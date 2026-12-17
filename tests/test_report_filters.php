<?php
// Report date filters: a list or an impossible date in the address falls back to the default.
echo "=== TEST: report filters ===\n";
require_once __DIR__ . '/../src/Services/LedgerService.php';
require_once __DIR__ . '/../admin/reports/_kit.php';

$fails = 0;
function check($name, $ok)
{
    global $fails;
    echo ($ok ? "  ✓ " : "  ✗ FAILED: ") . $name . "\n";
    if (!$ok) {
        $fails++;
    }
}
$fb = '2026-01-01';
check('real date kept', nvr_date('2026-02-28', $fb) === '2026-02-28');
check('leap day kept', nvr_date('2028-02-29', $fb) === '2028-02-29');
check('31 February falls back', nvr_date('2026-02-31', $fb) === $fb);
check('29 Feb in a non-leap year falls back', nvr_date('2027-02-29', $fb) === $fb);
check('month 13 falls back', nvr_date('2026-13-01', $fb) === $fb);
check('text falls back', nvr_date('yesterday', $fb) === $fb);
check('null falls back', nvr_date(null, $fb) === $fb);
$r = null;
try {
    $r = nvr_date(['2026-02-01'], $fb);
} catch (\Throwable $e) {
    $r = 'threw';
}
check('a list falls back instead of crashing', $r === $fb);

// Pages that read ids and text from the address must not cast a list to 1 or pass it to string functions.
$pages = ['admin/journals/manage_journal.php', 'admin/journals/view_details.php', 'admin/accounts/view_account.php',
    'admin/payments/manage_payment.php', 'admin/developer/portal_preview.php', 'admin/reports/customer_statements.php',
    'admin/reports/customer_statement_pdf.php'];
foreach ($pages as $f) {
    $code = file_get_contents(__DIR__ . '/../' . $f);
    check("$f does not cast a GET value straight to int", !preg_match('/\(int\)\s*\$_GET/', $code));
}
foreach (['admin/reports/payroll_accounting.php', 'admin/accounts/index.php', 'admin/sales_orders/manage_order.php', 'admin/payroll/export.php'] as $f) {
    check("$f checks the filter is text", str_contains(file_get_contents(__DIR__ . '/../' . $f), 'is_string($_GET['));
}
foreach (['admin/leaves/balances.php', 'admin/budgets/index.php', 'admin/purchases/wht_report.php'] as $f) {
    check("$f checks dates with the real-date helper", str_contains(file_get_contents(__DIR__ . '/../' . $f), 'cleanDate('));
}
exit($fails ? 1 : 0);
