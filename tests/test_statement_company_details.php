<?php
/** Customer statements carry the company's website, TIN, VAT number and "How to pay" bank details. Run: php tests/test_statement_company_details.php */
$root = dirname(__DIR__);
require_once "$root/vendor/autoload.php";
$passed = 0;
function check(bool $c, string $l): void { global $passed; if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } $passed++; echo "  ✓ $l\n"; }
$v = (string)file_get_contents("$root/admin/reports/customer_statements.php");
check(strpos($v, "['tin']") !== false && strpos($v, "['vat_no']") !== false, 'on-screen statement prints TIN and VAT number');
check(strpos($v, "['website']") !== false, 'on-screen statement prints the website');
check(strpos($v, "['bank_details']") !== false && strpos($v, 'How to pay') !== false, 'on-screen statement shows how to pay');
$p = (string)file_get_contents("$root/src/Support/StatementPdf.php");
check(strpos($p, "['bank_details']") !== false && strpos($p, 'How to pay') !== false, 'statement PDF shows how to pay');
$c = ['id' => 1, 'name' => 'X', 'code' => 'C', 'total' => 10.0, 'invoices' => [['id' => 1, 'invoice_no' => 'I1', 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-31', 'total' => 10.0, 'balance' => 10.0, 'bucket' => 'current', 'days' => 1]], 'current' => 10.0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'older' => 0];
$with = \App\Support\StatementPdf::render($c, '2026-12-04', ['name' => 'Demo', 'bank_details' => "Demo Bank\nAcct 000"], 'FJD ');
$without = \App\Support\StatementPdf::render($c, '2026-12-04', ['name' => 'Demo'], 'FJD ');
check(substr($with, 0, 5) === '%PDF-', 'PDF with bank details still renders');
check(strlen($with) > strlen($without), 'bank details add content to the PDF');
echo "\nAll $passed checks passed.\n";
