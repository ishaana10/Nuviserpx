<?php

declare(strict_types=1);

namespace App\Support;

/** Turns the facts gathered by health.php into one verdict. Pure, so every rule can be tested. */
final class HealthCheck
{
    /**
     * @param array<string,mixed> $f db_ok, pending_migrations, disk_free_pct, backup_age_hours (null = not configured/none),
     *                               backup_required, disk_min_free_pct (optional, default 10), app_key_set, is_production, uploads_writable, logs_writable
     * @return array{status:string,problems:string[]}
     */
    public static function evaluate(array $f): array
    {
        $problems = [];
        if (empty($f['db_ok'])) {
            $problems[] = 'database unreachable';
        }
        if ((int)($f['pending_migrations'] ?? 0) > 0) {
            $problems[] = (int)$f['pending_migrations'] . ' migration(s) not applied';
        }
        $minDisk = isset($f['disk_min_free_pct']) ? (float)$f['disk_min_free_pct'] : 10.0;
        if ($minDisk > 0 && isset($f['disk_free_pct']) && $f['disk_free_pct'] < $minDisk) {
            $problems[] = 'disk almost full (' . $f['disk_free_pct'] . '% free, limit ' . rtrim(rtrim(number_format($minDisk, 1, '.', ''), '0'), '.') . '%)';
        }
        if (!empty($f['backup_required'])) {
            if (!isset($f['backup_age_hours'])) {
                $problems[] = 'no database backup found';
            } elseif ($f['backup_age_hours'] > 36) {
                $problems[] = 'last backup is ' . $f['backup_age_hours'] . ' hours old';
            }
        }
        if (!empty($f['is_production']) && empty($f['app_key_set'])) {
            $problems[] = 'APP_KEY is not set';
        }
        if (isset($f['uploads_writable']) && !$f['uploads_writable']) {
            $problems[] = 'uploads folder is not writable';
        }
        if (isset($f['logs_writable']) && !$f['logs_writable']) {
            $problems[] = 'logs folder is not writable';
        }
        return ['status' => $problems ? 'degraded' : 'ok', 'problems' => $problems];
    }

    /** HEALTH_MIN_DISK_FREE_PCT: a percentage from 0 to 100 (0 = never complain about disk space); anything else means 10. */
    public static function minDiskFreePct(string $raw): float
    {
        $raw = trim($raw);
        if ($raw === '' || !is_numeric($raw)) {
            return 10.0;
        }
        $v = (float)$raw;
        return ($v >= 0 && $v <= 100) ? $v : 10.0;
    }

    /** Names of migration files not yet recorded as applied. @param string[] $files @param string[] $applied @return string[] */
    public static function pending(array $files, array $applied): array
    {
        $files = array_map('basename', $files);
        sort($files);
        return array_values(array_diff($files, $applied));
    }
}
