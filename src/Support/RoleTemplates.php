<?php

declare(strict_types=1);

namespace App\Support;

use mysqli;

/**
 * Ready-made roles. A template is only a starting set of permissions: the
 * first time a company uses one it is copied into that company's own roles,
 * where the company's administrator edits it like any other role. Editing a
 * company's copy never touches another company's copy.
 */
final class RoleTemplates
{
    private static function crud(string ...$modules): array
    {
        $out = [];
        foreach ($modules as $m) {
            foreach (['view', 'create', 'edit', 'delete'] as $a) {
                $out[] = "{$m}_{$a}";
            }
        }
        return $out;
    }

    /** Business modules a manager or read-only user may touch; payroll and employee records stay with HR. */
    private static function businessModules(): array
    {
        return array_values(array_diff(array_keys(Permissions::modules()), ['payroll', 'employees']));
    }

    /** @return array<string,array{name:string,description:string,permissions:string[]}> */
    public static function all(): array
    {
        $biz = self::businessModules();
        return [
            'manager' => [
                'name' => 'Manager',
                'description' => 'Can view, add and change records across the business. Cannot delete, manage users or settings, or see payroll.',
                'permissions' => array_merge(
                    array_map(static fn (string $m): string => "{$m}_view", $biz),
                    array_merge(...array_map(static fn (string $m): array => in_array($m, ['reports'], true) ? [] : ["{$m}_create", "{$m}_edit"], $biz)),
                    ['bills_approve', 'journals_approve']
                ),
            ],
            'viewer' => [
                'name' => 'Read Only',
                'description' => 'Can look at records and reports but not add, change or delete anything.',
                'permissions' => array_map(static fn (string $m): string => "{$m}_view", $biz),
            ],
            'accountant' => [
                'name' => 'Accountant',
                'description' => 'Books, bank, tax and reports. Cannot manage users or settings.',
                'permissions' => array_merge(
                    self::crud('invoices', 'payments', 'journals', 'accounts', 'bank_reconciliation', 'assets', 'expenses', 'purchases'),
                    ['parties_view', 'sales_orders_view', 'products_view', 'stock_view', 'reports_view', 'bills_approve', 'journals_approve', 'tax_file']
                ),
            ],
            'sales' => [
                'name' => 'Sales Officer',
                'description' => 'Quotes, orders, invoices and customers.',
                'permissions' => array_merge(self::crud('invoices', 'sales_orders', 'parties', 'crm'), ['payments_view', 'products_view', 'stock_view', 'reports_view']),
            ],
            'purchasing' => [
                'name' => 'Purchasing Officer',
                'description' => 'Purchase orders, bills and suppliers.',
                'permissions' => array_merge(self::crud('purchases', 'parties'), ['products_view', 'stock_view', 'payments_view']),
            ],
            'warehouse' => [
                'name' => 'Warehouse Officer',
                'description' => 'Stock, products and warehouses.',
                'permissions' => array_merge(self::crud('stock', 'products', 'warehouses'), ['purchases_view', 'sales_orders_view']),
            ],
            'hr_manager' => [
                'name' => 'HR Manager',
                'description' => 'Employees, attendance, leave and payroll.',
                'permissions' => array_merge(
                    self::crud('employees', 'attendance', 'leaves', 'payroll'),
                    ['payroll_process', 'payroll_export', 'payroll_view_all', 'expenses_view']
                ),
            ],
            'employee' => [
                'name' => 'Employee',
                'description' => 'Own payslips, leave and expense claims only.',
                'permissions' => ['payroll_view', 'leaves_view', 'leaves_create', 'attendance_view', 'expenses_view', 'expenses_create'],
            ],
        ];
    }

    /** Gives a company every ready-made role it does not already have (a company's own edits are kept). */
    public static function provisionDefaults(mysqli $conn, int $tenantId): void
    {
        foreach (array_keys(self::all()) as $code) {
            self::ensure($conn, $tenantId, $code);
        }
    }

    /**
     * The same for a company that already existed: done once, so a role the company later deletes stays deleted.
     * The "done" mark is kept with the system settings.
     */
    public static function provisionOnce(mysqli $conn, int $tenantId): void
    {
        $key = 'default_roles_given_' . $tenantId;
        $q = $conn->prepare('SELECT 1 FROM `system_info` WHERE `meta_field` = ?');
        $q->bind_param('s', $key);
        $q->execute();
        if ($q->get_result()->num_rows > 0) {
            return;
        }
        self::provisionDefaults($conn, $tenantId);
        $i = $conn->prepare("INSERT INTO `system_info` (`meta_field`, `meta_value`) VALUES (?, '1')");
        $i->bind_param('s', $key);
        $i->execute();
    }

    /** The company's role for this template, created on first use. 0 when the template is unknown. */
    public static function ensure(mysqli $conn, int $tenantId, string $code): int
    {
        $t = self::all()[$code] ?? null;
        if ($t === null) {
            return 0;
        }
        $name = $t['name'];
        $q = $conn->prepare("SELECT id FROM roles WHERE tenant_id = ? AND name = ? AND delete_flag = 0 LIMIT 1");
        $q->bind_param('is', $tenantId, $name);
        $q->execute();
        $row = $q->get_result()->fetch_assoc();
        if ($row) {
            return (int)$row['id'];
        }
        // A deleted role still holds the name; free it so the fresh copy can use it.
        $f = $conn->prepare("UPDATE roles SET name = CONCAT(name, ' (deleted ', id, ')') WHERE tenant_id = ? AND name = ? AND delete_flag = 1");
        $f->bind_param('is', $tenantId, $name);
        $f->execute();
        $perms = implode(',', Permissions::sanitize($t['permissions']));
        $desc = $t['description'];
        $i = $conn->prepare("INSERT INTO roles (tenant_id, name, description, permissions, status) VALUES (?, ?, ?, ?, 1)");
        $i->bind_param('isss', $tenantId, $name, $desc, $perms);
        $i->execute();
        return (int)$conn->insert_id;
    }

    /**
     * What the access picker lists: the company's own roles, then any ready-made
     * role it has not used yet (id 0, template code set).
     *
     * @return array<int,array{id:int,name:string,template:string}>
     */
    public static function options(mysqli $conn, int $tenantId): array
    {
        $out = [];
        $have = [];
        $q = $conn->prepare("SELECT id, name FROM roles WHERE tenant_id = ? AND status = 1 AND delete_flag = 0 ORDER BY name");
        $q->bind_param('i', $tenantId);
        $q->execute();
        foreach ($q->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $out[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'template' => ''];
            $have[strtolower($r['name'])] = true;
        }
        foreach (self::all() as $code => $t) {
            if (!isset($have[strtolower($t['name'])])) {
                $out[] = ['id' => 0, 'name' => $t['name'], 'template' => $code];
            }
        }
        return $out;
    }
}
