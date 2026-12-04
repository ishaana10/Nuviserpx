<?php
/** Customer-facing emails describe the company from its own profile, never the platform's name and email. Run: php tests/test_company_profile_in_emails.php */
require_once(__DIR__ . '/../vendor/autoload.php');
use App\Support\TenantDocFormat as T;
$passed = 0;
function check(bool $c, string $l): void { global $passed; if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } $passed++; echo "  ✓ $l\n"; }
$brand = ['name' => 'Demo Co', 'email' => 'accounts@demo.fj', 'phone' => '+679 111', 'address' => '1 Main St', 'website' => 'demo.fj', 'tin' => '1', 'vat_no' => '2', 'bank_details' => 'BSP 123', 'logo' => ''];
$i = T::emailInfo($brand, 'FJD', '(FJD)');
check($i['name'] === 'Demo Co' && $i['email'] === 'accounts@demo.fj' && $i['phone'] === '+679 111', 'name, email and phone come from the company profile');
check($i['currency_code'] === 'FJD' && $i['currency'] === '(FJD)', 'the company currency is carried so amounts are labelled');
check(T::emailInfo(['name' => '', 'email' => '', 'phone' => '', 'address' => '', 'website' => '', 'tin' => '', 'vat_no' => '', 'bank_details' => '', 'logo' => ''], 'FJD', '')['name'] === '', 'a blank profile stays blank (no platform name is borrowed)');

echo "\n=== Services use it ===\n";
$root = dirname(__DIR__);
foreach (['InvoiceService', 'PaymentService', 'PayrollService', 'PaymentReminderService', 'DeliveryService'] as $s) {
    $src = (string)file_get_contents("$root/src/Services/$s.php");
    check(strpos($src, "info('name')") === false && strpos($src, "info('email')") === false, "$s no longer uses the platform name/email");
    check(strpos($src, 'TenantDocFormat::emailInfo(') !== false, "$s builds email details from the company profile");
}
$st = (string)file_get_contents("$root/src/Services/CustomerStatementService.php");
check(strpos($st, "info('name')") === false && strpos($st, "info('email')") === false, 'CustomerStatementService no longer falls back to the platform name/email');
echo "\nAll $passed checks passed.\n";
