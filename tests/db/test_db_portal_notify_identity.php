<?php
// Who is asking the portal bell? Only the portal session decides: customer, employee, or nobody.
require __DIR__ . '/_harness.php';
use App\Support\PortalNotifyAuth;

[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha','a@x.fj','customer')");
$c->query("INSERT INTO customer_portal_users (id,tenant_id,party_id,email,password,status) VALUES (7,1,1,'a@x.fj','x',1)");
$c->query("INSERT INTO employee_list (id,tenant_id,employee_code,firstname,lastname,email,date_of_joining,salary,annual_salary,status,delete_flag) VALUES (4,1,'E1','Ana','Tui','ana@x.fj','2025-01-01',3000,36000,1,0)");
$c->query("INSERT INTO employee_portal_users (id,tenant_id,employee_id,email,password,status) VALUES (9,1,4,'ana@x.fj','hash',1)");
$pv = \App\Services\EmployeePortalService::passwordVersion('hash');
$now = time();
$cust = ['id' => 7, 'party_id' => 1, 'tenant_id' => 1];
$empS = ['id' => 9, 'tenant_id' => 1, 'employee_id' => 4, 'pv' => $pv, 'started' => $now - 60, 'last_seen' => $now - 30];

$_SESSION = [];
check('nobody signed in: no identity for either portal', PortalNotifyAuth::identity($c, 'customer') === null && PortalNotifyAuth::identity($c, 'employee') === null);

$_SESSION = ['customer_portal' => $cust];
$i = PortalNotifyAuth::identity($c, 'customer');
check('customer session resolves to its party and tenant', $i && $i['audience'] === 'customer' && $i['recipient_id'] === 1 && $i['tenant_id'] === 1 && $i['preview'] === false);
check('a customer session cannot use the employee bell', PortalNotifyAuth::identity($c, 'employee') === null);

$_SESSION = ['employee_portal' => $empS];
$i = PortalNotifyAuth::identity($c, 'employee');
check('employee session resolves to its employee and tenant', $i && $i['audience'] === 'employee' && $i['recipient_id'] === 4 && $i['tenant_id'] === 1 && $i['preview'] === false);
check('an employee session cannot use the customer bell', PortalNotifyAuth::identity($c, 'customer') === null);

foreach (['', 'staff', 'admin', '../x', 'CUSTOMER'] as $bad) {
    check("unknown portal value '$bad' is refused", PortalNotifyAuth::identity($c, $bad) === null);
}

$_SESSION = ['employee_portal' => ['last_seen' => $now - 4000] + $empS];
check('idle employee session is refused', PortalNotifyAuth::identity($c, 'employee') === null);
$_SESSION = ['employee_portal' => ['pv' => 'deadbeef'] + $empS];
check('employee session with an old password version is refused', PortalNotifyAuth::identity($c, 'employee') === null);
$c->query("UPDATE employee_portal_users SET status = 0 WHERE id = 9");
$_SESSION = ['employee_portal' => $empS];
check('switched-off employee account is refused', PortalNotifyAuth::identity($c, 'employee') === null);
$c->query("UPDATE employee_portal_users SET status = 1 WHERE id = 9");
$c->query("UPDATE employee_list SET termination_date = '2020-01-01' WHERE id = 4");
check('employee who has left is refused', PortalNotifyAuth::identity($c, 'employee') === null);

$c->query("UPDATE customer_portal_users SET status = 0 WHERE id = 7");
$_SESSION = ['customer_portal' => $cust];
check('switched-off customer account is refused', PortalNotifyAuth::identity($c, 'customer') === null);
$c->query("UPDATE customer_portal_users SET status = 1 WHERE id = 7");
$_SESSION = ['customer_portal' => ['tenant_id' => 2] + $cust];
$i = PortalNotifyAuth::identity($c, 'customer');
check('tenant comes from the database, not from the session array', $i && $i['tenant_id'] === 1);

// Super admin previewing a customer's portal may read, never change
$_SESSION = ['userdata' => ['type' => 1], 'customer_id' => 99999, 'customer_client_id' => 1];
$i = PortalNotifyAuth::identity($c, 'customer');
check('admin preview resolves as preview', $i && $i['preview'] === true && $i['recipient_id'] === 1);
nv_done();
