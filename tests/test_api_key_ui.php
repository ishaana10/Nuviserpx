<?php
/** The API key screens start from least access and say plainly when an older key has no scopes set. Run: php tests/test_api_key_ui.php */
$root = dirname(__DIR__);
function check(bool $c, string $l): void { if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } echo "  ✓ $l\n"; }
$f = (string)file_get_contents("$root/admin/api_keys/manage_api_key.php");
$i = (string)file_get_contents("$root/admin/api_keys/index.php");
$a = (string)file_get_contents("$root/api/v1/auth.php");
check(strpos($f, "isset(\$permissions) ? explode(',', \$permissions) : ['*']") === false, 'a new key does not start with Full Access ticked');
check(strpos($f, "isset(\$permissions) ? explode(',', \$permissions) : []") !== false, 'a new key starts with no scope ticked');
check(strpos($i, 'Full access (older key') !== false, 'the list says an older key with no scopes has full access');
check(strpos($a, 'older keys') !== false, 'the empty-list fallback in the API is documented as legacy only');
echo "All checks passed.\n";
