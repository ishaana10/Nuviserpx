<?php
/** The server only calls out to public addresses: no loopback, private, link-local or metadata hosts, however they are written. Run: php tests/test_url_guard.php */
require dirname(__DIR__) . '/vendor/autoload.php';
use App\Support\UrlGuard;
function check(bool $c, string $l): void { if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } echo "  ✓ $l\n"; }
$dns = ['hooks.example.com' => ['93.184.216.34'], 'rebind.example.com' => ['93.184.216.34', '10.0.0.7'], 'internal.example.com' => ['192.168.1.20'], 'v6.example.com' => ['2606:2800:220:1:248:1893:25c8:1946'], 'gone.example.com' => []];
$res = fn(string $h) => $dns[$h] ?? [];

check(UrlGuard::problem('https://hooks.example.com/in', $res) === null, 'a public https address is allowed');
check(UrlGuard::problem('http://hooks.example.com:8080/in?x=1', $res) === null, 'a public http address with a port is allowed');
check(UrlGuard::problem('https://93.184.216.34/in', $res) === null, 'a public IP address is allowed');
check(UrlGuard::problem('https://v6.example.com/in', $res) === null, 'a public IPv6 address is allowed');
foreach (['http://127.0.0.1/x', 'http://127.1/x', 'http://localhost/x', 'http://LOCALHOST:3306/', 'http://app.localhost/x', 'http://0.0.0.0/x', 'http://10.1.2.3/x', 'http://172.16.0.9/x', 'http://192.168.0.1/x', 'http://169.254.169.254/latest/meta-data', 'http://100.64.0.1/x', 'http://[::1]/x', 'http://[fe80::1]/x', 'http://[fd00::1]/x', 'http://[::ffff:127.0.0.1]/x', 'http://2130706433/x', 'http://0x7f000001/x', 'http://017700000001/x'] as $u) {
    check(UrlGuard::problem($u, $res) !== null, "refused: $u");
}
check(UrlGuard::problem('https://internal.example.com/x', $res) !== null, 'a name that resolves to a private address is refused');
check(UrlGuard::problem('https://rebind.example.com/x', $res) !== null, 'a name with even one private address is refused');
check(UrlGuard::problem('https://gone.example.com/x', $res) !== null, 'a name that does not resolve is refused');
check(UrlGuard::problem('ftp://hooks.example.com/x', $res) !== null && UrlGuard::problem('file:///etc/passwd', $res) !== null && UrlGuard::problem('gopher://hooks.example.com/', $res) !== null, 'only http and https are allowed');
check(UrlGuard::problem('https://user:pw@hooks.example.com/x', $res) !== null, 'a URL with a login in it is refused');
check(UrlGuard::problem('', $res) !== null && UrlGuard::problem('not a url', $res) !== null && UrlGuard::problem('https:///x', $res) !== null, 'empty and malformed URLs are refused');
$pin = UrlGuard::pin('https://hooks.example.com:8443/in', $res);
check(($pin[CURLOPT_RESOLVE] ?? null) === ['hooks.example.com:8443:93.184.216.34'], 'the vetted address is pinned for the request');
check(UrlGuard::pin('https://rebind.example.com/x', $res) === [], 'nothing is pinned for a refused name');
check(UrlGuard::isPublicIp('8.8.8.8') && !UrlGuard::isPublicIp('10.0.0.1') && !UrlGuard::isPublicIp('::1') && !UrlGuard::isPublicIp('::ffff:10.0.0.1') && !UrlGuard::isPublicIp('not-an-ip'), 'isPublicIp tells public from the rest');
echo "All checks passed.\n";
