<?php
/** Webhook retries, a workflow's email address and the payment-reminder days are checked when saved, not silently changed. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
}
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$S = new SystemSettings();
$svc = new \App\Services\IntegrationService($c, $S);
$j = fn($s) => json_decode($s, true);
$wh = fn(array $o) => $j($svc->saveWebhook($o + ['name' => 'Hook', 'event' => 'invoice.created', 'target_url' => 'https://8.8.8.8/h', 'status' => 1]));
$whn = fn() => (int)$c->query("SELECT COUNT(*) FROM webhooks")->fetch_row()[0];
$retries = fn() => (int)$c->query("SELECT max_retries FROM webhooks ORDER BY id DESC LIMIT 1")->fetch_row()[0];
check('a blank retries box means the default of 5, not 0', ($wh(['max_retries' => ''])['status'] ?? '') === 'success' && $retries() === 5);
check('a chosen 3 is kept', ($wh(['max_retries' => '3'])['status'] ?? '') === 'success' && $retries() === 3);
$before = $whn();
check('retries of text are refused', ($wh(['max_retries' => 'many'])['status'] ?? '') === 'failed' && $whn() === $before);
check('retries of 1e1 are refused', ($wh(['max_retries' => '1e1'])['status'] ?? '') === 'failed' && $whn() === $before);
check('retries above 10 are refused, not trimmed', ($wh(['max_retries' => '99'])['status'] ?? '') === 'failed' && $whn() === $before);
check('negative retries are refused', ($wh(['max_retries' => '-2'])['status'] ?? '') === 'failed' && $whn() === $before);

$wf = fn($to) => $j($svc->saveWorkflow(['name' => 'Mail ' . uniqid(), 'trigger_event' => 'invoice.created', 'status' => 0, 'conditions' => '[]', 'actions' => json_encode([['type' => 'send_email', 'to' => $to]])]));
$wfn = fn() => (int)$c->query("SELECT COUNT(*) FROM workflows")->fetch_row()[0];
check('a good address is saved', ($wf('a@b.com')['status'] ?? '') === 'success' && $wfn() === 1);
check('a blank address (uses the customer) is saved', ($wf('')['status'] ?? '') === 'success' && $wfn() === 2);
check('an address filled in at run time is saved', ($wf('{{party_email}}')['status'] ?? '') === 'success' && $wfn() === 3);
check('a bad address is refused', ($wf('not-an-email')['status'] ?? '') === 'failed' && $wfn() === 3);

$rem = new \App\Services\PaymentReminderService($c, $S);
$rs = fn(string $st) => $j($rem->saveSettings(['enabled' => 1, 'stages' => $st]));
check('good days are saved', ($rs('3, 10, 20')['status'] ?? '') === 'success');
check('a day that is not a number is refused, not dropped', ($rs('3, ten, 20')['status'] ?? '') === 'failed');
check('a day above 365 is refused', ($rs('3, 400')['status'] ?? '') === 'failed');
check('more than six days are refused, not cut', ($rs('1,2,3,4,5,6,7')['status'] ?? '') === 'failed');
check('repeating a day is fine', ($rs('3, 3, 10')['status'] ?? '') === 'success');
exit($GLOBALS['nv_fail'] ? 1 : 0);
