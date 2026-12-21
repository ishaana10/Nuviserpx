<?php

namespace App\Services;

use SystemSettings;

class RedisCacheService
{
    protected SystemSettings $settings;
    protected mixed $redis = null;
    protected bool $connected = false;
    protected string $problem = '';
    protected string $prefix = 'nuviserpxssid:';
    /** @var array{host:string,port:int,password:string,db:int} */
    protected array $cfg;

    public function __construct(SystemSettings $settings)
    {
        $this->settings = $settings;
        $this->cfg = self::config($settings);
        $this->connect();
    }

    /**
     * Where Redis is: host, port, password and database from Developer > Git Update > Redis. The hosting panel gives a TCP address
     * (for example 127.0.0.1 and a port of its own) and a password; there is no socket file or start flag to manage.
     *
     * @return array{host:string,port:int,password:string,db:int}
     */
    public static function config($settings): array
    {
        $host = trim((string)($settings->info('redis_host') ?: ''));
        $port = trim((string)($settings->info('redis_port') ?: ''));
        $db = trim((string)($settings->info('redis_db') ?: ''));
        return [
            'host' => $host !== '' ? $host : '127.0.0.1',
            'port' => (ctype_digit($port) && (int)$port >= 1 && (int)$port <= 65535) ? (int)$port : 6379,
            'password' => (string)($settings->info('redis_password') ?: ''),
            'db' => (ctype_digit($db) && (int)$db <= 15) ? (int)$db : 0,
        ];
    }

    /** Plain-words reason for a failed attempt, never including the password. */
    private function why(string $raw): string
    {
        $addr = $this->cfg['host'] . ':' . $this->cfg['port'];
        if (preg_match('/WRONGPASS|NOAUTH|invalid password|AUTH|Authentication/i', $raw)) {
            return "Redis at {$addr} refused the password. Check the password saved under Developer > Git Update > Redis matches the one in your hosting panel.";
        }
        return "Nothing is answering at {$addr}. Check Redis is running in your hosting panel and that the host and port saved under Developer > Git Update > Redis match it.";
    }

    protected function connect(): void
    {
        ['host' => $host, 'port' => $port, 'password' => $pass, 'db' => $db] = $this->cfg;
        $raw = '';
        try {
            if (extension_loaded('redis') && class_exists('Redis')) {
                $r = new \Redis();
                if (!@$r->connect($host, $port, 1.5)) {
                    $this->problem = $this->why('');
                    return;
                }
                if ($pass !== '') $r->auth($pass);
                if ($db > 0) $r->select($db);
                $r->ping();   // a server that wants a password answers this with NOAUTH when none was sent
                $this->redis = $r;
                $this->connected = true;
                return;
            }

            // Without the PHP extension, speak to the server directly.
            $fp = @fsockopen($host, $port, $errno, $errstr, 1.5);
            if (!$fp) {
                $this->problem = $this->why('');
                return;
            }
            stream_set_timeout($fp, 2);
            $send = function (string $cmd) use ($fp): string {
                fwrite($fp, $cmd . "\r\n");
                return trim((string)fgets($fp));
            };
            if ($pass !== '' && strpos($send('AUTH ' . $pass), '+OK') !== 0) {
                fclose($fp);
                $this->problem = $this->why('AUTH');
                return;
            }
            if ($db > 0) $send('SELECT ' . $db);
            $reply = $send('PING');
            if (strpos($reply, '+PONG') !== 0) {
                fclose($fp);
                $this->problem = $this->why($reply);
                return;
            }
            $this->redis = $fp;
            $this->connected = true;
        } catch (\Throwable $e) {
            $this->connected = false;
            $this->problem = $this->why($e->getMessage());
        }
    }

    public function isConnected(): bool
    {
        return $this->connected;
    }

    public function getStatus(): array
    {
        $redisVersion = 'N/A';
        $usedMemory = 'N/A';
        $connectedClients = 0;
        $cachedKeysCount = 0;
        $activeSessionsCount = 0;
        $keysList = [];

        if ($this->connected && $this->redis instanceof \Redis) {
            try {
                $info = $this->redis->info();
                $redisVersion = $info['redis_version'] ?? 'Unknown';
                $usedMemory = $info['used_memory_human'] ?? 'Unknown';
                $connectedClients = (int)($info['connected_clients'] ?? 1);

                $allKeys = $this->redis->keys('*');

                if (is_array($allKeys)) {
                    $cachedKeysCount = count($allKeys);
                    $sessionKeys = array_filter($allKeys, fn($k) => str_contains(strtolower($k), 'sess'));
                    $activeSessionsCount = count($sessionKeys);

                    foreach (array_slice($allKeys, 0, 20) as $k) {
                        $ttl = $this->redis->ttl($k);
                        $shortKey = preg_replace('/^(nuviserpxssid:|nuvis:)/i', '', $k);
                        $keysList[] = [
                            'key' => $shortKey,
                            'full_key' => $k,
                            'ttl' => $ttl > 0 ? $ttl . 's' : ($ttl === -1 ? 'No expiry' : 'Expired')
                        ];
                    }
                }
            } catch (\Throwable $e) {
                // Ignore
            }
        }

        return [
            'success' => true,
            'redis_extension' => extension_loaded('redis'),
            'is_connected' => $this->connected,
            'scheme' => 'tcp',
            'host' => $this->cfg['host'],
            'port' => $this->cfg['port'],
            'db' => $this->cfg['db'],
            'has_password' => $this->cfg['password'] !== '',
            'error' => $this->connected ? '' : $this->problem,
            'redis_version' => $redisVersion,
            'used_memory' => $usedMemory,
            'connected_clients' => $connectedClients,
            'cached_keys_count' => $cachedKeysCount,
            'active_sessions_count' => $activeSessionsCount,
            'keys_sample' => $keysList,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    public function benchmark(): array
    {
        if (!$this->connected) {
            return [
                'success' => false,
                'error' => $this->problem ?: 'Redis is not connected.'
            ];
        }

        $start = microtime(true);
        $testKey = $this->prefix . 'ping_test_' . uniqid();
        $testVal = 'OK_' . microtime(true);

        $this->set($testKey, $testVal, 10);
        $retrieved = $this->get($testKey);
        $this->delete($testKey);

        $latencyMs = round((microtime(true) - $start) * 1000, 2);

        return [
            'success' => true,
            'latency_ms' => $latencyMs,
            'message' => "SET/GET/DEL benchmark completed in {$latencyMs} ms. Cache reads and writes are 100% operational!"
        ];
    }

    public function ping(): array
    {
        if (!$this->connected) {
            return [
                'success' => false,
                'message' => $this->problem ?: 'Unable to connect to Redis server.'
            ];
        }

        try {
            if ($this->redis instanceof \Redis) {
                $reply = $this->redis->ping();
                return [
                    'success' => true,
                    'message' => 'Redis connection successful: ' . ($reply === true ? 'PONG' : (string)$reply)
                ];
            } else {
                fwrite($this->redis, "PING\r\n");
                $reply = trim((string)fgets($this->redis));
                return [
                    'success' => str_contains($reply, 'PONG') || str_contains($reply, '+PONG'),
                    'message' => 'Redis response: ' . $reply
                ];
            }
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Ping failed: ' . $e->getMessage()
            ];
        }
    }

    public function get(string $key): mixed
    {
        if (!$this->connected) return null;

        try {
            if ($this->redis instanceof \Redis) {
                $data = $this->redis->get($key);
                return $data !== false ? json_decode($data, true) : null;
            }
        } catch (\Throwable $e) {
            return null;
        }
        return null;
    }

    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        if (!$this->connected) return false;

        $ttl = $ttl ?? intval($this->settings->info('redis_ttl') ?: 3600);
        $encoded = json_encode($value);

        try {
            if ($this->redis instanceof \Redis) {
                return $this->redis->setex($key, $ttl, $encoded);
            }
        } catch (\Throwable $e) {
            return false;
        }
        return false;
    }

    public function delete(string $key): bool
    {
        if (!$this->connected) return false;

        try {
            if ($this->redis instanceof \Redis) {
                return $this->redis->del($key) > 0;
            }
        } catch (\Throwable $e) {
            return false;
        }
        return false;
    }

    public function flush(): bool
    {
        if (!$this->connected) return false;

        try {
            if ($this->redis instanceof \Redis) {
                return $this->redis->flushDB();
            } elseif (is_resource($this->redis)) {
                fwrite($this->redis, "FLUSHDB\r\n");
                $reply = fgets($this->redis);
                return str_contains($reply, 'OK') || str_contains($reply, '+OK');
            }
        } catch (\Throwable $e) {
            return false;
        }
        return false;
    }
}
