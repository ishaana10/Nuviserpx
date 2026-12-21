<?php

declare(strict_types=1);

namespace App\Services;

/** The company's shared invoice and receipt template: layout, colours, font, logo and footer text. */
final class DocumentTemplateService
{
    public const FOOTER_MAX = 1000;

    private \mysqli $conn;
    private \SystemSettings $settings;

    public function __construct(\mysqli $conn, \SystemSettings $settings)
    {
        $this->conn = $conn;
        $this->settings = $settings;
    }

    /** @param array<string,mixed> $post @param string|null $logoPath path of a logo that was just uploaded, or null to keep the current one */
    public function save(array $post, ?string $logoPath = null): string
    {
        $tenant = (int)$this->settings->active_tenant_id();
        $layout = \App\Support\InvoiceStyle::layout($post['template_name'] ?? 'standard');
        $bg = \App\Support\InvoiceStyle::colour($post['bg_color'] ?? '#ffffff');
        $label = \App\Support\InvoiceStyle::colour($post['label_color'] ?? '#0f172a');
        $text = \App\Support\InvoiceStyle::colour($post['font_color'] ?? '#334155');
        $family = \App\Support\InvoiceStyle::family($post['font_family'] ?? 'sans-serif');
        if ($layout === null || $bg === null || $label === null || $text === null || $family === null) {
            return json_encode(['status' => 'failed', 'msg' => 'Pick one of the listed layouts and fonts, and plain colours like #0f172a.']);
        }
        $footer = $post['footer_notes'] ?? '';
        if (!is_scalar($footer)) {
            return json_encode(['status' => 'failed', 'msg' => 'Some of the details are not in a valid form. Check them and try again.']);
        }
        $footer = trim(str_replace("\r\n", "\n", (string)$footer));
        if (mb_strlen($footer) > self::FOOTER_MAX) {
            return json_encode(['status' => 'failed', 'msg' => 'The footer text can be up to ' . self::FOOTER_MAX . ' characters.']);
        }

        $has = $this->conn->prepare('SELECT id FROM `invoice_templates` WHERE tenant_id = ?');
        $has->bind_param('i', $tenant);
        $has->execute();
        $exists = $has->get_result()->num_rows > 0;
        if ($exists) {
            $q = $this->conn->prepare('UPDATE `invoice_templates` SET template_name = ?, bg_color = ?, label_color = ?, font_color = ?, font_family = ?, footer_notes = ?, logo_path = COALESCE(?, logo_path) WHERE tenant_id = ?');
            $q->bind_param('sssssssi', $layout, $bg, $label, $text, $family, $footer, $logoPath, $tenant);
        } else {
            $q = $this->conn->prepare('INSERT INTO `invoice_templates` (tenant_id, template_name, bg_color, label_color, font_color, font_family, footer_notes, logo_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $q->bind_param('isssssss', $tenant, $layout, $bg, $label, $text, $family, $footer, $logoPath);
        }
        if ($q->execute()) {
            $this->settings->log_audit('save_invoice_template', 'Invoice Templates', "Saved template {$layout} for tenant {$tenant}");
            return json_encode(['status' => 'success', 'msg' => 'Invoice and receipt template saved.']);
        }
        return \App\Support\Db::fail($this->conn, 'Failed to save template settings:');
    }
}
