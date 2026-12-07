<?php
// A company's customer list for external apps (a connected app keeps a local copy to invoice with even when ERPX is down). Strictly per tenant.
require __DIR__ . '/_harness.php';
use App\Services\ExternalPartyService as P;
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
P::findOrCreate($c, 1, ['name' => 'Coral Bay Exports', 'email' => 'Accounts@Coral.fj', 'tin' => '11-1', 'phone' => '999', 'address' => 'Lautoka']);
P::findOrCreate($c, 1, ['name' => 'Pacific Fresh', 'email' => 'hello@pacific.fj']);
P::findOrCreate($c, 2, ['name' => 'Other Tenant Ltd', 'email' => 'x@other.fj']);
$all = P::directory($c, 1);
check('lists only this company\'s customers', count($all) === 2 && !in_array('Other Tenant Ltd', array_column($all, 'name'), true));
check('sorted by name with the fields a connected app needs', $all[0]['name'] === 'Coral Bay Exports' && $all[0]['email'] === 'accounts@coral.fj' && $all[0]['tin'] === '11-1' && $all[0]['address'] === 'Lautoka' && $all[0]['phone'] === '999' && isset($all[0]['id'], $all[0]['party_code']));
check('another company sees only its own', array_column(P::directory($c, 2), 'name') === ['Other Tenant Ltd']);
check('search matches name, email, TIN and code', count(P::directory($c, 1, 'coral')) === 1 && count(P::directory($c, 1, 'pacific.fj')) === 1 && count(P::directory($c, 1, '11-1')) === 1 && count(P::directory($c, 1, $all[1]['party_code'])) === 1);
check('search text is not an injection route', P::directory($c, 1, "x' OR '1'='1") === []);
$c->query("UPDATE party_list SET delete_flag = 1 WHERE name = 'Pacific Fresh'");
check('deleted customers are not listed', count(P::directory($c, 1)) === 1);
check('the limit is honoured and capped', count(P::directory($c, 1, '', 1)) === 1 && count(P::directory($c, 1, '', 99999)) <= 2000);
exit($GLOBALS['nv_fail'] ? 1 : 0);
