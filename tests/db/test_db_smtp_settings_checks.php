<?php
/** Company email settings: a real port, a plain host name that is not on the server's own network, and nothing is saved when refused. */
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
    public function info($k = '') { return 'Test'; }
}
[$c, $db] = nv_fresh_db();
$svc = new \App\Services\TenantMailService($c, new SystemSettings());
$st = fn($p) => json_decode($svc->save($p), true)['status'] ?? '';
$host = fn() => (string)$c->query("SELECT smtp_host FROM tenants WHERE id = 1")->fetch_row()[0];
$ok = ['smtp_enabled' => '1', 'smtp_host' => 'mail.example.com', 'smtp_port' => '465', 'smtp_encryption' => 'ssl', 'smtp_user' => 'me@example.com', 'smtp_from_email' => 'me@example.com'];

check('good settings are saved', $st($ok) === 'success' && $host() === 'mail.example.com');
check('port 0, 70000 and text are refused', $st(['smtp_port' => '0'] + $ok) === 'failed' && $st(['smtp_port' => '70000'] + $ok) === 'failed' && $st(['smtp_port' => 'abc'] + $ok) === 'failed' && $st(['smtp_port' => '25e1'] + $ok) === 'failed');
check('a blank port falls back to the usual one', $st(['smtp_port' => '', 'smtp_host' => 'smtp.example.org'] + $ok) === 'success');
check('host with spaces or a scheme is refused', $st(['smtp_host' => 'mail example.com'] + $ok) === 'failed' && $st(['smtp_host' => 'smtp://mail.example.com'] + $ok) === 'failed' && $st(['smtp_host' => 'mail.example.com:465'] + $ok) === 'failed');
check('loopback and private addresses are refused', $st(['smtp_host' => '127.0.0.1'] + $ok) === 'failed' && $st(['smtp_host' => 'localhost'] + $ok) === 'failed' && $st(['smtp_host' => '10.0.0.5'] + $ok) === 'failed' && $st(['smtp_host' => '169.254.169.254'] + $ok) === 'failed');
check('refused saves leave the stored host alone', $host() === 'smtp.example.org');
check('disabling with no host is still fine', $st(['smtp_enabled' => '', 'smtp_host' => '', 'smtp_user' => ''] + $ok) === 'success');
exit($GLOBALS['nv_fail'] ? 1 : 0);
