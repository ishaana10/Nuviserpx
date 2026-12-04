<?php
/** A second party with the same name and type in the same company is caught; other companies and types are unaffected. */
require __DIR__ . '/_harness.php';
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, name) VALUES (2, 'Second Co')");
$c->query("INSERT INTO party_list (tenant_id, party_code, name, type) VALUES (1,'CUST-1','Click Test','customer'),(2,'CUST-2','Other Co Client','customer')");
$d = fn(int $t, string $n, string $ty, int $ex = 0) => \App\Services\PartyService::duplicateOf($c, $t, $n, $ty, $ex);
check('same name, same type, same company is a duplicate', ($d(1, 'Click Test', 'customer')['party_code'] ?? '') === 'CUST-1');
check('case and spacing do not hide a duplicate', ($d(1, '  click   TEST ', 'customer')['party_code'] ?? '') === 'CUST-1');
check('the same name as a vendor is allowed', $d(1, 'Click Test', 'vendor') === null);
check('another company may use the name', $d(2, 'Click Test', 'customer') === null);
check('editing the party itself is not a duplicate', $d(1, 'Click Test', 'customer', (int)$c->query("SELECT id FROM party_list WHERE party_code='CUST-1'")->fetch_row()[0]) === null);
$c->query("UPDATE party_list SET delete_flag = 1 WHERE party_code = 'CUST-1'");
check('a deleted party does not count', $d(1, 'Click Test', 'customer') === null);
nv_done();
