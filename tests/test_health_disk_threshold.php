<?php
/**
 * The disk rule in /health.php: 10% free by default, set with HEALTH_MIN_DISK_FREE_PCT. On shared hosting the
 * server-wide partition can be nearly full while the account has plenty of quota, so 0 switches the rule off.
 *
 * Run: php tests/test_health_disk_threshold.php
 */
require_once(__DIR__ . '/../vendor/autoload.php');
use App\Support\HealthCheck as H;
$fail = 0;
function check($name, $ok) { global $fail; echo ($ok ? 'PASS' : 'FAIL') . " - $name\n"; if (!$ok) $fail++; }
$good = ['db_ok' => true, 'pending_migrations' => 0, 'backup_required' => false, 'app_key_set' => true, 'is_production' => false, 'uploads_writable' => true, 'logs_writable' => true];

check('default: under 10% free is degraded', H::evaluate(['disk_free_pct' => 5.1] + $good)['status'] === 'degraded');
check('default: 10% free is fine', H::evaluate(['disk_free_pct' => 10.0] + $good)['status'] === 'ok');
check('a lower threshold lets 5.1% pass', H::evaluate(['disk_free_pct' => 5.1, 'disk_min_free_pct' => 3.0] + $good)['status'] === 'ok');
check('a lower threshold still flags 2%', H::evaluate(['disk_free_pct' => 2.0, 'disk_min_free_pct' => 3.0] + $good)['status'] === 'degraded');
check('0 switches the disk rule off', H::evaluate(['disk_free_pct' => 0.5, 'disk_min_free_pct' => 0.0] + $good)['status'] === 'ok');
check('the message names the threshold', in_array('disk almost full (5.1% free, limit 10%)', H::evaluate(['disk_free_pct' => 5.1] + $good)['problems'], true));
check('parser: empty or junk falls back to 10', H::minDiskFreePct('') === 10.0 && H::minDiskFreePct('abc') === 10.0 && H::minDiskFreePct('-4') === 10.0 && H::minDiskFreePct('150') === 10.0);
check('parser: numbers are accepted, 0 included', H::minDiskFreePct('3') === 3.0 && H::minDiskFreePct('0') === 0.0 && H::minDiskFreePct('2.5') === 2.5);
$h = file_get_contents(__DIR__ . '/../health.php');
check('health.php passes the setting through', str_contains($h, 'HEALTH_MIN_DISK_FREE_PCT') && str_contains($h, 'disk_min_free_pct'));
check('.env.example documents it', str_contains(file_get_contents(__DIR__ . '/../.env.example'), 'HEALTH_MIN_DISK_FREE_PCT'));
exit($fail ? 1 : 0);
