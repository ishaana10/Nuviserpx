<?php

declare(strict_types=1);

namespace App\Support;

/** Date filters for the audit log: a real YYYY-MM-DD date, a blank (no limit), or the default. */
final class AuditFilter
{
    public static function date($value, string $default): string
    {
        if ($value === null || is_array($value)) {
            return $default;
        }
        $v = trim((string)$value);
        if ($v === '') {
            return '';
        }
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : $default;
    }
}
