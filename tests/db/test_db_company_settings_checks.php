<?php
// Company profile, company SMTP, default accounts and the company administrator's details: single values where one
// belongs (a list used to be saved as "Array" or pick account 1), text that fits its column (refused, not cut short or
// a database error), and unlisted choices refused instead of quietly replaced.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function is_super_admin() { return true; }
    public function can_access($p) { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function info($k = '') { return false; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$S = new SystemSettings();
$run = function (callable $f) { try { return json_decode($f(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$st = fn($r) => $r['status'] ?? '';
$tenant = fn() => $c->query("SELECT * FROM tenants WHERE id = 1")->fetch_assoc();

// Company profile
$tsvc = new \App\Services\TenantService($c, $S);
$pok = ['name' => 'Harbourview Trading Ltd', 'email' => 'a@b.fj', 'phone' => '123', 'address' => '1 Marine Dr', 'tin' => '50-1', 'vat_no' => 'V-1', 'website' => 'harbourview.com.fj', 'bank_details' => 'Bank: Test'];
$prof = fn(array $o = []) => $run(fn() => $tsvc->saveProfile(array_replace($pok, $o), []));
check('profile: a good one saves', $st($prof()) === 'success');
$before = $tenant();
foreach (['name', 'email', 'phone', 'address', 'tin', 'vat_no', 'website', 'bank_details', 'request_link_url', 'request_link_secret', 'request_link_label', 'remove_logo'] as $f) {
    check("profile: a list as $f is refused", $st($prof([$f => ['x']])) === 'failed' && $tenant() === $before);
}
foreach (['name' => 256, 'email' => 151, 'phone' => 51, 'tin' => 51, 'vat_no' => 51, 'website' => 191, 'bank_details' => 601, 'address' => 1001] as $f => $n) {
    $v = $f === 'email' ? str_repeat('e', $n - 7) . '@x.com' : str_repeat('x', $n);
    check("profile: $f over its limit is refused, not cut short", $st($prof([$f => $v])) === 'failed' && $tenant() === $before);
}
check('profile: a request-page label over 60 or secret over 190 is refused', $st($prof(['request_link_url' => 'https://a.example/x', 'request_link_label' => str_repeat('l', 61)])) === 'failed' && $st($prof(['request_link_url' => 'https://a.example/x', 'request_link_secret' => str_repeat('s', 191)])) === 'failed');

// Company SMTP
$mail = new \App\Services\TenantMailService($c, $S);
$mok = ['smtp_enabled' => '0', 'smtp_host' => '', 'smtp_port' => '587', 'smtp_encryption' => 'tls', 'smtp_user' => 'me', 'smtp_from_email' => 'me@example.com', 'smtp_from_name' => 'Me', 'smtp_pass' => ''];
$ms = fn(array $o = []) => $run(fn() => $mail->save(array_replace($mok, $o)));
check('smtp: a good one saves', $st($ms()) === 'success');
$beforeM = $tenant();
foreach (['smtp_enabled', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'smtp_from_email', 'smtp_from_name', 'smtp_pass'] as $f) {
    check("smtp: a list as $f is refused", $st($ms([$f => ['x']])) === 'failed' && $tenant() === $beforeM);
}
check('smtp: an unlisted encryption is refused, not turned into tls', $st($ms(['smtp_encryption' => 'rot13'])) === 'failed' && $tenant() === $beforeM);
check('smtp: user, from name and password over 255 characters are refused', $st($ms(['smtp_user' => str_repeat('u', 256)])) === 'failed' && $st($ms(['smtp_from_name' => str_repeat('n', 256)])) === 'failed' && $st($ms(['smtp_pass' => str_repeat('p', 256)])) === 'failed' && $tenant() === $beforeM);
check('smtp: a from address over 255 characters is refused', $st($ms(['smtp_from_email' => str_repeat('e', 250) . '@x.com'])) === 'failed' && $tenant() === $beforeM);
check('smtp: a list as the test recipient is refused', $st($run(fn() => $mail->test(['to' => ['a@b.com']]))) === 'failed');

// Default accounts
$c->query("INSERT INTO account_list (id, tenant_id, code, name, type, status, delete_flag) VALUES (901, 1, 'T901', 'Trade Debtors', 'Current Asset', 1, 0), (902, 1, 'T902', 'Product Sales', 'Revenue', 1, 0), (903, 1, 'T903', 'Operating Bank', 'Bank', 1, 0)");
$c->query("UPDATE account_list SET type = 'Bank' WHERE id = 1"); // so a list read as account 1 would pass the class check
$def = new \App\Services\AccountDefaultsService($c, $S);
$dok = ['receivable' => '901', 'revenue' => '902', 'cash' => '903'];
$ds = fn(array $o = []) => $run(function () use ($def, $dok, $o) { return $def->save(array_replace($dok, $o)); });
$chosenBefore = $c->query("SELECT COUNT(*) FROM account_defaults")->fetch_row()[0];
foreach (['receivable', 'revenue', 'cash'] as $f) {
    check("defaults: a list as $f is refused", $st($ds([$f => ['901']])) === 'failed' && $c->query("SELECT COUNT(*) FROM account_defaults")->fetch_row()[0] == $chosenBefore);
}
check('defaults: text and 1e0 as an account are refused', $st($ds(['cash' => 'abc'])) === 'failed' && $st($ds(['cash' => '1e0'])) === 'failed' && $c->query("SELECT COUNT(*) FROM account_defaults")->fetch_row()[0] == $chosenBefore);
check('defaults: good accounts save', $st($ds()) === 'success');

// Company administrator details
$bad = fn(array $o) => \App\Services\CompanyAdminService::problem($c, array_replace(['admin_firstname' => 'Ana', 'admin_lastname' => 'Ravu', 'admin_email' => 'ana@example.com', 'admin_username' => 'ana', 'admin_password' => 'Str0ng!Passw0rd#x'], $o));
foreach (['admin_firstname', 'admin_lastname', 'admin_email', 'admin_username', 'admin_password'] as $f) {
    $r = null; try { $r = $bad([$f => ['x']]); } catch (\Throwable $e) { $r = 'CRASH'; }
    check("admin: a list as $f is refused", is_string($r) && $r !== 'CRASH');
}
check('admin: a first name over 250, a username over 100 or an email over 255 is refused', is_string($bad(['admin_firstname' => str_repeat('f', 251)])) && is_string($bad(['admin_username' => str_repeat('u', 101)])) && is_string($bad(['admin_email' => str_repeat('e', 250) . '@x.com'])));
exit($GLOBALS['nv_fail'] ? 1 : 0);
