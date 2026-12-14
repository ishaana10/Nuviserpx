<?php
// Saving a customer or supplier: real name and code, listed type and status, a valid email, fits the columns, edit must be this company's.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$c->query("INSERT INTO party_list (id, tenant_id, party_code, name, type) VALUES (900, 2, 'X-1', 'Other tenant party', 'customer')");
$svc = new \App\Services\PartyService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);
$save = function (array $p) use ($svc, $j) {
    try { return $j($svc->saveParty($p + ['party_code' => 'C-1', 'name' => 'Alpha Ltd', 'type' => 'customer', 'email' => 'a@example.com', 'phone' => '123', 'tin' => '', 'address' => 'Suva', 'status' => '1']))['status'] ?? 'no-status'; }
    catch (\Throwable $e) { return 'CRASH ' . get_class($e); }
};
$n = fn() => (int)$c->query("SELECT COUNT(*) FROM party_list WHERE tenant_id = 1 AND delete_flag = 0")->fetch_row()[0];

check('a good customer is saved', $save([]) === 'success' && $n() === 1);
check('code and name are saved trimmed', $save(['party_code' => '  C-2  ', 'name' => '  Beta Ltd  ']) === 'success' && $c->query("SELECT CONCAT(party_code,'|',name) FROM party_list WHERE tenant_id=1 AND party_code='C-2'")->fetch_row()[0] === 'C-2|Beta Ltd');
$base = $n();
check('a name of only spaces is refused', $save(['party_code' => 'U-101', 'name' => '   ']) === 'failed' && $n() === $base);
check('an empty name is refused', $save(['party_code' => 'U-102', 'name' => '']) === 'failed' && $n() === $base);
check('a repeat code in other letters and with spaces is refused', $save(['party_code' => ' c-1 ', 'name' => 'Code Test Ltd']) === 'failed' && $n() === $base);
check('a type that is not customer or vendor is refused', $save(['party_code' => 'U-103', 'name' => 'Type Test Ltd', 'type' => 'employee']) === 'failed' && $n() === $base);
check('a vendor is still accepted', $save(['party_code' => 'V-1', 'name' => 'Supplier Co', 'type' => 'vendor']) === 'success');
$base = $n();
check('an email that is not an address is refused', $save(['party_code' => 'U-104', 'name' => 'Mail Test Ltd', 'email' => 'not-an-email']) === 'failed' && $n() === $base);
check('a blank email is still fine', $save(['party_code' => 'C-4', 'name' => 'Delta Ltd', 'email' => '']) === 'success');
$base = $n();
check('a status that is not 0 or 1 is refused', $save(['party_code' => 'U-105', 'name' => 'Eps Ltd', 'status' => '7']) === 'failed' && $n() === $base);
check('a name over 250 characters is refused', $save(['party_code' => 'U-106', 'name' => str_repeat('n', 251)]) === 'failed' && $n() === $base);
check('a code over 50 characters is refused', $save(['party_code' => str_repeat('c', 51), 'name' => 'Eps Ltd']) === 'failed' && $n() === $base);
check('a phone over 50 characters is refused', $save(['party_code' => 'U-107', 'name' => 'Eps Ltd', 'phone' => str_repeat('1', 51)]) === 'failed' && $n() === $base);
check('a TIN over 50 characters is refused', $save(['party_code' => 'U-108', 'name' => 'Eps Ltd', 'tin' => str_repeat('1', 51)]) === 'failed' && $n() === $base);
check('a list instead of text is refused, not a crash', $save(['party_code' => 'U-109', 'name' => ['x']]) === 'failed' && $n() === $base);
$id = (int)$c->query("SELECT id FROM party_list WHERE tenant_id=1 AND party_code='C-1'")->fetch_row()[0];
check('editing with a blank code is refused', $save(['id' => $id, 'party_code' => '  ']) === 'failed');
check('editing a party that does not exist is refused', $save(['id' => 99999, 'party_code' => 'C-77', 'name' => 'Ghost Ltd']) === 'failed' && $n() === $base);
check("editing another company's party is refused", $save(['id' => 900, 'party_code' => 'X-9', 'name' => 'Hijacked']) === 'failed' && $c->query("SELECT name FROM party_list WHERE id=900")->fetch_row()[0] === 'Other tenant party');
check('a good edit still works', $save(['id' => $id, 'party_code' => 'C-1', 'name' => 'Alpha Holdings']) === 'success' && $c->query("SELECT name FROM party_list WHERE id=$id")->fetch_row()[0] === 'Alpha Holdings');
check('a new customer without a code still gets an automatic one', $save(['party_code' => '', 'name' => 'Zeta Ltd']) === 'success');
exit($GLOBALS['nv_fail'] ? 1 : 0);
