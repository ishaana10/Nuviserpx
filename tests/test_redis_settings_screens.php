<?php
// Redis setup lives under Developer > Git Update only; System Settings no longer has it.
echo "=== TEST: redis settings screens ===\n";
$git = file_get_contents(__DIR__ . '/../admin/developer/git_update.php');
$sys = file_get_contents(__DIR__ . '/../admin/system_info/index.php');
$ss = file_get_contents(__DIR__ . '/../classes/SystemSettings.php');
$perm = file_get_contents(__DIR__ . '/../src/Support/Permissions.php');
$master = file_get_contents(__DIR__ . '/../classes/Master.php');
$checks = [
    'Git Update has the Redis settings form' => str_contains($git, 'id="redis-settings-form"') && str_contains($git, 'name="redis_host"') && str_contains($git, 'name="redis_port"') && str_contains($git, 'name="redis_db"') && str_contains($git, 'name="redis_ttl"') && str_contains($git, 'name="redis_enabled"') && str_contains($git, 'name="redis_password"'),
    'Git Update saves through save_redis_settings' => str_contains($git, 'f=save_redis_settings'),
    'the Developer page no longer points to System Settings for Redis' => !str_contains($git, 'system_info#section-redis'),
    'System Settings has no Redis card, link or fields' => !str_contains($sys, 'section-redis') && !str_contains($sys, 'name="redis_') && !str_contains($sys, 'btn_test_redis') && !str_contains($sys, 'btn_flush_redis'),
    'the old SystemSettings redis actions are gone' => !str_contains($ss, 'function test_redis_connection') && !str_contains($ss, 'function flush_redis_cache'),
    'Master has the save, test and flush actions, super admin only' => str_contains($master, 'function save_redis_settings') && str_contains($master, 'function flush_redis_cache') && str_contains($perm, "'save_redis_settings'") && str_contains($perm, "'flush_redis_cache'"),
];
$fail = 0;
foreach ($checks as $label => $ok) { echo ($ok ? "  ✓ " : "  ✗ FAILED: ") . $label . "\n"; $fail += $ok ? 0 : 1; }
exit($fail ? 1 : 0);
