<?php
// Each company (tenant) keeps its own All Pest connection: address and shared secret, set from Company Profile.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
use App\Services\TenantService;
use App\Support\AllPestLink;
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$svc = new TenantService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);

check('before anything is saved the connection is empty and nothing breaks', AllPestLink::forTenant($c, 1) === ['url' => '', 'secret' => '']);
$r = $j($svc->saveProfile(['name' => 'Demo Co', 'allpest_url' => ' https://ict-fj.com/allpestltd/ ', 'allpest_secret' => ' abc123 '], []));
check('profile with the All Pest connection saves', ($r['status'] ?? '') === 'success');
check('address and secret are stored trimmed, without a trailing slash', AllPestLink::forTenant($c, 1) === ['url' => 'https://ict-fj.com/allpestltd', 'secret' => 'abc123']);
check('another company is untouched', AllPestLink::forTenant($c, 2) === ['url' => '', 'secret' => '']);
$svc->saveProfile(['name' => 'Demo Co Renamed'], []);
check('saving the profile without those fields keeps them', AllPestLink::forTenant($c, 1)['secret'] === 'abc123');
$svc->saveProfile(['name' => 'Demo Co', 'allpest_url' => 'https://ict-fj.com/allpestltd', 'allpest_secret' => ''], []);
check('an empty secret box keeps the saved secret', AllPestLink::forTenant($c, 1)['secret'] === 'abc123');
check('a non-web address is refused', ($j($svc->saveProfile(['name' => 'X', 'allpest_url' => 'javascript:alert(1)', 'allpest_secret' => 'z'], []))['status'] ?? '') === 'failed');
$svc->saveProfile(['name' => 'Demo Co', 'allpest_url' => '', 'allpest_secret' => ''], []);
check('clearing the address turns the link off', AllPestLink::forTenant($c, 1)['url'] === '');
exit($GLOBALS['nv_fail'] ? 1 : 0);
