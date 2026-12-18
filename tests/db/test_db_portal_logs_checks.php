<?php
// Customer portal activity log: a list as the customer id shows nothing (it used to show customer 1's log), and the
// browser error logger refuses lists instead of storing the text "Array".
require __DIR__ . '/_harness.php';
if (!defined('base_url')) define('base_url', 'http://localhost/');
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($field = '') { return null; }
    public function is_super_admin() { return false; }
    public function log_audit($a, $m, $d = '') {}
    public function set_flashdata($f = '', $v = '') {}
    public function can_access($p) { return true; }
    public function info($k = '') { return ''; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha','a@x.fj','customer')");
$c->query("INSERT INTO customer_portal_logs (tenant_id, party_id, portal_user_id, action, details) VALUES (1, 1, 0, 'login', 'x')");
$svc = new \App\Services\CustomerPortalService($c, new SystemSettings());
$_POST = ['party_id' => '1'];
$n = count(json_decode($svc->get_portal_logs(), true)['data'] ?? []);
check('a real customer id shows that customer\'s log', $n === 1);
$_POST = ['party_id' => ['2']];
$n = count(json_decode($svc->get_portal_logs(), true)['data'] ?? []);
check('a list as the customer id shows nothing', $n === 0);
$src = file_get_contents(__DIR__ . '/../../classes/Master.php');
check('the browser error logger refuses lists', (bool)preg_match('/function log_js_error\(\)\s*\{\s*if \(\(\$bad = \$this->listInPost\(/', $src));
exit($GLOBALS['nv_fail'] ? 1 : 0);
