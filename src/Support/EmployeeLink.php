<?php

declare(strict_types=1);

namespace App\Support;

use mysqli;

/**
 * How staff logins and employee records relate. An employee record is the payroll/HR file; a staff login is access to
 * the company's books; the link between them lets a login see its own payslips, leave and claims. One login per employee.
 */
final class EmployeeLink
{
    /** Username of another staff login already linked to this employee, or null when the employee is free. */
    public static function linkedTo(mysqli $conn, int $tenantId, int $employeeId, int $exceptUserId = 0): ?string
    {
        if ($employeeId <= 0) {
            return null;
        }
        $q = $conn->prepare("SELECT username FROM users WHERE tenant_id = ? AND employee_id = ? AND id <> ? LIMIT 1");
        $q->bind_param('iii', $tenantId, $employeeId, $exceptUserId);
        $q->execute();
        $r = $q->get_result()->fetch_assoc();
        return $r ? (string)$r['username'] : null;
    }

    /** @return array<int, array{username:string, role:string}> staff login (and its role) by employee id */
    public static function staffLogins(mysqli $conn, int $tenantId): array
    {
        $q = $conn->prepare("SELECT u.employee_id, u.username, COALESCE(r.name, '') role
            FROM users u LEFT JOIN roles r ON r.id = u.role_id
            WHERE u.tenant_id = ? AND u.employee_id > 0");
        $q->bind_param('i', $tenantId);
        $q->execute();
        $out = [];
        foreach ($q->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $out[(int)$row['employee_id']] = ['username' => (string)$row['username'], 'role' => (string)$row['role']];
        }
        return $out;
    }

    /** Employees whose staff login is waiting for the person to choose a password: employee_id => user id. */
    public static function awaitingPassword(mysqli $conn, int $tenantId): array
    {
        $out = [];
        $q = $conn->prepare("SELECT id, employee_id FROM users WHERE tenant_id = ? AND employee_id > 0 AND password = '!unset'");
        $q->bind_param('i', $tenantId);
        $q->execute();
        foreach ($q->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $out[(int)$r['employee_id']] = (int)$r['id'];
        }
        return $out;
    }

    /**
     * Employees who have left (made inactive, or the leaving date has come) but whose staff login is still on.
     * Nothing switches these off automatically: a person decides.
     *
     * @return array<int, array{user_id:int, username:string}> by employee id
     */
    public static function leaversWithLogin(mysqli $conn, int $tenantId): array
    {
        $out = [];
        $q = $conn->prepare("SELECT u.id, u.username, u.employee_id FROM users u
            INNER JOIN employee_list e ON e.id = u.employee_id AND e.tenant_id = u.tenant_id AND e.delete_flag = 0
            WHERE u.tenant_id = ? AND u.status = 1 AND u.type <> 1 AND (e.status = 0 OR (e.termination_date IS NOT NULL AND e.termination_date <= CURDATE()))");
        $q->bind_param('i', $tenantId);
        $q->execute();
        foreach ($q->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $out[(int)$r['employee_id']] = ['user_id' => (int)$r['id'], 'username' => (string)$r['username']];
        }
        return $out;
    }

    /** The employee (without a login yet) whose email matches this address, or null. */
    public static function suggestFor(mysqli $conn, int $tenantId, string $email): ?int
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return null;
        }
        $q = $conn->prepare("SELECT e.id FROM employee_list e
            WHERE e.tenant_id = ? AND e.delete_flag = 0 AND LOWER(TRIM(e.email)) = ?
              AND NOT EXISTS (SELECT 1 FROM users u WHERE u.tenant_id = e.tenant_id AND u.employee_id = e.id)
            LIMIT 1");
        $q->bind_param('is', $tenantId, $email);
        $q->execute();
        $r = $q->get_result()->fetch_assoc();
        return $r ? (int)$r['id'] : null;
    }
}
