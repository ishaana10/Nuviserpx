<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The link from the customer portal to a company's own service request page (another app the company uses). It carries who the
 * signed-in customer is, signed with a secret shared with that app, and expires quickly. The token format
 * (base64url JSON claims . base64url HMAC-SHA256) is what the receiving app checks.
 */
final class PartnerRequestLink
{
    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /**
     * @param array{id:int,name?:string,email?:string,phone?:string,tin?:string,address?:string} $party the signed-in customer
     * @return string|null the address to send the customer to, or null when the link is not set up here
     */
    public static function build(string $requestUrl, string $secret, int $tenantId, array $party, int $now, int $ttlSeconds = 600): ?string
    {
        $requestUrl = trim($requestUrl);
        if ($requestUrl === '' || $secret === '' || !preg_match('#^https?://#i', $requestUrl)) {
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
        return $requestUrl . (str_contains($requestUrl, '?') ? '&' : '?') . 'erpx=' . rawurlencode($token);
    }

    /** @return array{url:string,secret:string,label:string} the company's own request link; empty url and secret when not set up */
    public static function forTenant(\mysqli $conn, int $tenantId): array
    {
        $r = @$conn->query('SELECT request_link_url, request_link_secret, request_link_label FROM `tenants` WHERE id = ' . (int)$tenantId);
        $row = $r ? $r->fetch_assoc() : null;
        $label = trim((string)($row['request_link_label'] ?? ''));
        return ['url' => (string)($row['request_link_url'] ?? ''), 'secret' => (string)($row['request_link_secret'] ?? ''), 'label' => $label !== '' ? $label : 'Request a service'];
    }
}
