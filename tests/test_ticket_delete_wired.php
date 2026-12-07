<?php
/** The ticket list offers Delete, and the action is whitelisted and permission-mapped. Run: php tests/test_ticket_delete_wired.php */
$root = dirname(__DIR__);
$r = fn($f) => (string)file_get_contents("$root/$f");
$fail = [];
$list = $r('admin/tickets/index.php');
if (strpos($list, 'delete_ticket') === false) { $fail[] = 'ticket list does not call delete_ticket'; }
if (!preg_match('/class="[^"]*delete_ticket[^"]*"/', $list)) { $fail[] = 'ticket list has no Delete button'; }
if (strpos($list, 'nvConfirm') === false) { $fail[] = 'Delete must ask for confirmation'; }
if (strpos($list, 'resp.msg') === false && strpos($list, 'r.msg') === false) { $fail[] = 'a failed delete must show the reason'; }
if (!preg_match("/'delete_ticket'\s*=>\s*\['tickets',\s*'delete'\]/", $r('src/Support/Permissions.php'))) { $fail[] = 'delete_ticket is not permission-mapped'; }
if (!preg_match("/'reply_ticket',\s*'delete_ticket'/", $r('classes/Master.php'))) { $fail[] = 'delete_ticket is not in the Master whitelist'; }
if ($fail) { fwrite(STDERR, "FAIL: " . implode("\n      ", $fail) . "\n"); exit(1); }
echo "  ✓ ticket list has a confirmed Delete that shows failures\n  ✓ delete_ticket is whitelisted and permission-mapped\n\nAll checks passed.\n";
