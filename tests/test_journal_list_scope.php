<?php
// The journal list shows every journal in the company to people who approve journals (company administrators and
// approvers); everyone else sees only the journals they prepared. Type 1 (super admin) alone used to see them all,
// so a company administrator could not find a colleague's journal after approving it.
$src = file_get_contents(dirname(__DIR__) . '/admin/journals/index.php');
$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }

check('scope no longer hinges on super admin type alone', strpos($src, "\$own_only = \$_settings->userdata('type') != 1;") === false);
check('approvers see the whole company list', (bool)preg_match("/\\\$own_only\s*=\s*!\s*\(?\s*\\\$_settings->userdata\('type'\) == 1\s*\|\|\s*\\\$_settings->can_access\('journals_approve'\)\s*\)?;/", $src) || (bool)preg_match("/\\\$own_only\s*=\s*\\\$_settings->userdata\('type'\) != 1 && !\\\$_settings->can_access\('journals_approve'\);/", $src));
exit($fail ? 1 : 0);
