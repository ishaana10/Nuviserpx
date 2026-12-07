<?php
/** Webhooks and workflow steps may not be pointed at the server's own network. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function can_access($p) { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$svc = new \App\Services\IntegrationService($c, new SystemSettings());
$event = 'invoice.created';
$save = fn($url) => json_decode($svc->saveWebhook(['name' => 'h', 'event' => $event, 'target_url' => $url]), true);
$count = fn() => (int)$c->query("SELECT COUNT(*) FROM webhooks")->fetch_row()[0];

foreach (['http://127.0.0.1/hook', 'http://localhost:3306/', 'http://169.254.169.254/latest/meta-data/', 'http://10.0.0.5/x', 'http://[::1]/x', 'http://user:pw@8.8.8.8/x', 'ftp://8.8.8.8/x'] as $u) {
    $r = $save($u);
    check("saving $u is refused", $r['status'] === 'failed' && $count() === 0);
}
$r = $save('https://8.8.8.8/hook');
check('a public address is still accepted', $r['status'] === 'success' && $count() === 1);

$c->query("INSERT INTO webhooks (tenant_id,name,event,target_url,secret_token,status,max_retries,created_by) VALUES (1,'old','$event','http://127.0.0.1/old','s',1,0,1)");
$wid = (int)$c->insert_id;
$wh = new \App\Services\WebhookService($c);
$out = json_encode($wh->sendTest($wid, 1));
check('a test to an address already saved as internal does not succeed', stripos($out, 'success') === false || stripos($out, '"failed"') !== false);
$d = $c->query("SELECT status, response_code, error FROM webhook_deliveries ORDER BY id DESC LIMIT 1");
$row = $d ? $d->fetch_assoc() : null;
check('and the delivery log says why', $row && stripos(($row['error'] ?? ''), 'private network') !== false);
