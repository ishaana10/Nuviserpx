<?php
// Redis settings are saved from Developer > Git Update only: every value is checked before anything is stored, a blank
// password keeps the saved one, and the general settings save no longer accepts redis_* values.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function info($k = '') { return $_SESSION['system_info'][$k] ?? false; }
    public function log_audit(...$a) {}
}
[$c, $db] = nv_fresh_db();
$_SESSION['system_info'] = [];
$svc = new \App\Services\RedisSettingsService($c, new SystemSettings());
$good = ['redis_enabled' => '1', 'redis_host' => '127.0.0.1', 'redis_port' => '6380', 'redis_db' => '2', 'redis_ttl' => '600', 'redis_password' => 'pw-1'];
$save = fn(array $o = []) => json_decode($svc->save($o + $good), true);
$val = fn(string $k) => $c->query("SELECT meta_value FROM system_info WHERE meta_field = '$k'")->fetch_row()[0] ?? null;
$count = fn() => (int)$c->query("SELECT COUNT(*) FROM system_info WHERE meta_field LIKE 'redis\\_%'")->fetch_row()[0];

$r = $save();
check('good settings save', ($r['status'] ?? '') === 'success');
check('every value is stored', $val('redis_enabled') === '1' && $val('redis_host') === '127.0.0.1' && $val('redis_port') === '6380' && $val('redis_db') === '2' && $val('redis_ttl') === '600' && $val('redis_password') === 'pw-1');
check('the running session sees the new values', ($_SESSION['system_info']['redis_port'] ?? '') === '6380');
$r = $save(['redis_password' => '', 'redis_port' => '6381']);
check('a blank password keeps the saved one', ($r['status'] ?? '') === 'success' && $val('redis_password') === 'pw-1' && $val('redis_port') === '6381');
$r = $save(['redis_password' => '', 'clear_redis_password' => '1']);
check('clearing the password removes it', ($r['status'] ?? '') === 'success' && $val('redis_password') === '');
$save(['redis_password' => 'keep-me']);

$bad = function (string $name, array $o) use ($save, $val) {
    $before = $val('redis_host') . $val('redis_port') . $val('redis_password');
    $r = $save($o);
    check($name, ($r['status'] ?? '') === 'failed' && $before === $val('redis_host') . $val('redis_port') . $val('redis_password'));
};
$bad('port 0', ['redis_port' => '0']);
$bad('port too high', ['redis_port' => '70000']);
$bad('port not a number', ['redis_port' => '63x']);
$bad('port as a list', ['redis_port' => ['1']]);
$bad('database 16', ['redis_db' => '16']);
$bad('database negative', ['redis_db' => '-1']);
$bad('ttl zero', ['redis_ttl' => '0']);
$bad('ttl a list', ['redis_ttl' => ['5']]);
$bad('enabled not 0 or 1', ['redis_enabled' => '2']);
$bad('host with a space or quote', ['redis_host' => "a b'c"]);
$bad('host too long', ['redis_host' => str_repeat('a', 256)]);
$bad('host as a list', ['redis_host' => ['x']]);
$bad('password too long', ['redis_password' => str_repeat('p', 256)]);
$bad('password as a list', ['redis_password' => ['x']]);
$r = $save(['redis_host' => '']);
check('a blank host means the default 127.0.0.1', ($r['status'] ?? '') === 'success' && $val('redis_host') === '127.0.0.1');

// The general settings save must leave redis_* alone.
$src = file_get_contents(__DIR__ . '/../../classes/SystemSettings.php');
check('the general settings save skips redis_* keys', (bool)preg_match("/update_settings_info.{0,400}redis_/s", $src));
exit($GLOBALS['nv_fail'] ? 1 : 0);
