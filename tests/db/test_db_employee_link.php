<?php
/** Who is linked to an employee: one staff login per employee, and the Employees list can show each person's access. */
require __DIR__ . '/_harness.php';
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, name) VALUES (2, 'Second Co')");
$c->query("INSERT INTO roles (id, tenant_id, name) VALUES (1,1,'Accountant')");
$c->query("INSERT INTO employee_list (id, tenant_id, employee_code, firstname, lastname, email) VALUES (10,1,'E10','Ana','Lee','ana@x.com'),(11,1,'E11','Bo','Ray','bo@x.com'),(12,2,'E12','Cy','Poe','cy@x.com')");
$c->query("INSERT INTO users (id, tenant_id, firstname, lastname, username, password, type, role_id, employee_id, status) VALUES (1,1,'Ana','Lee','ana','x',2,1,10,1),(2,1,'Bo','Ray','bo','x',2,0,0,1),(3,2,'Cy','Poe','cy','x',2,0,12,1)");
check('an employee linked to a login reports that login', \App\Support\EmployeeLink::linkedTo($c, 1, 10) === 'ana');
check('editing the same user is not a clash', \App\Support\EmployeeLink::linkedTo($c, 1, 10, 1) === null);
check('another user taking the same employee is a clash', \App\Support\EmployeeLink::linkedTo($c, 1, 10, 2) === 'ana');
check('an unlinked employee is free', \App\Support\EmployeeLink::linkedTo($c, 1, 11, 2) === null);
check('another company is separate', \App\Support\EmployeeLink::linkedTo($c, 1, 12) === null);
$m = \App\Support\EmployeeLink::staffLogins($c, 1);
check('the access map lists login and role per employee', ($m[10]['username'] ?? '') === 'ana' && ($m[10]['role'] ?? '') === 'Accountant');
check('employees with no login are absent', !isset($m[11]) && !isset($m[12]));
check('a suggestion matches an unlinked login to the employee with the same email', \App\Support\EmployeeLink::suggestFor($c, 1, 'BO@x.com') === 11);
check('no suggestion when that employee already has a login', \App\Support\EmployeeLink::suggestFor($c, 1, 'ana@x.com') === null);
$c->query("UPDATE users SET password = '!unset' WHERE id = 1");
check('logins still waiting for their owner to choose a password are listed by employee', \App\Support\EmployeeLink::awaitingPassword($c, 1) === [10 => 1]);
nv_done();
