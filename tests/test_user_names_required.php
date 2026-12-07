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

$us = file_get_contents("$root/classes/Users.php");
check('save_users uses the check and trims the username it stores', strpos($us, 'UserNames::problem') !== false && strpos($us, "\$_POST['username'] = \$username; }") !== false);
exit($fail ? 1 : 0);
