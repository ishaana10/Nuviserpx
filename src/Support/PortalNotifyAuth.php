<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\EmployeePortalService;

/**
 * Who is using a portal bell? Decided from the portal session alone (never from the request), and only for the portal
 * that was asked for: a customer session is not an employee, and neither is staff.
 */
final class PortalNotifyAuth
{
    /**
     * @return array{audience:string,tenant_id:int,recipient_id:int,preview:bool}|null null = not signed in to that portal
     */
    public static function identity(\mysqli $conn, string $portal): ?array
    {
        if ($portal === 'customer') {
            $ctx = CustomerPortal::context($conn);
            return $ctx ? ['audience' => 'customer', 'tenant_id' => (int)$ctx['tenant_id'], 'recipient_id' => (int)$ctx['party_id'], 'preview' => !empty($ctx['preview'])] : null;
        }
        if ($portal === 'employee') {
            $p = $_SESSION['employee_portal'] ?? null;
            if (!is_array($p) || empty($p['employee_id']) || empty($p['id']) || EmployeePortalService::sessionExpired($p, time())) {
                return null;
            }
            $svc = new EmployeePortalService($conn);
            if (!$svc->stillActive((int)$p['id'], (int)$p['tenant_id'], (int)$p['employee_id'], (string)($p['pv'] ?? ''), (string)($p['kind'] ?? 'portal'))) {
                return null;
            }
            return ['audience' => 'employee', 'tenant_id' => (int)$p['tenant_id'], 'recipient_id' => (int)$p['employee_id'], 'preview' => false];
        }
        return null;
    }
}
