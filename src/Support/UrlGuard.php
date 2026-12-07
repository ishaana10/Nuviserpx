<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Keeps the server from being used to reach its own network. A company can point webhooks and workflow steps
 * at any address it likes, so every outgoing call goes through here: only http(s), no login in the address,
 * and every address the name resolves to must be public (no loopback, private, link-local or metadata ranges,
 * however the address is written). The vetted address is pinned for the request, so the name cannot point
 * somewhere else between the check and the call.
 */
final class UrlGuard
{
    /**
     * Why the server may not call this address, or null when it may.
     * @param callable(string):string[]|null $resolver host => addresses (tests pass their own)
     */
    public static function problem(string $url, ?callable $resolver = null): ?string
    {
        $url = trim($url);
        $parts = $url === '' || strlen($url) > 2000 ? false : parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return 'Enter a valid web address, starting with https://';
        }
        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return 'Only http and https addresses can be used.';
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'The address cannot contain a user name or password.';
        }
        $ips = self::addressesFor($parts['host'], $resolver);
        if (!$ips) {
            return 'That address could not be found. Check the spelling, or use an address that is already live.';
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return 'That address points inside a private network, which is not allowed. Use a public address.';
            }
        }
        return null;
    }

    /**
     * cURL options that pin the vetted address(es) for this request, or [] when the address is refused
     * or is already an IP address (nothing to resolve).
     * @param callable(string):string[]|null $resolver
     * @return array<int,mixed>
     */
    public static function pin(string $url, ?callable $resolver = null): array
    {
        if (self::problem($url, $resolver) !== null) {
            return [];
        }
        $parts = parse_url(trim($url));
        $host = self::cleanHost((string)($parts['host'] ?? ''));
        if (filter_var($host, FILTER_VALIDATE_IP) || self::legacyIpv4($host) !== null) {
            return [];
        }
        $port = (int)($parts['port'] ?? (strtolower((string)$parts['scheme']) === 'https' ? 443 : 80));
        $ips = array_map(fn ($ip) => str_contains($ip, ':') ? "[{$ip}]" : $ip, self::addressesFor($host, $resolver));
        return [CURLOPT_RESOLVE => ["{$host}:{$port}:" . implode(',', $ips)]];
    }

    /** @param callable(string):string[]|null $resolver @return string[] */
    public static function addressesFor(string $host, ?callable $resolver = null): array
    {
        $host = self::cleanHost($host);
        if ($host === '') {
            return [];
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return ['127.0.0.1'];
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        if (($v4 = self::legacyIpv4($host)) !== null) {
            return [$v4]; // 2130706433, 0x7f000001, 017700000001, 127.1 and friends
        }
        $found = $resolver ? $resolver($host) : self::resolveHost($host);
        return array_values(array_unique(array_filter($found, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false)));
    }

    public static function isPublicIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        if (str_contains($ip, ':')) {
            $b = inet_pton($ip);
            if ($b === false) {
                return false;
            }
            if (substr($b, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
                return self::isPublicIp((string)inet_ntop(substr($b, 12))); // IPv4-mapped
            }
            if (substr($b, 0, 12) === "\x00\x64\xff\x9b" . str_repeat("\0", 8)) {
                return self::isPublicIp((string)inet_ntop(substr($b, 12))); // NAT64
            }
            $first = ord($b[0]);
            $second = ord($b[1]);
            if ($b === str_repeat("\0", 16) || $b === str_repeat("\0", 15) . "\x01") {
                return false; // :: and ::1
            }
            if (($first & 0xfe) === 0xfc || $first === 0xff) {
                return false; // unique local, multicast
            }
            if ($first === 0xfe && ($second & 0xc0) >= 0x80) {
                return false; // link-local and site-local
            }
            if (substr($b, 0, 4) === "\x20\x01\x0d\xb8") {
                return false; // documentation
            }
            return true;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        $n = ip2long($ip);
        return $n !== false && !(($n & 0xffc00000) === 0x64400000); // 100.64.0.0/10 carrier-grade NAT
    }

    private static function cleanHost(string $host): string
    {
        return rtrim(strtolower(trim($host, "[] \t\n\r")), '.');
    }

    /** Dotted IPv4 from the odd spellings the system resolver accepts (decimal, octal, hex, short forms), or null. */
    private static function legacyIpv4(string $host): ?string
    {
        if (!preg_match('/^(0x[0-9a-f]+|[0-9]+)(\.(0x[0-9a-f]+|[0-9]+)){0,3}$/i', $host)) {
            return null;
        }
        $nums = [];
        foreach (explode('.', $host) as $p) {
            if (stripos($p, '0x') === 0) {
                $nums[] = hexdec(substr($p, 2));
            } elseif (strlen($p) > 1 && $p[0] === '0') {
                if (!preg_match('/^[0-7]+$/', $p)) {
                    return null;
                }
                $nums[] = octdec($p);
            } else {
                $nums[] = (int)$p;
            }
        }
        $last = array_pop($nums);
        $n = 0;
        foreach ($nums as $i => $v) {
            if ($v > 255) {
                return null;
            }
            $n += $v * (256 ** (3 - $i));
        }
        if ($last >= 256 ** (4 - count($nums))) {
            return null;
        }
        $n += $last;
        return long2ip((int)$n) ?: null;
    }

    /** @return string[] */
    private static function resolveHost(string $host): array
    {
        $ips = [];
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            $ips = $v4;
        }
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $r) {
            if (!empty($r['ipv6'])) {
                $ips[] = $r['ipv6'];
            }
        }
        return $ips;
    }
}
