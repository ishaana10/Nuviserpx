<?php
/** A workflow's "call a URL" action is checked when it is saved: a private or unusable address is refused up front, not saved and then failing on every run. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$svc = new \App\Services\IntegrationService($c, new SystemSettings());
$res = fn($j) => json_decode($j, true);
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM workflows")->fetch_row()[0];
$save = fn($url, $name = 'WF') => $res($svc->saveWorkflow(['name' => $name, 'trigger_event' => 'invoice.created', 'status' => 0, 'conditions' => '[]', 'actions' => json_encode([['type' => 'call_webhook', 'url' => $url]])]));

foreach (['http://127.0.0.1/hook', 'http://localhost/x', 'http://169.254.169.254/latest', 'http://10.0.0.5/x', 'ftp://example.com/x', 'not a url', ''] as $u) {
    $r = $save($u);
    check("refused: '$u'", ($r['status'] ?? '') === 'failed' && $n() === 0);
}
$r = $save('http://127.0.0.1/hook');
check('the message says why', str_contains($r['msg'] ?? '', 'private network'));
$r = $save('https://8.8.8.8/hook');
check('a public address is saved', ($r['status'] ?? '') === 'success' && $n() === 1);
$r = $save('{{callback_url}}', 'Templated');
check('an address filled in at run time is left for run time (it is checked again when it runs)', ($r['status'] ?? '') === 'success' && $n() === 2);
$r = $res($svc->saveWorkflow(['name' => 'Mail', 'trigger_event' => 'invoice.created', 'status' => 0, 'conditions' => '[]', 'actions' => json_encode([['type' => 'send_email', 'to' => 'a@b.com']])]));
check('other action types are not affected', ($r['status'] ?? '') === 'success' && $n() === 3);
exit($GLOBALS['nv_fail'] ? 1 : 0);
