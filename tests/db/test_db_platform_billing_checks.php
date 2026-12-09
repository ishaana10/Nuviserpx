<?php
// Platform billing forms: real dates, plain numbers, listed product, no silent trimming.
require __DIR__ . '/_harness.php';

class SystemSettings {
    public static int $type = 1;
    public static int $tenant = 2;
    public function active_tenant_id() { return (int)($_SESSION['userdata']['active_tenant_id'] ?? self::$tenant); }   // the developer is "in" tenant 2
    public function userdata($k = '') { return $k === 'id' ? 1 : ($k === 'type' ? self::$type : null); }
    public function is_super_admin() { return self::$type === 1; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
    public function currency_tag() { return 'FJD'; }
    public function tenant_branding() { return ['name' => 'Owner Co', 'email' => '', 'phone' => '', 'address' => '', 'logo' => '']; }
}
$_SESSION['userdata'] = ['id' => 1, 'type' => 1];
use App\Services\PlatformBillingService;

[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1, 'Test', 'User', 'tester', 'x')");
$c->query("INSERT INTO tenants (id, tenant_code, name, email, address) VALUES (2, 'T2', 'Second Co', 't2@x.fj', '1 Main St')");
$c->query("DELETE FROM account_list WHERE tenant_id = 1");   // the bare test chart has no real account types
\App\Services\ChartProvisioner::provision($c, 1);
$svc = new PlatformBillingService($c, new SystemSettings());
$res = fn($j) => json_decode($j, true);
$post = ['tenant_id' => 2, 'product_code' => 'medcarex', 'issue_date' => '2026-11-19', 'tax_rate' => '12.5', 'description' => ['Subscription'], 'qty' => ['1'], 'unit_price' => ['100']];
$cnt = fn() => (int)$c->query("SELECT COUNT(*) FROM invoice_list WHERE tenant_id = 1")->fetch_row()[0];
$ci = fn(array $o) => $res($svc->createInvoice($o + $post))['status'] ?? '';
check('a good invoice is created', $ci([]) === 'success' && $cnt() === 1);
check('an issue date of 31 April is refused', $ci(['issue_date' => '2026-04-31']) === 'failed' && $cnt() === 1);
check('a due date of 30 Feb is refused', $ci(['due_date' => '2027-02-30']) === 'failed' && $cnt() === 1);
check('a due date before the issue date is refused', $ci(['due_date' => '2026-11-01']) === 'failed' && $cnt() === 1);
check('a quantity of 1e3 is refused', $ci(['qty' => ['1e3']]) === 'failed' && $cnt() === 1);
check('a quantity of text is refused, not dropped', $ci(['description' => ['Subscription', 'Setup'], 'qty' => ['1', 'two'], 'unit_price' => ['100', '50']]) === 'failed' && $cnt() === 1);
check('a price of text is refused', $ci(['unit_price' => ['lots']]) === 'failed' && $cnt() === 1);
check('a negative price is refused', $ci(['unit_price' => ['-100']]) === 'failed' && $cnt() === 1);
check('a tax rate of 150 is refused, not trimmed', $ci(['tax_rate' => '150']) === 'failed' && $cnt() === 1);
check('a tax rate of text is refused', $ci(['tax_rate' => 'twelve']) === 'failed' && $cnt() === 1);
check('an unlisted product is refused, not turned into ERPX', $ci(['product_code' => 'bogus']) === 'failed' && $cnt() === 1);
check('blank rows are still ignored', $ci(['description' => ['Subscription', ''], 'qty' => ['1', ''], 'unit_price' => ['100', '']]) === 'success' && $cnt() === 2);
$rows = $svc->rows(2);
$lid = (int)$rows[0]['id'];
$bank = (int)$c->query("SELECT id FROM account_list WHERE tenant_id = 1 AND delete_flag = 0 AND (type = 'Bank' OR name LIKE '%bank%' OR name LIKE '%cash%') LIMIT 1")->fetch_row()[0];
$paid = fn() => (float)$c->query("SELECT SUM(paid_amount) FROM invoice_list WHERE tenant_id = 1")->fetch_row()[0];
$rp = fn(array $o) => $res($svc->recordPayment($o + ['invoice_id' => $lid, 'amount' => '10', 'bank_account_id' => $bank]))['status'] ?? '';
check('a payment dated 31 April is refused', $rp(['pay_date' => '2026-04-31']) === 'failed' && $paid() === 0.0);
check('a payment of 1e1 is refused', $rp(['amount' => '1e1']) === 'failed' && $paid() === 0.0);
check('a payment of text is refused', $rp(['amount' => 'ten']) === 'failed' && $paid() === 0.0);
check('a good payment is recorded', $rp(['pay_date' => '2026-11-20']) === 'success' && $paid() === 10.0);
check('the payment keeps the date that was entered', (string)$c->query("SELECT payment_date FROM payment_list WHERE tenant_id = 1 ORDER BY id DESC LIMIT 1")->fetch_row()[0] === '2026-11-20');
exit($GLOBALS['nv_fail'] ? 1 : 0);
