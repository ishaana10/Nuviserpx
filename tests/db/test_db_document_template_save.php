<?php
// The shared invoice/receipt template: colours, font and layout are checked, the footer text is saved (up to 1000
// characters), a list or an over-long text is refused, and saving never touches another company's template.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return 1; }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function can_access($p) { return true; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Second Co')");
$svc = new \App\Services\DocumentTemplateService($c, new SystemSettings());
$good = ['template_name' => 'continental', 'bg_color' => '#f8fafc', 'label_color' => '#1e3a8a', 'font_color' => '#334155', 'font_family' => 'serif', 'footer_notes' => 'Bank: BSP 123456'];
$run = function (array $o = [], ?string $logo = null) use ($svc, $good) { try { return json_decode($svc->save($o + $good, $logo), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$row = fn(int $t) => $c->query("SELECT * FROM invoice_templates WHERE tenant_id = $t")->fetch_assoc();
check('a good template saves', ($run()['status'] ?? '') === 'success');
check('layout, font, colours and footer are stored', ($row(1)['template_name'] ?? '') === 'continental' && ($row(1)['font_family'] ?? '') === 'serif' && ($row(1)['footer_notes'] ?? '') === 'Bank: BSP 123456');
check('saving again updates the same row', ($run(['footer_notes' => 'New text'])['status'] ?? '') === 'success' && (int)$c->query("SELECT COUNT(*) FROM invoice_templates WHERE tenant_id = 1")->fetch_row()[0] === 1 && ($row(1)['footer_notes'] ?? '') === 'New text');
check('an empty footer clears it', ($run(['footer_notes' => ''])['status'] ?? '') === 'success' && ($row(1)['footer_notes'] ?? 'x') === '');
check('quotes and line breaks in the footer are kept as text', ($run(['footer_notes' => "Pay O'Brien Ltd\n\"on time\""])['status'] ?? '') === 'success' && ($row(1)['footer_notes'] ?? '') === "Pay O'Brien Ltd\n\"on time\"");
check('exactly 1000 characters is accepted', ($run(['footer_notes' => str_repeat('a', 1000)])['status'] ?? '') === 'success');
$keep = $row(1)['footer_notes'];
check('1001 characters is refused, not cut', ($run(['footer_notes' => str_repeat('a', 1001)])['status'] ?? '') === 'failed' && $row(1)['footer_notes'] === $keep);
check('a list as the footer is refused', ($run(['footer_notes' => ['x']])['status'] ?? '') === 'failed' && $row(1)['footer_notes'] === $keep);
check('a list as the colour is refused', ($run(['label_color' => ['#fff']])['status'] ?? '') === 'failed');
check('an unknown layout is refused', ($run(['template_name' => 'fancy'])['status'] ?? '') === 'failed');
check('a colour that is not a colour is refused', ($run(['bg_color' => 'url(x)'])['status'] ?? '') === 'failed');
check('another company is untouched', $row(2) === null);
check('a logo path is stored when one is uploaded', ($run([], 'uploads/tenant_logo_1_abc.png')['status'] ?? '') === 'success' && ($row(1)['logo_path'] ?? '') === 'uploads/tenant_logo_1_abc.png');
check('saving without a new logo keeps the old one', ($run(['footer_notes' => 'x'])['status'] ?? '') === 'success' && ($row(1)['logo_path'] ?? '') === 'uploads/tenant_logo_1_abc.png');
exit($GLOBALS['nv_fail'] ? 1 : 0);
