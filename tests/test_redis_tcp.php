<?php
/**
 * Redis is reached over TCP with a password (host, port, database and password from System Settings): there is no
 * socket file, no ~/.redis.on start flag and no background watcher any more. Run: php tests/test_redis_tcp.php
 */
require_once(__DIR__ . '/../vendor/autoload.php');
$fail = 0;
function check($name, $ok) { global $fail; echo ($ok ? 'PASS' : 'FAIL') . " - $name\n"; if (!$ok) $fail++; }
class SystemSettings { public $v = []; public function info($k = '') { return $this->v[$k] ?? false; } }
$root = dirname(__DIR__);

// A tiny stand-in for a password-protected Redis server (answers AUTH, SELECT, PING, INFO, KEYS, TTL, DBSIZE, FLUSHDB, SETEX, GET, DEL).
$server = sys_get_temp_dir() . '/nvfakeredis_' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($server, <<<'PHP'
<?php
$srv = stream_socket_server('tcp://127.0.0.1:' . $argv[1], $en, $es); $pass = $argv[2];
$store = []; $clients = []; $authed = [];
$reply = function ($c, $s) { fwrite($c, $s); };
while (true) {
    $read = array_merge([$srv], $clients); $w = $x = null;
    if (@stream_select($read, $w, $x, 30) === false || !$read) break;
    foreach ($read as $c) {
        if ($c === $srv) { $n = stream_socket_accept($srv); $clients[(int)$n] = $n; $authed[(int)$n] = false; continue; }
        $id = (int)$c;
        $line = fgets($c);
        if ($line === false) { fclose($c); unset($clients[$id], $authed[$id]); continue; }
        $line = rtrim($line, "\r\n");
        if ($line === '') continue;
        if ($line[0] === '*') {
            $n = (int)substr($line, 1); $args = [];
            for ($i = 0; $i < $n; $i++) { fgets($c); $args[] = rtrim((string)fgets($c), "\r\n"); }
        } else { $args = explode(' ', $line); }
        $cmd = strtoupper($args[0]);
        if ($cmd === 'AUTH') { $authed[$id] = (($args[1] ?? '') === $pass); $reply($c, $authed[$id] ? "+OK\r\n" : "-WRONGPASS invalid username-password pair or user is disabled.\r\n"); continue; }
        if (!$authed[$id] && $pass !== '') { $reply($c, "-NOAUTH Authentication required.\r\n"); continue; }
        switch ($cmd) {
            case 'PING': $reply($c, "+PONG\r\n"); break;
            case 'SELECT': $reply($c, "+OK\r\n"); break;
            case 'INFO': $b = "# Server\r\nredis_version:7.2.0\r\nused_memory_human:1.00M\r\nconnected_clients:1\r\n"; $reply($c, '$' . strlen($b) . "\r\n$b\r\n"); break;
            case 'KEYS': $o = '*' . count($store) . "\r\n"; foreach (array_keys($store) as $k) $o .= '$' . strlen($k) . "\r\n$k\r\n"; $reply($c, $o); break;
            case 'TTL': $reply($c, ":100\r\n"); break;
            case 'SETEX': $store[$args[1]] = $args[3] ?? ''; $reply($c, "+OK\r\n"); break;
            case 'SET': $store[$args[1]] = $args[2] ?? ''; $reply($c, "+OK\r\n"); break;
            case 'GET': if (isset($store[$args[1]])) { $v = $store[$args[1]]; $reply($c, '$' . strlen($v) . "\r\n$v\r\n"); } else $reply($c, "$-1\r\n"); break;
            case 'DEL': $had = isset($store[$args[1]]); unset($store[$args[1]]); $reply($c, ':' . ($had ? 1 : 0) . "\r\n"); break;
            case 'FLUSHDB': $store = []; $reply($c, "+OK\r\n"); break;
            default: $reply($c, "+OK\r\n");
        }
    }
}
PHP);
$port = random_int(40000, 59000);
$proc = proc_open([PHP_BINARY, $server, (string)$port, 's3cret-pass'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 40; $i++) { $t = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.2); if ($t) { fclose($t); break; } usleep(100000); }

$mk = function (array $v) { $s = new SystemSettings(); $s->v = $v; return new \App\Services\RedisCacheService($s); };
$good = ['redis_host' => '127.0.0.1', 'redis_port' => (string)$port, 'redis_password' => 's3cret-pass', 'redis_db' => '0'];

$cfg = \App\Services\RedisCacheService::config((function () { $s = new SystemSettings(); return $s; })());
check('with nothing saved it points at 127.0.0.1:6379, database 0, no password', $cfg === ['host' => '127.0.0.1', 'port' => 6379, 'password' => '', 'db' => 0]);
$s2 = new SystemSettings(); $s2->v = ['redis_host' => ' 10.0.0.5 ', 'redis_port' => '54445', 'redis_password' => 'pw', 'redis_db' => '3'];
check('host, port, password and database come from the saved settings', \App\Services\RedisCacheService::config($s2) === ['host' => '10.0.0.5', 'port' => 54445, 'password' => 'pw', 'db' => 3]);
$s3 = new SystemSettings(); $s3->v = ['redis_port' => 'abc', 'redis_db' => '99'];
check('a port or database that is not a sensible number falls back to the default', \App\Services\RedisCacheService::config($s3)['port'] === 6379 && \App\Services\RedisCacheService::config($s3)['db'] === 0);

$ok = $mk($good);
check('the right password connects', $ok->isConnected());
check('ping answers once connected', $ok->ping()['success'] === true);
check('a write and read round trip works', !extension_loaded('redis') || $ok->set('nuvis:t1', ['a' => 1], 30) === true && $ok->get('nuvis:t1') === ['a' => 1]);
$st = $ok->getStatus();
check('status reports the TCP host and port and that a password is set, never the password itself',
    ($st['scheme'] ?? '') === 'tcp' && ($st['host'] ?? '') === '127.0.0.1' && ($st['port'] ?? 0) === $port && ($st['has_password'] ?? null) === true
    && strpos(json_encode($st), 's3cret-pass') === false);
check('status has no socket or start-flag fields', !array_key_exists('socket_path', $st) && !array_key_exists('flag_path', $st) && !array_key_exists('auto', $st));
check('flush clears the cache database', $ok->flush() === true && (!extension_loaded('redis') || $ok->get('nuvis:t1') === null));

$wrong = $mk(['redis_password' => 'nope'] + $good);
check('a wrong password does not connect and says the password is the problem', !$wrong->isConnected() && stripos($wrong->getStatus()['error'] ?? '', 'password') !== false);
$none = $mk(['redis_password' => ''] + $good);
check('a missing password on a password-protected server says the password is the problem', !$none->isConnected() && stripos($none->getStatus()['error'] ?? '', 'password') !== false);
$closed = $mk(['redis_port' => '1'] + $good);
check('a closed port says nothing is answering at host:port', !$closed->isConnected() && strpos($closed->getStatus()['error'] ?? '', '127.0.0.1:1') !== false);
check('a failed ping explains why instead of a bare "unable to connect"', stripos($wrong->ping()['message'] ?? '', 'password') !== false);

$svc = file_get_contents("$root/src/Services/RedisCacheService.php");
check('the old A2 socket and start-flag code is gone', strpos($svc, '.redis.on') === false && strpos($svc, 'redis.sock') === false && strpos($svc, 'touchStartFlag') === false && strpos($svc, 'startDaemon') === false);
check('the background watcher is gone', !is_file("$root/src/Services/RedisWatch.php") && strpos(file_get_contents("$root/config.php"), 'RedisWatch') === false);
check('the start-daemon action is gone', strpos(file_get_contents("$root/classes/Master.php"), 'start_redis_daemon') === false && strpos(file_get_contents("$root/src/Support/Permissions.php"), 'start_redis_daemon') === false);
$ui = file_get_contents("$root/admin/developer/git_update.php");
check('the Developer tab no longer talks about the A2 start flag', strpos($ui, '.redis.on') === false && strpos($ui, 'triggerStartRedisDaemon') === false && strpos($ui, 'setRedisAuto') === false);

proc_terminate($proc); @unlink($server);
exit($fail ? 1 : 0);
