<?php
/** Giving an employee a staff login: one record, a role, and a link the person uses to choose their own password. */
require __DIR__ . '/_harness.php';
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, name) VALUES (2, 'Second Co')");
$c->query("INSERT INTO roles (id, tenant_id, name, permissions) VALUES (1,1,'Accountant','invoices_view'),(2,2,'Other','invoices_view')");
$c->query("INSERT INTO employee_list (id, tenant_id, employee_code, firstname, lastname, email) VALUES (10,1,'E10','Ana','Lee','ana@x.com'),(11,1,'E11','Bo','Ray','bo@x.com'),(12,2,'E12','Cy','Poe','cy@x.com')");
$s = new \App\Services\StaffAccessService($c);
$r = $s->grant(1, 10, 'ana@x.com', 1);
check('a staff login is created for the employee', $r['ok'] && $r['user_id'] > 0 && strlen($r['token']) === 64);
$u = $c->query("SELECT * FROM users WHERE id=" . (int)$r['user_id'])->fetch_assoc();
check('it is linked to the employee, the role and the company', (int)$u['employee_id'] === 10 && (int)$u['role_id'] === 1 && (int)$u['tenant_id'] === 1 && (int)$u['type'] === 2);
check('the person is named from the employee record', $u['firstname'] === 'Ana' && $u['lastname'] === 'Lee' && $u['email'] === 'ana@x.com');
check('nobody can sign in until the person sets a password', $u['password'] === '!unset' && !password_verify('', $u['password']) && !password_verify('!unset', $u['password']));
check('only a hash of the link is stored', $u['email_verify_token'] === hash('sha256', $r['token']) && $u['email_verify_token'] !== $r['token']);
check('a second login for the same employee is refused', !$s->grant(1, 10, 'other@x.com', 1)['ok']);
check('another company\'s employee is refused', !$s->grant(1, 12, 'cy@x.com', 1)['ok']);
check('another company\'s role is refused', !$s->grant(1, 11, 'bo@x.com', 2)['ok']);
check('a bad email is refused', !$s->grant(1, 11, 'not-an-email', 1)['ok']);
$c->query("INSERT INTO users (tenant_id, firstname, lastname, username, password, type, status) VALUES (1,'X','Y','bo@x.com','x',2,1)");
check('an email already used as a username is refused', !$s->grant(1, 11, 'bo@x.com', 1)['ok']);
$bad = $s->setPassword('0000', 'Str0ngPass1');
check('a made-up link does nothing', !$bad['ok']);
check('a weak password is refused and the link survives', !$s->setPassword($r['token'], 'abc')['ok'] && $s->setPassword($r['token'], 'Str0ngPass1')['ok']);
$u = $c->query("SELECT * FROM users WHERE id=" . (int)$r['user_id'])->fetch_assoc();
check('the chosen password works and the email is verified', password_verify('Str0ngPass1', $u['password']) && !empty($u['email_verified_at']));
check('the link works once only', !$s->setPassword($r['token'], 'An0therPass2')['ok'] && $u['email_verify_token'] === null);
$r2 = $s->grant(1, 11, 'bo2@x.com', 1);
$c->query("UPDATE users SET email_verify_expires = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id=" . (int)$r2['user_id']);
check('an expired link is refused', !$s->setPassword($r2['token'], 'Str0ngPass1')['ok']);
$r3 = $s->resend(1, (int)$r2['user_id']);
check('a new link can be sent while the password is still unset', $r3['ok'] && $s->setPassword($r3['token'], 'Str0ngPass1')['ok']);
check('a link cannot be re-sent once the person has a password', !$s->resend(1, (int)$r2['user_id'])['ok']);
$c->query("UPDATE users SET password = '!unset', email_verified_at = NOW(), email_verify_token = NULL WHERE id=" . (int)$r2['user_id']);
check('a link used up on the plain verify page can still be re-sent', $s->resend(1, (int)$r2['user_id'])['ok']);
$c->query("INSERT INTO users (tenant_id, firstname, lastname, username, email, password, type, status, email_verify_token, email_verify_expires) VALUES (1,'Old','Hand','old@x.com','old@x.com','" . password_hash('Original1pass', PASSWORD_BCRYPT) . "',2,1,'" . hash('sha256', str_repeat('a', 64)) . "', DATE_ADD(NOW(), INTERVAL 1 DAY))");
check('an ordinary email-verify link cannot reset an existing password', !$s->setPassword(str_repeat('a', 64), 'Hijack1pass')['ok'] && password_verify('Original1pass', $c->query("SELECT password p FROM users WHERE username='old@x.com'")->fetch_assoc()['p']));
// ---- leavers: a staff login that outlives the employee is flagged, and switched off by a person, never automatically
$c->query("INSERT INTO employee_list (id, tenant_id, employee_code, firstname, lastname, email, status, delete_flag, termination_date) VALUES
 (20,1,'L1','Gone','Date','g1@x.com',1,0,DATE_SUB(CURDATE(), INTERVAL 2 DAY)),(21,1,'L2','Gone','Inactive','g2@x.com',0,0,NULL),(22,1,'L3','Still','Here','g3@x.com',1,0,NULL),(23,1,'L4','Leaves','Soon','g4@x.com',1,0,DATE_ADD(CURDATE(), INTERVAL 5 DAY)),(24,2,'L5','Other','Co','g5@x.com',0,0,NULL)");
$c->query("INSERT INTO users (id,tenant_id,firstname,lastname,username,password,type,employee_id,status) VALUES
 (40,1,'a','a','l1','x',2,20,1),(41,1,'b','b','l2','x',2,21,1),(42,1,'c','c','l3','x',2,22,1),(43,1,'d','d','l4','x',2,23,1),(44,2,'e','e','l5','x',2,24,1),(45,1,'f','f','l1b','x',2,20,0)");
$lv = \App\Support\EmployeeLink::leaversWithLogin($c, 1);
check('a leaver with an active staff login is flagged (date passed, or made inactive)', isset($lv[20], $lv[21]) && $lv[20]['user_id'] === 40 && $lv[21]['username'] === 'l2');
check('current staff and people leaving later are not flagged', !isset($lv[22]) && !isset($lv[23]));
check('another company is not listed, and an already-disabled login is not flagged twice', !isset($lv[24]) && count($lv) === 2);
check('a leaver\'s login can be switched off', $s->disableLeaverLogin(1, 40)['ok'] && (int)$c->query("SELECT status FROM users WHERE id=40")->fetch_assoc()['status'] === 0);
check('it is no longer flagged once off', !isset(\App\Support\EmployeeLink::leaversWithLogin($c, 1)[20]));
check('a current employee\'s login is not switched off this way', !$s->disableLeaverLogin(1, 42)['ok'] && (int)$c->query("SELECT status FROM users WHERE id=42")->fetch_assoc()['status'] === 1);
check('another company\'s login is not touched', !$s->disableLeaverLogin(1, 44)['ok'] && (int)$c->query("SELECT status FROM users WHERE id=44")->fetch_assoc()['status'] === 1);
$c->query("UPDATE users SET type = 1 WHERE id = 41");
check('a developer account is never switched off this way', !$s->disableLeaverLogin(1, 41)['ok']);
// ---- no new sign-in link for someone who has left or whose login is off
$c->query("UPDATE users SET password='!unset', status=1 WHERE id=43");
check('a link can still be re-sent to current staff', $s->resend(1, 43)['ok']);
$c->query("UPDATE users SET password='!unset', status=1 WHERE id=42");
$c->query("UPDATE employee_list SET termination_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id=22");
check('a link is not re-sent to someone who has left', !$s->resend(1, 42)['ok']);
$c->query("UPDATE employee_list SET termination_date = NULL WHERE id=22");
$c->query("UPDATE users SET status=0 WHERE id=42");
check('a link is not re-sent for a login that is switched off', !$s->resend(1, 42)['ok']);
nv_done();
