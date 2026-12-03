<?php
// Portal events: invoice issued, payment received, leave decided, payslip posted -> the right customer/employee, once.
require __DIR__ . '/_harness.php';
use App\Services\{InvoiceService, PaymentService, EmployeeService, NotificationService};

class SystemSettings {
    public static $own = 0;
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : ($k === 'type' ? 1 : null); }
    public function is_super_admin() { return true; }
    public function own_employee_id() { return self::$own; }
    public function employee_scope($m) { return null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
    public function currency_tag() { return 'FJD'; }
    public function tenant_branding() { return ['name' => 'Test Co', 'email' => '', 'phone' => '', 'address' => '', 'logo' => '']; }
    public function can_access($p) { return true; }
    public function info($k = '') { return ''; }
}
if (!defined('base_url')) define('base_url', 'http://localhost/');
$_SESSION['userdata'] = ['id' => 1, 'type' => 1, 'login_type' => 1];

[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("DELETE FROM account_list WHERE tenant_id = 1");
\App\Services\ChartProvisioner::provision($c, 1);
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha','a@x.fj','customer'),(2,1,'C2','Beta','b@x.fj','customer')");
foreach ([1] as $pid) { $c->query("INSERT INTO customer_portal_users (tenant_id,party_id,email,password,status) VALUES (1,$pid,'p$pid@x.fj','x',1)"); }
foreach ([9, 20, 21, 30] as $eid) { $c->query("INSERT INTO employee_portal_users (tenant_id,employee_id,email,password,status) VALUES (1,$eid,'e$eid@x.fj','x',1)"); }
$S = new SystemSettings();
$n = new NotificationService($c);
$ok = fn($j) => (json_decode($j, true)['status'] ?? '') === 'success';
$cnt = fn(string $aud, int $rid) => (int)$c->query("SELECT COUNT(*) FROM notifications WHERE tenant_id=1 AND audience='$aud' AND recipient_id=$rid")->fetch_row()[0];

// --- no portal account, no notice (they could never read it)
$n->invoiceIssued(1, 2, 88, 'INV-88', 10.0);
$n->paymentReceived(1, 2, 8, 'PAY-8', 10.0);
$n->leaveDecided(1, 55, 8, 'approved', '2026-01-01', '2026-01-01');
check('no customer account: no invoice/payment notice stored', $cnt('customer', 2) === 0);
check('no employee account: no leave notice stored', $cnt('employee', 55) === 0);
$c->query("UPDATE customer_portal_users SET status = 0 WHERE party_id = 1");
$n->invoiceIssued(1, 1, 89, 'INV-89', 10.0);
check('switched-off customer account: no notice', $cnt('customer', 1) === 0);
$c->query("UPDATE customer_portal_users SET status = 1 WHERE party_id = 1");

// --- currency shown in the payment notice
$n->paymentReceived(1, 1, 6, 'PAY-6', 500.0, 'USD');
check('payment notice names the currency paid', strpos($n->portalLatest('customer', 1, 1)[0]['message'], 'USD 500.00') !== false);
$c->query("DELETE FROM notifications WHERE audience='customer'");

// --- direct methods
$n->invoiceIssued(1, 1, 77, 'INV-77', 120.5);
$n->invoiceIssued(1, 1, 77, 'INV-77', 120.5);
check('invoiceIssued: one customer row, deduped', $cnt('customer', 1) === 1);
$row = $n->portalLatest('customer', 1, 1)[0];
check('invoiceIssued: title names the invoice and links to it', strpos($row['title'], 'INV-77') !== false && $row['link'] === './index.php?invoice_id=77');
$n->paymentReceived(1, 1, 5, 'PAY-5', 50.0);
$n->paymentReceived(1, 1, 5, 'PAY-5', 50.0);
check('paymentReceived: one row, deduped', $cnt('customer', 1) === 2);
$n->leaveDecided(1, 9, 3, 'approved', '2026-03-02', '2026-03-03');
$n->leaveDecided(1, 9, 3, 'approved', '2026-03-02', '2026-03-03');
$n->leaveDecided(1, 9, 3, 'pending', '2026-03-02', '2026-03-03');
check('leaveDecided: approved once, pending ignored', $cnt('employee', 9) === 1);
$n->leaveDecided(1, 9, 4, 'rejected', '2026-04-01', '2026-04-01');
check('leaveDecided: rejected is raised as a warning', $cnt('employee', 9) === 2 && $n->portalLatest('employee', 1, 9)[0]['severity'] === 'warning');

// --- payslipsPosted only notifies posted rows, once, for the right employee
$c->query("INSERT INTO employee_list (id,tenant_id,employee_code,firstname,lastname,date_of_joining,salary,status,delete_flag) VALUES (20,1,'P1','Pay','One','2025-01-01',1000,1,0),(21,1,'P2','Pay','Two','2025-01-01',1000,1,0)");
$c->query("INSERT INTO payroll_list (id,tenant_id,employee_id,salary_month,status,gross_salary,net_salary) VALUES (501,1,20,'2026-03','posted',1000,900),(502,1,21,'2026-03','pending_approval',1000,900)");
$n->payslipsPosted(1, [501, 502]);
$n->payslipsPosted(1, [501, 502]);
check('payslipsPosted: posted row notifies its employee once', $cnt('employee', 20) === 1);
check('payslipsPosted: a held (pending) payslip does not', $cnt('employee', 21) === 0);
check('payslipsPosted: link opens that payslip', $n->portalLatest('employee', 1, 20)[0]['link'] === './employee_payslips.php?id=501');
$n->payslipsPosted(2, [501]);
check('payslipsPosted: another tenant cannot trigger it', $cnt('employee', 20) === 1);

// --- through the services
$inv = new InvoiceService($c, $S); $pay = new PaymentService($c, $S); $emp = new EmployeeService($c, $S);
$line = ['item_name' => ['Work'], 'item_desc' => [''], 'item_qty' => [1], 'item_price' => [100], 'item_discount_pct' => [0], 'item_tax_rate' => [0]];
$base = ['party_id' => 1, 'invoice_date' => '2026-03-10', 'due_date' => '2026-04-09', 'tax_type' => 'exclusive', 'discount' => 0, 'subtotal' => 100, 'tax_amount' => 0, 'total' => 100];
$before = $cnt('customer', 1);
$r = json_decode($inv->saveInvoice($base + $line + ['status' => 'draft']), true);
check('draft invoice saves', ($r['status'] ?? '') === 'success');
check('a draft does not notify the customer', $cnt('customer', 1) === $before);
$id = (int)$r['id'];
check('issuing the draft notifies the customer once', $ok($inv->saveInvoice($base + $line + ['id' => $id, 'status' => 'unpaid'])) && $cnt('customer', 1) === $before + 1);
check('editing the issued invoice does not notify again', $ok($inv->saveInvoice($base + $line + ['id' => $id, 'status' => 'unpaid', 'notes' => 'x'])) && $cnt('customer', 1) === $before + 1);
check('the other customer was not notified', $cnt('customer', 2) === 0);
$r2 = json_decode($inv->saveInvoice($base + $line + ['status' => 'unpaid']), true);
check('a new invoice saved as unpaid notifies at once', $cnt('customer', 1) === $before + 2);

$bank = (int)$c->query("SELECT id FROM account_list WHERE tenant_id=1 AND code='1010'")->fetch_row()[0];
$b2 = $cnt('customer', 1);
$p = $pay->savePayment(['party_id' => 1, 'type' => 'receipt', 'bank_account_id' => $bank, 'payment_date' => '2026-03-12', 'amount' => 40, 'method' => 'cash', 'alloc' => [$id => 40], 'status' => 'posted']);
check('receipt saves', $ok($p));
check('recording a receipt notifies that customer', $cnt('customer', 1) === $b2 + 1);
check('other customer not notified of it', $cnt('customer', 2) === 0);

// leave decision
$c->query("INSERT INTO employee_list (id,tenant_id,employee_code,firstname,lastname,date_of_joining,salary,status,delete_flag) VALUES (30,1,'L1','Lea','V','2025-01-01',1000,1,0)");
$c->query("INSERT INTO leave_list (id,tenant_id,employee_id,leave_type,start_date,end_date,status,reason) VALUES (90,1,30,'casual','2026-03-02','2026-03-03','pending','x'),(91,1,30,'casual','2026-05-04','2026-05-04','pending','x')");
check('approve leave', $ok($emp->updateLeaveStatus(90, 'approved')));
check('reject leave', $ok($emp->updateLeaveStatus(91, 'rejected')));
check('employee told of both decisions', $cnt('employee', 30) === 2);
check('a refused decision (already decided) does not notify again', !$ok($emp->updateLeaveStatus(90, 'rejected')) && $cnt('employee', 30) === 2);

// a new invoice saved as cancelled, and an apostrophe in the number
$cc = $cnt('customer', 1);
$inv->saveInvoice($base + $line + ['status' => 'cancelled']);
check('a new invoice saved as cancelled does not notify', $cnt('customer', 1) === $cc);
$r3 = json_decode($inv->saveInvoice($base + $line + ['status' => 'unpaid', 'invoice_no' => "O'NEIL-7"]), true);
check('apostrophe invoice saves', ($r3['status'] ?? '') === 'success');
check('notice title shows the number as typed (no backslash)', strpos($n->portalLatest('customer', 1, 1)[0]['title'], "O'NEIL-7") !== false && strpos($n->portalLatest('customer', 1, 1)[0]['title'], '\\') === false);
// purge removes the dedupe key of a read row; editing the issued invoice must not announce it again
$c->query("UPDATE notifications SET read_at = NOW() - INTERVAL 100 DAY, created_at = NOW() - INTERVAL 100 DAY WHERE audience='customer'");
$n->purge(1, 90);
$after = $cnt('customer', 1);
check('purge cleared the old read customer rows', $after === 0);
check('editing an already-issued invoice after the purge does not announce it again', $ok($inv->saveInvoice($base + $line + ['id' => $id, 'status' => 'unpaid', 'notes' => 'again'])) && $cnt('customer', 1) === 0);
$c->query("INSERT INTO notifications (tenant_id,audience,recipient_id,type,severity,title,message,created_at) VALUES (1,'customer',1,'t','info','stale unread','m',NOW() - INTERVAL 200 DAY),(1,'customer',1,'t','info','fresh unread','m',NOW() - INTERVAL 10 DAY),(1,'staff',NULL,'t','info','old staff unread','m',NOW() - INTERVAL 200 DAY)");
$n->purge(1, 90);
check('purge drops portal notices unread for over 180 days, keeps recent ones and staff ones', $cnt('customer', 1) === 1 && (int)$c->query("SELECT COUNT(*) FROM notifications WHERE title='old staff unread'")->fetch_row()[0] === 1);

// payroll run approved -> the employees of the run are told once
$c->query("INSERT INTO payroll_list (id,tenant_id,employee_id,salary_month,status,gross_salary,net_salary,payroll_run_ref,created_by,pay_date) VALUES (601,1,20,'2026-04','pending_approval',1000,900,'RUN-X',2,'2026-04-30'),(602,1,21,'2026-04','pending_approval',1000,900,'RUN-X',2,'2026-04-30')");
$pa = new \App\Services\PayrollApprovalService($c, $S);
check('payroll run approves', $ok($pa->approveRun('RUN-X')));
check('approving the run tells each employee of the run once', $cnt('employee', 21) === 1 && $cnt('employee', 20) === 2);

// failure isolation: with the notifications table gone the business actions still succeed
$c->query('RENAME TABLE notifications TO notifications_off');
$c->query("INSERT INTO leave_list (id,tenant_id,employee_id,leave_type,start_date,end_date,status,reason) VALUES (92,1,30,'casual','2026-06-01','2026-06-01','pending','x')");
check('leave decision still succeeds when notifications fail', $ok($emp->updateLeaveStatus(92, 'approved')));
check('invoice save still succeeds when notifications fail', $ok($inv->saveInvoice($base + $line + ['status' => 'unpaid'])));
check('receipt still succeeds when notifications fail', $ok($pay->savePayment(['party_id' => 1, 'type' => 'receipt', 'bank_account_id' => $bank, 'payment_date' => '2026-03-13', 'amount' => 10, 'method' => 'cash', 'status' => 'posted'])));
nv_done();
