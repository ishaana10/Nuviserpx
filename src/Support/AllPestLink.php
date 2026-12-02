<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The link from the customer portal to the All Pest fumigation request form. It carries who the signed-in customer is,
 * signed with a secret shared with All Pest, and expires quickly. All Pest checks it in core/allpest/ApPortalLink.php;
 * the token format (base64url JSON claims . base64url HMAC-SHA256) must stay the same in both.
 */
final class AllPestLink
{
    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /**
     * @param array{id:int,name?:string,email?:string,phone?:string,tin?:string,address?:string} $party the signed-in customer
     * @return string|null the address to send the customer to, or null when All Pest is not set up here
     */
    public static function build(string $allPestUrl, string $secret, int $tenantId, array $party, int $now, int $ttlSeconds = 600): ?string
    {
        $allPestUrl = trim($allPestUrl);
        if ($allPestUrl === '' || $secret === '' || !preg_match('#^https?://#i', $allPestUrl)) {
            return null;
        }
        $claims = [
            'tid' => $tenantId, 'pid' => (int)$party['id'],
            'name' => (string)($party['name'] ?? ''), 'email' => (string)($party['email'] ?? ''), 'phone' => (string)($party['phone'] ?? ''),
            'tin' => (string)($party['tin'] ?? ''), 'address' => (string)($party['address'] ?? ''),
            'exp' => $now + $ttlSeconds,
        ];
        $body = self::b64((string)json_encode($claims));
        $token = $body . '.' . self::b64(hash_hmac('sha256', $body, $secret, true));
        return rtrim($allPestUrl, '/') . '/public_allpest_request.php?erpx=' . rawurlencode($token);
    }

    /** @return array{url:string,secret:string} the company's own All Pest connection; empty values when not set up */
    public static function forTenant(\mysqli $conn, int $tenantId): array
    {
        $r = @$conn->query('SELECT allpest_url, allpest_secret FROM `tenants` WHERE id = ' . (int)$tenantId);
        $row = $r ? $r->fetch_assoc() : null;
        return ['url' => (string)($row['allpest_url'] ?? ''), 'secret' => (string)($row['allpest_secret'] ?? '')];
    }
}
