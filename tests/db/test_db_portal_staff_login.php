<?php
/** A staff login linked to an employee also signs in at the employee portal, with the same password, and sees only their own records. */
require __DIR__ . '/_harness.php';
if (!defined('base_url')) define('base_url', 'http://localhost/');
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($f = '') { return null; }
    public function is_super_admin() { return false; }
    public function log_audit($a, $m, $d = '') {}
    public function set_flashdata($f = '', $v = '') {}
    public function can_access($p) { return false; }
    public function tenant_branding() { return ['name' => 'T']; }
    public function info($k = '') { return ''; }
    public function module_enabled($m) { return true; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$svc = new \App\Services\EmployeePortalService($c, new SystemSettings());
$ip = '10.0.0.7';
$c->query("INSERT INTO employee_list (id,tenant_id,employee_code,firstname,lastname,email,status,delete_flag) VALUES
 (1,1,'E1','Ana','Lee','ana@x.fj',1,0),(2,1,'E2','Bo','Ray','bo@x.fj',1,0),(3,1,'E3','Cy','Poe','cy@x.fj',1,0),(4,1,'E4','Di','Fox','di@x.fj',1,0),(5,1,'E5','Ed','Gay','ed@x.fj',1,0)");
$pw = fn($p) => password_hash($p, PASSWORD_BCRYPT);
$c->query("INSERT INTO users (id,tenant_id,firstname,lastname,username,email,password,type,employee_id,status) VALUES
 (1,1,'Ana','Lee','ana.lee','ana@x.fj','" . $pw('Staff#Pass1') . "',2,1,1),
 (2,1,'Bo','Ray','bo.ray','bo@x.fj','" . $pw('Staff#Pass2') . "',2,2,0),
 (3,1,'No','Link','nolink','nolink@x.fj','" . $pw('Staff#Pass3') . "',2,NULL,1),
 (4,1,'Cy','Poe','cy.poe','cy@x.fj','!unset',2,3,1),
 (5,1,'Di','Fox','di.fox','di@x.fj','" . $pw('Staff#Pass5') . "',2,4,1),
 (6,1,'Ed','Gay','ed.gay','ed@x.fj','" . $pw('Staff#Pass6') . "',2,5,1)");
$c->query("UPDATE employee_list SET termination_date = DATE_SUB(CURDATE(), INTERVAL 3 DAY) WHERE id = 4");
$c->query("UPDATE employee_list SET delete_flag = 1 WHERE id = 5");

$r = $svc->login('ana.lee', 'Staff#Pass1', $ip);
check('a staff login signs in at the portal by username', $r['ok'] && $r['session']['employee_id'] === 1 && $r['session']['tenant_id'] === 1);
check('the session records that it is a staff login', ($r['session']['kind'] ?? '') === 'staff' && $r['session']['id'] === 1);
$r2 = $svc->login('ANA@x.fj', 'Staff#Pass1', $ip);
check('and by email', $r2['ok'] && $r2['session']['employee_id'] === 1);
check('a wrong password is refused with the generic message', !$svc->login('ana.lee', 'wrong', $ip)['ok'] && $svc->login('ana.lee', 'wrong', $ip)['msg'] === $svc->login('nobody.here', 'wrong', $ip)['msg']);
check('a disabled staff login is refused', !$svc->login('bo.ray', 'Staff#Pass2', $ip)['ok']);
check('a staff login with no employee is refused', !$svc->login('nolink', 'Staff#Pass3', $ip)['ok']);
check('a login still waiting for its password cannot be used', !$svc->login('cy.poe', '!unset', $ip)['ok'] && !$svc->login('cy.poe', '', $ip)['ok']);
check('a leaver\'s staff login is refused', !$svc->login('di.fox', 'Staff#Pass5', $ip)['ok']);
check('a deleted employee\'s staff login is refused', !$svc->login('ed.gay', 'Staff#Pass6', $ip)['ok']);

$s = $r['session'];
check('the session stays valid while the login is active', $svc->stillActive($s['id'], $s['tenant_id'], $s['employee_id'], $s['pv'], 'staff'));
check('the same numbers do not match a portal account', !$svc->stillActive($s['id'], $s['tenant_id'], $s['employee_id'], $s['pv'], 'portal'));
$c->query("UPDATE users SET password = '" . $pw('Changed#Pass9') . "' WHERE id = 1");
check('changing the password ends other sessions', !$svc->stillActive($s['id'], $s['tenant_id'], $s['employee_id'], $s['pv'], 'staff'));
$c->query("UPDATE users SET password = '" . $pw('Staff#Pass1') . "' WHERE id = 1");
$s = $svc->login('ana.lee', 'Staff#Pass1', $ip)['session'];
$c->query("UPDATE users SET status = 0 WHERE id = 1");
check('disabling the login ends the session straight away', !$svc->stillActive($s['id'], $s['tenant_id'], $s['employee_id'], $s['pv'], 'staff'));
$c->query("UPDATE users SET status = 1 WHERE id = 1");
$c->query("UPDATE users SET employee_id = NULL WHERE id = 1");
check('unlinking the login ends the session', !$svc->stillActive($s['id'], $s['tenant_id'], $s['employee_id'], $s['pv'], 'staff'));
$c->query("UPDATE users SET employee_id = 1 WHERE id = 1");

// A portal-only account keeps working next to it
$c->query("INSERT INTO employee_portal_users (tenant_id, employee_id, email, password, status) VALUES (1, 2, 'bo@x.fj', '" . $pw('Portal#Pass1') . "', 1)");
$p = $svc->login('bo@x.fj', 'Portal#Pass1', $ip);
check('a portal-only account still signs in and is marked as a portal session', $p['ok'] && ($p['session']['kind'] ?? 'portal') === 'portal');
check('its session validates as a portal session', $svc->stillActive($p['session']['id'], 1, 2, $p['session']['pv'], 'portal') && $svc->stillActive($p['session']['id'], 1, 2, $p['session']['pv']));

$ch = $svc->changePassword(1, 1, 1, 'Staff#Pass1', 'New#Passw0rd1', 'New#Passw0rd1', $ip, 'staff');
check('a staff login changes its password in the main app, not here', !$ch['ok'] && stripos($ch['msg'], 'My Account') !== false);

for ($i = 0; $i < 30; $i++) { $svc->login('ana.lee', 'bad' . $i, '10.9.9.9'); }
check('repeated wrong guesses against a staff login are throttled', strpos($svc->login('ana.lee', 'Staff#Pass1', '10.9.9.9')['msg'], 'Too many') === 0);
nv_done();
