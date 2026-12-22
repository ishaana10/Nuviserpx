<?php
/** Ready-made roles: copied into a company on first use, then owned and editable by that company. */
require __DIR__ . '/_harness.php';
[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, name) VALUES (2, 'Second Co')");
$all = \App\Support\RoleTemplates::all();
check('the ready-made roles are offered', isset($all['accountant'], $all['sales'], $all['purchasing'], $all['warehouse'], $all['hr_manager'], $all['employee']));
$valid = true;
foreach ($all as $t) { foreach ($t['permissions'] as $k) { if (!\App\Support\Permissions::isValid($k)) { $valid = false; } } }
check('every permission in every template is a real permission', $valid);
check('no template carries admin or wildcard permissions', !array_filter($all, fn($t) => array_intersect($t['permissions'], ['*', 'users_manage', 'settings_manage', 'api_keys_manage', 'webhooks_manage', 'workflows_manage'])));
$id = \App\Support\RoleTemplates::ensure($c, 1, 'accountant');
check('first use creates the role for the company', $id > 0 && (int)$c->query("SELECT COUNT(*) n FROM roles WHERE tenant_id=1 AND name='Accountant'")->fetch_assoc()['n'] === 1);
check('using it again reuses the same role', \App\Support\RoleTemplates::ensure($c, 1, 'accountant') === $id);
$c->query("UPDATE roles SET permissions='invoices_view' WHERE id={$id}");
check('a company edit is kept, not reset', \App\Support\RoleTemplates::ensure($c, 1, 'accountant') === $id && $c->query("SELECT permissions p FROM roles WHERE id={$id}")->fetch_assoc()['p'] === 'invoices_view');
$id2 = \App\Support\RoleTemplates::ensure($c, 2, 'accountant');
check('another company gets its own copy, untouched by the edit', $id2 !== $id && strpos($c->query("SELECT permissions p FROM roles WHERE id={$id2}")->fetch_assoc()['p'], 'journals_view') !== false);
$c->query("UPDATE roles SET delete_flag=1 WHERE id={$id}");
check('a deleted role is created fresh', \App\Support\RoleTemplates::ensure($c, 1, 'accountant') !== $id);
check('an unknown template is refused', \App\Support\RoleTemplates::ensure($c, 1, 'nope') === 0);
$opts = \App\Support\RoleTemplates::options($c, 1);
check('the picker lists the real role and the templates not yet created', count(array_filter($opts, fn($o) => $o['name'] === 'Accountant')) === 1 && count(array_filter($opts, fn($o) => $o['name'] === 'Sales Officer')) === 1);
check('the picker marks a template that is not yet a role', !empty(array_values(array_filter($opts, fn($o) => $o['name'] === 'Sales Officer'))[0]['template']));

// Default access levels: every company gets the whole set, without clobbering edits or bringing back deleted roles.
check('a Manager and a Read Only role are offered', isset($all['manager'], $all['viewer']));
check('Read Only has view permissions only', !array_filter($all['viewer']['permissions'], fn($k) => !str_ends_with($k, '_view')) && in_array('invoices_view', $all['viewer']['permissions'], true));
check('Read Only leaves out payroll and employee records', !array_intersect($all['viewer']['permissions'], ['payroll_view', 'employees_view']));
check('Manager can create and edit but not delete or administer', in_array('invoices_create', $all['manager']['permissions'], true) && in_array('invoices_edit', $all['manager']['permissions'], true) && !array_filter($all['manager']['permissions'], fn($k) => str_ends_with($k, '_delete')) && !array_intersect($all['manager']['permissions'], ['users_manage', 'settings_manage', 'payroll_view']));
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (3, 'T3', 'Third Co')");
\App\Support\RoleTemplates::provisionDefaults($c, 3);
$have = array_column($c->query("SELECT name FROM roles WHERE tenant_id = 3 AND delete_flag = 0")->fetch_all(MYSQLI_ASSOC), 'name');
check('provisioning creates every ready-made role for the company', !array_diff(array_column($all, 'name'), $have));
$n = (int)$c->query("SELECT COUNT(*) FROM roles WHERE tenant_id = 3")->fetch_row()[0];
\App\Support\RoleTemplates::provisionDefaults($c, 3);
check('provisioning twice makes no duplicates', (int)$c->query("SELECT COUNT(*) FROM roles WHERE tenant_id = 3")->fetch_row()[0] === $n);
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (4, 'T4', 'Fourth Co')");
\App\Support\RoleTemplates::provisionOnce($c, 4);
$sales = (int)$c->query("SELECT id FROM roles WHERE tenant_id = 4 AND name = 'Sales Officer'")->fetch_row()[0];
check('provisionOnce creates the roles', $sales > 0);
$c->query("UPDATE roles SET delete_flag = 1 WHERE id = {$sales}");
\App\Support\RoleTemplates::provisionOnce($c, 4);
check('provisionOnce does not bring back a role the company deleted', (int)$c->query("SELECT COUNT(*) FROM roles WHERE tenant_id = 4 AND name = 'Sales Officer' AND delete_flag = 0")->fetch_row()[0] === 0);
$ts = file_get_contents(__DIR__ . '/../../src/Services/TenantService.php');
check('a new company is given the default roles when it is created', str_contains($ts, 'RoleTemplates::provisionDefaults('));
nv_done();
