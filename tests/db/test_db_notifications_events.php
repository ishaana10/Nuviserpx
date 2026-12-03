<?php
// Notification events: login hooks and the daily checks (overdue/due-soon invoices, plan alerts, pending updates).
require __DIR__ . '/_harness.php';
use App\Services\NotificationService;

[$c, $db] = nv_fresh_db();
$c->query('SET FOREIGN_KEY_CHECKS=0');
$n = new NotificationService($c);
$count = fn(string $where) => (int)$c->query("SELECT COUNT(*) FROM notifications WHERE $where")->fetch_row()[0];

// ---- login hooks
$n->loginSucceeded(1, 7, "o'brien <b>", '10.0.0.5');
check('successful login: one personal row for that user', $count("tenant_id=1 AND user_id=7 AND type='login'") === 1);
check('successful login: one admin row', $count("tenant_id=1 AND user_id IS NULL AND type='login_admin'") === 1);
check('admin row names the user and IP, stored raw', $count("user_id IS NULL AND message LIKE '%o''brien <b>%' AND message LIKE '%10.0.0.5%'") === 1);
check('a plain user sees only their own login', $n->unreadCount(1, 7, false) === 1 && $n->unreadCount(1, 8, false) === 0);

$n->loginFailed(1, 21, 'bob', '10.0.0.9');
check('failed login: one admin-only warning', $count("tenant_id=1 AND user_id IS NULL AND type='login_failed' AND severity='warning'") === 1);
$n->loginFailed(1, 21, 'bob', '10.0.0.9');
$n->loginFailed(1, 21, 'bob', '10.0.0.10');
check('repeated failures for one account in the same hour make one alert', $count("type='login_failed'") === 1);
$n->loginFailed(1, 22, 'alice', '10.0.0.9');
check('a different account gets its own alert', $count("type='login_failed'") === 2);
$before = $count('1=1');
$n->loginFailed(0, 0, 'ghost', '10.0.0.9');
check('failed login with no tenant is skipped', $count('1=1') === $before);
check('no row ever has tenant 0', $count('tenant_id = 0') === 0);

// ---- invoices
$today = date('Y-m-d');
$ins = function (int $tenant, string $no, string $status, string $due, float $bal) use ($c) {
    $st = $c->prepare("INSERT INTO invoice_list (tenant_id, invoice_no, party_id, invoice_date, due_date, total, balance, status) VALUES (?,?,1,CURDATE(),?,100,?,?)");
    $st->bind_param('issds', $tenant, $no, $due, $bal, $status);
    $st->execute();
    return (int)$c->insert_id;
};
$over   = $ins(1, 'INV-OVER', 'unpaid', date('Y-m-d', strtotime('-5 days')), 100.0);
$part   = $ins(1, 'INV-PART', 'partially_paid', date('Y-m-d', strtotime('-1 day')), 40.0);
$soon   = $ins(1, 'INV-SOON', 'unpaid', date('Y-m-d', strtotime('+2 days')), 100.0);
$later  = $ins(1, 'INV-LATER', 'unpaid', date('Y-m-d', strtotime('+10 days')), 100.0);
$paid   = $ins(1, 'INV-PAID', 'paid', date('Y-m-d', strtotime('-5 days')), 0.0);
$canc   = $ins(1, 'INV-CANC', 'cancelled', date('Y-m-d', strtotime('-5 days')), 100.0);
$draft  = $ins(1, 'INV-DRAFT', 'draft', date('Y-m-d', strtotime('-5 days')), 100.0);
$zero   = $ins(1, 'INV-ZERO', 'partially_paid', date('Y-m-d', strtotime('-5 days')), 0.0);
$other  = $ins(2, 'INV-T2', 'unpaid', date('Y-m-d', strtotime('-5 days')), 100.0);

$n->runDailyChecks(1);
check('overdue invoice alerted (danger)', $count("tenant_id=1 AND dedupe_key='inv-overdue:$over' AND severity='danger'") === 1);
check('overdue partially paid invoice alerted', $count("tenant_id=1 AND dedupe_key='inv-overdue:$part'") === 1);
check('due within 3 days alerted (warning)', $count("tenant_id=1 AND dedupe_key LIKE 'inv-due:$soon:%' AND severity='warning'") === 1);
check('invoice due in 10 days not alerted', $count("dedupe_key LIKE 'inv-%:$later:%'") === 0);
check('paid, cancelled, draft and zero-balance invoices not alerted', $count("dedupe_key LIKE 'inv-%:$paid:%' OR dedupe_key LIKE 'inv-%:$canc:%' OR dedupe_key LIKE 'inv-%:$draft:%' OR dedupe_key LIKE 'inv-%:$zero:%'") === 0);
check("another tenant's invoice is not alerted for this tenant", $count("tenant_id=1 AND dedupe_key LIKE 'inv-%:$other:%'") === 0 && $count("tenant_id=2") === 0);
check('alert links to the invoice', $count("dedupe_key='inv-overdue:$over' AND link LIKE '%invoices/view&id=$over'") === 1);
check('invoice alerts are admin-only', $count("dedupe_key LIKE 'inv-%' AND user_id IS NOT NULL") === 0);

$total = $count("tenant_id=1");
$n->runDailyChecks(1);
$n->runDailyChecks(1);
check('running the daily check again the same day adds nothing', $count("tenant_id=1") === $total);

// the same invoices must not raise new alerts on later days, even once the alerts have been read
$c->query("UPDATE notifications SET read_at = NOW() WHERE tenant_id = 1");
$total = $count("tenant_id=1 AND type LIKE 'invoice_%'");
foreach ([1, 2, 3] as $d) {
    $c->query("DELETE FROM notifications WHERE tenant_id = 1 AND dedupe_key LIKE 'daily-check:%'");   // as if a new day started
    $n->runDailyChecks(1);
}
check('later days do not re-alert the same overdue/due-soon invoices', $count("tenant_id=1 AND type LIKE 'invoice_%'") === $total && $count("tenant_id=1 AND type LIKE 'invoice_%' AND read_at IS NULL") === 0);
$late = $ins(1, 'INV-NEWLY-LATE', 'unpaid', date('Y-m-d', strtotime('-1 day')), 50.0);
$c->query("DELETE FROM notifications WHERE tenant_id = 1 AND dedupe_key LIKE 'daily-check:%'");
$n->runDailyChecks(1);
check('an invoice that becomes overdue later is alerted once', $count("tenant_id=1 AND dedupe_key='inv-overdue:$late'") === 1);

// ---- plan status
$c->query("UPDATE tenants SET plan_status='past_due' WHERE id=1");
$c->query("DELETE FROM notifications WHERE dedupe_key = 'daily-check:$today' AND tenant_id = 1");   // allow a second run today
$n->runDailyChecks(1);
$c->query("DELETE FROM notifications WHERE dedupe_key = 'daily-check:$today' AND tenant_id = 1");
$n->runDailyChecks(1);
check('plan past due raises one danger alert (not one per run)', $count("tenant_id=1 AND type='plan' AND severity='danger'") === 1);

// ---- daily marker makes the second run cheap and also purges old read rows
$c->query("INSERT INTO notifications (tenant_id,user_id,type,severity,title,message,created_at,read_at) VALUES (1,NULL,'t','info','ancient','m',NOW() - INTERVAL 120 DAY, NOW() - INTERVAL 119 DAY)");
$c->query("DELETE FROM notifications WHERE dedupe_key = 'daily-check:$today' AND tenant_id = 1");
$n->runDailyChecks(1);
check('daily check purges old read notifications', $count("title='ancient'") === 0);

// ---- wiring in Login.php
$login = file_get_contents(base_app . 'classes/Login.php');
check('Login.php raises success, failure and lockout notifications', substr_count($login, 'loginSucceeded(') === 1 && substr_count($login, 'loginFailed(') === 2);
check("failure alerts use the account's own id and spelling, not what was typed (accent/case variants share one alert)", substr_count($login, "\$res['username']") >= 2 && strpos($login, 'loginFailed($nv_tenant, $nv_uid') !== false && strpos($login, 'function accountOfUsername') !== false);
check('a notification error is caught and cannot block sign-in', strpos($login, 'catch(\\Throwable $e)') !== false && strpos($login, 'function notifyBell') !== false);

nv_done();
