<?php
// Each company (tenant) keeps its own service request link: page address, shared secret and button label, set from Company Profile.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
}
use App\Services\TenantService;
use App\Support\PartnerRequestLink;
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$svc = new TenantService($c, new SystemSettings());
$j = fn($x) => json_decode($x, true);

check('before anything is saved the connection is empty and nothing breaks', PartnerRequestLink::forTenant($c, 1) === ['url' => '', 'secret' => '', 'label' => 'Request a service']);
$r = $j($svc->saveProfile(['name' => 'Demo Co', 'request_link_url' => ' https://app.example.test/request.php ', 'request_link_secret' => ' abc123 '], []));
check('profile with the request link saves', ($r['status'] ?? '') === 'success');
check('address and secret are stored trimmed', PartnerRequestLink::forTenant($c, 1) === ['url' => 'https://app.example.test/request.php', 'secret' => 'abc123', 'label' => 'Request a service']);
check('another company is untouched', PartnerRequestLink::forTenant($c, 2) === ['url' => '', 'secret' => '', 'label' => 'Request a service']);
$svc->saveProfile(['name' => 'Demo Co Renamed'], []);
check('saving the profile without those fields keeps them', PartnerRequestLink::forTenant($c, 1)['secret'] === 'abc123');
$svc->saveProfile(['name' => 'Demo Co', 'request_link_url' => 'https://app.example.test/request.php', 'request_link_secret' => ''], []);
check('an empty secret box keeps the saved secret', PartnerRequestLink::forTenant($c, 1)['secret'] === 'abc123');
check('a non-web address is refused', ($j($svc->saveProfile(['name' => 'X', 'request_link_url' => 'javascript:alert(1)', 'request_link_secret' => 'z'], []))['status'] ?? '') === 'failed');
$svc->saveProfile(['name' => 'Demo Co', 'request_link_url' => '', 'request_link_secret' => ''], []);
check('clearing the address turns the link off', PartnerRequestLink::forTenant($c, 1)['url'] === '');
$svc->saveProfile(['name' => 'Demo Co', 'request_link_url' => 'https://app.example.test/r.php', 'request_link_secret' => 'k', 'request_link_label' => '  Request a fumigation '], []);
check('the button label is stored trimmed', PartnerRequestLink::forTenant($c, 1)['label'] === 'Request a fumigation');
$svc->saveProfile(['name' => 'Demo Co', 'request_link_url' => 'https://app.example.test/r.php', 'request_link_secret' => '', 'request_link_label' => ''], []);
check('an empty label falls back to the default', PartnerRequestLink::forTenant($c, 1)['label'] === 'Request a service');
exit($GLOBALS['nv_fail'] ? 1 : 0);
