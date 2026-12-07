<?php
// A login that has a registered email cannot have it blanked on edit (that silently dropped its verification and
// left no address for recovery and notices). New logins already must have one.
$us = file_get_contents(dirname(__DIR__) . '/classes/Users.php');
$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }
check('blanking an existing email is refused', strpos($us, "if(!\$is_new && \$email === '' && trim((string)(\$target['email'] ?? '')) !== ''){") !== false);
check('and answers with the invalid-email code', (bool)preg_match("/trim\(\(string\)\(\\\$target\['email'\] \?\? ''\)\) !== ''\)\{\s*return 5;/", $us));
exit($fail ? 1 : 0);
