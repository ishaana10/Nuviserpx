<?php
/** Every permission the API asks for can be ticked on the key form and is an allowed scope. Run: php tests/test_api_key_scopes_complete.php */
$root = dirname(__DIR__);
define('base_app', $root . '/');
require_once $root . '/vendor/autoload.php';
function check(bool $c, string $l): void { if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } echo "  ✓ $l\n"; }
$asked = [];
foreach (glob("$root/api/v1/*.php") as $f) {
    if (preg_match_all("/check_permission\('([a-z_]+)'\)/", (string)file_get_contents($f), $m)) { $asked = array_merge($asked, $m[1]); }
}
$asked = array_values(array_unique($asked));
check(count($asked) >= 10, 'the API endpoints ask for permissions (' . count($asked) . ' found)');
$form = (string)file_get_contents("$root/admin/api_keys/manage_api_key.php");
foreach ($asked as $p) {
    check(in_array($p, \App\Support\ApiKey::SCOPES, true), "$p is an allowed scope");
    check(strpos($form, 'name="permissions[]" value="' . $p . '"') !== false, "$p can be ticked on the key form");
}
foreach (\App\Support\ApiKey::SCOPES as $p) {
    check(strpos($form, 'value="' . $p . '"') !== false, "allowed scope $p appears on the form");
}
echo "All checks passed.\n";
