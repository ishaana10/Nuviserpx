<?php

declare(strict_types=1);

namespace App\Services;

use mysqli;

/**
 * Where Redis is: the host, port, database, cache lifetime and password. They are set on Developer > Git Update > Redis
 * (super administrator only) and stored with the other system settings. Every value is checked before anything is stored.
 */
class RedisSettingsService
{
    public function __construct(private readonly mysqli $conn, private readonly object $settings) {}

    public function save(array $post): string
    {
        $fail = static fn (string $msg): string => json_encode(['status' => 'failed', 'msg' => $msg]);
        foreach (['redis_enabled', 'redis_host', 'redis_port', 'redis_db', 'redis_ttl', 'redis_password', 'clear_redis_password'] as $k) {
            if (isset($post[$k]) && !is_scalar($post[$k])) {
                return $fail('Some of the details are not in a valid form. Check them and try again.');
            }
        }
        $raw = static fn (string $k, string $default = ''): string => isset($post[$k]) ? trim((string)$post[$k]) : $default;

        $enabled = $raw('redis_enabled', '0');
        if ($enabled !== '0' && $enabled !== '1') {
            return $fail('Redis is either enabled or disabled.');
        }
        $host = $raw('redis_host');
        if ($host === '') {
            $host = '127.0.0.1';
        }
        if (strlen($host) > 255 || preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host) !== 1) {
            return $fail('The host can only be an address or a name made of letters, numbers, dots, dashes and colons (up to 255 characters).');
        }
        $port = $raw('redis_port', '6379') === '' ? '6379' : $raw('redis_port', '6379');
        if (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
            return $fail('The port must be a whole number from 1 to 65535.');
        }
        $db = $raw('redis_db', '0') === '' ? '0' : $raw('redis_db', '0');
        if (!ctype_digit($db) || (int)$db > 15) {
            return $fail('The database index must be a whole number from 0 to 15.');
        }
        $ttl = $raw('redis_ttl', '3600') === '' ? '3600' : $raw('redis_ttl', '3600');
        if (!ctype_digit($ttl) || (int)$ttl < 1 || (int)$ttl > 31536000) {
            return $fail('The cache lifetime must be a whole number of seconds, from 1 to 31536000.');
        }
        $values = [
            'redis_enabled' => $enabled,
            'redis_host' => $host,
            'redis_port' => (string)(int)$port,
            'redis_db' => (string)(int)$db,
            'redis_ttl' => (string)(int)$ttl,
        ];

        // A blank password keeps the saved one (it is never sent back to the page); "clear" removes it.
        $password = isset($post['redis_password']) ? (string)$post['redis_password'] : '';
        if (strlen($password) > 255 || preg_match('/[\x00-\x1F\x7F]/', $password) === 1) {
            return $fail('The password can be at most 255 characters, with no control characters.');
        }
        if ($raw('clear_redis_password') === '1') {
            $values['redis_password'] = '';
        } elseif ($password !== '') {
            $values['redis_password'] = $password;
        }

        $find = $this->conn->prepare('SELECT 1 FROM `system_info` WHERE `meta_field` = ?');
        $update = $this->conn->prepare('UPDATE `system_info` SET `meta_value` = ? WHERE `meta_field` = ?');
        $insert = $this->conn->prepare('INSERT INTO `system_info` (`meta_field`, `meta_value`) VALUES (?, ?)');
        foreach ($values as $field => $value) {
            $find->bind_param('s', $field);
            $find->execute();
            $exists = $find->get_result()->num_rows > 0;
            if ($exists) {
                $update->bind_param('ss', $value, $field);
                $update->execute();
            } else {
                $insert->bind_param('ss', $field, $value);
                $insert->execute();
            }
            $_SESSION['system_info'][$field] = $value;
        }
        $this->settings->log_audit('Saved Redis settings', 'Developer', "Redis {$host}:{$values['redis_port']}, database {$values['redis_db']}, " . ($enabled === '1' ? 'enabled' : 'disabled') . '.');
        return json_encode(['status' => 'success', 'msg' => 'Redis settings saved.']);
    }
}
