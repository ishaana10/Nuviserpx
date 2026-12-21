<?php
// Default access levels: the user form and the roles page give the company its ready-made roles, and a new user starts on Read Only.
echo "=== TEST: default roles screens ===\n";
$u = file_get_contents(__DIR__ . '/../admin/user/manage_user.php');
$r = file_get_contents(__DIR__ . '/../admin/roles/index.php');
$checks = [
    'the user form gives the company its ready-made roles' => str_contains($u, 'RoleTemplates::provisionOnce('),
    'a new user starts on Read Only' => str_contains($u, "\$r['name'] === 'Read Only'"),
    'the roles page gives the company its ready-made roles' => str_contains($r, 'RoleTemplates::provisionOnce('),
];
$fail = 0;
foreach ($checks as $label => $ok) { echo ($ok ? "  ✓ " : "  ✗ FAILED: ") . $label . "\n"; $fail += $ok ? 0 : 1; }
exit($fail ? 1 : 0);
