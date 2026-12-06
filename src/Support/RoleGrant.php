<?php

declare(strict_types=1);

namespace App\Support;

use mysqli;

/**
 * Nobody may hand out more access than they hold. Used wherever a person
 * attaches an existing role to someone else's login.
 */
final class RoleGrant
{
    /**
     * Permissions in this company's role that the granter does not hold.
     * A role that is missing, deleted or belongs to another company counts as fully out of reach.
     *
     * @param callable(string):bool $can whether the granter holds a permission
     * @return string[]
     */
    public static function beyond(mysqli $conn, int $tenantId, int $roleId, callable $can): array
    {
        $q = $conn->prepare("SELECT permissions FROM roles WHERE id = ? AND tenant_id = ? AND status = 1 AND delete_flag = 0");
        $q->bind_param('ii', $roleId, $tenantId);
        $q->execute();
        $row = $q->get_result()->fetch_assoc();
        if (!$row) {
            return ['(unavailable role)'];
        }
        return self::missing(Permissions::parse((string)$row['permissions']), $can);
    }

    /** The same check for a ready-made role that has not been created yet. @return string[] */
    public static function beyondTemplate(string $code, callable $can): array
    {
        $t = RoleTemplates::all()[$code] ?? null;
        return $t === null ? ['(unknown role)'] : self::missing(Permissions::sanitize($t['permissions']), $can);
    }

    /** @param string[] $keys @return string[] */
    private static function missing(array $keys, callable $can): array
    {
        return array_values(array_filter($keys, fn($k) => $k !== '' && !($can($k))));
    }
}
