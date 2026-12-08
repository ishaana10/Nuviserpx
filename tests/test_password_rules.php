<?php
// One password rule for staff logins: 8 to 72 characters, not blank, not the same as the current one.
$root = dirname(__DIR__);
$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }
$f = $root . '/src/Support/PasswordRules.php';
check('the rule helper exists', is_file($f));
if (is_file($f)) {
    require_once $f;
    $p = fn($n, $c = null) => \App\Support\PasswordRules::problem($n, $c);
    check('a good password passes', $p('Harbour#2026') === null);
    check('a space-only password is refused', $p('          ') !== null);
    check('a 5-character password is refused', $p('abc12') !== null);
    check('a 73-character password is refused', $p(str_repeat('a', 73)) !== null);
    check('72 characters is fine', $p(str_repeat('a', 72)) === null);
    check('the same as the current password is refused', $p('Harbour#2026', 'Harbour#2026') !== null);
    check('an array is refused, not a crash', $p(['x']) !== null);
    check('null is refused', $p(null) !== null);
}
$u = file_get_contents($root . '/classes/Users.php');
check('change password uses the rule', strpos($u, 'PasswordRules::problem($new, $current)') !== false);
check('saving a user checks the password', strpos($u, 'PasswordRules::problem($password)') !== false);
check('the old-password check cannot be handed an array', strpos($u, "password_verify(\$_POST['oldpassword'], \$curr_pass)") === false);
exit($fail ? 1 : 0);
