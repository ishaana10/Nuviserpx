<?php

declare(strict_types=1);

namespace App\Support;

use mysqli;

/**
 * How a company's documents look: letterhead details and the invoice template (label colour, footer notes).
 * One place, so a customer's invoice and receipt are the same format the company's own staff print.
 */
final class TenantDocFormat
{
    /** @return array{name:string,email:string,phone:string,address:string,logo:string,tin:string,vat_no:string,website:string,bank_details:string} */
    public static function letterhead(mysqli $conn, int $tenantId): array
    {
        $b = ['name' => '', 'email' => '', 'phone' => '', 'address' => '', 'logo' => '', 'tin' => '', 'vat_no' => '', 'website' => '', 'bank_details' => ''];
        $q = $conn->prepare("SELECT * FROM tenants WHERE id = ? LIMIT 1");
        if ($q) {
            $q->bind_param('i', $tenantId);
            $q->execute();
            $r = $q->get_result();
            if ($r && ($row = $r->fetch_assoc())) {
                foreach (array_keys($b) as $k) {
                    $b[$k] = (string)($row[$k] ?? '');
                }
            }
        }
        if ($b['logo'] === '') {
            $q2 = $conn->prepare("SELECT logo_path FROM invoice_templates WHERE tenant_id = ? LIMIT 1");
            if ($q2) {
                $q2->bind_param('i', $tenantId);
                $q2->execute();
                $r2 = $q2->get_result();
                $b['logo'] = (string)(($r2 ? $r2->fetch_assoc() : null)['logo_path'] ?? '');
            }
        }
        return $b;
    }

    /** @return array{label_color:string,footer_notes:string} */
    public static function template(mysqli $conn, int $tenantId): array
    {
        $t = ['label_color' => '', 'footer_notes' => ''];
        $q = $conn->prepare("SELECT label_color, footer_notes FROM invoice_templates WHERE tenant_id = ? LIMIT 1");
        if ($q) {
            $q->bind_param('i', $tenantId);
            $q->execute();
            $r = $q->get_result();
            if ($r && ($row = $r->fetch_assoc())) {
                $t = ['label_color' => (string)$row['label_color'], 'footer_notes' => (string)($row['footer_notes'] ?? '')];
            }
        }
        return $t;
    }
}
