<?php
// A staff login needs a real first name, last name and username (spaces do not count).
$root = dirname(__DIR__);
require_once "$root/src/Support/UserNames.php";
use App\Support\UserNames as U;
$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }

$ok = ['firstname' => 'Ana', 'lastname' => 'Lee', 'username' => 'ana'];
check('complete names pass', U::problem($ok) === null);
check('blank first name refused', U::problem(['firstname' => '  '] + $ok) !== null);
check('missing last name refused', U::problem(['lastname' => ''] + $ok) !== null);
check('space-only username refused', U::problem(['username' => '   '] + $ok) !== null);
check('username with inner spaces refused', U::problem(['username' => 'a b'] + $ok) !== null);
check('message names the field', stripos((string)U::problem(['firstname' => ''] + $ok), 'first name') !== false);
check('a partial profile edit (field not posted) passes', U::problem(['firstname' => 'Ana']) === null);

foreach (['firstname', 'middlename', 'lastname', 'username', 'email', 'status', 'type', 'role_id', 'employee_id', 'tenant_id', 'id'] as $f) {
    check("a list as $f is refused (it was stored as \"Array\")", U::problem([$f => ['x']] + $ok) !== null);
}
check('a first name over 250 characters is refused', U::problem(['firstname' => str_repeat('f', 251)] + $ok) !== null);
check('a last name over 250 characters is refused', U::problem(['lastname' => str_repeat('l', 251)] + $ok) !== null);
check('a username over 100 characters is refused', U::problem(['username' => str_repeat('u', 101)] + $ok) !== null);
check('an email over 255 characters is refused', U::problem(['email' => str_repeat('e', 250) . '@x.com'] + $ok) !== null);
check('a status of 7 is refused', U::problem(['status' => '7'] + $ok) !== null);
check('a status of 0 or 1 is fine', U::problem(['status' => '0'] + $ok) === null && U::problem(['status' => '1'] + $ok) === null);
check('a normal profile with the other fields still passes', U::problem($ok + ['middlename' => 'M', 'email' => 'a@b.co', 'type' => '2', 'role_id' => '3']) === null);

$us = file_get_contents("$root/classes/Users.php");
check('save_users uses the check and trims the username it stores', strpos($us, 'UserNames::problem') !== false && strpos($us, "\$_POST['username'] = \$username; }") !== false);
exit($fail ? 1 : 0);
