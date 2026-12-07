<?php
/** Extrafields are asked for on the four forms, checked on save, and shown on the read-only pages. Run: php tests/test_extrafields_wired.php */
$root = dirname(__DIR__);
function check(bool $c, string $l): void { if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } echo "  ✓ $l\n"; }
$read = fn ($f) => (string)file_get_contents("$root/$f");
$master = $read('classes/Master.php');
foreach (['invoice' => 'save_invoice', 'party' => 'save_party', 'asset' => 'save_asset', 'ticket' => 'save_ticket'] as $type => $fn) {
    preg_match('/public function ' . $fn . '\(\)\s*\{(.*?)\n    \}/s', $master, $m);
    check(isset($m[1]) && strpos($m[1], "->around('$type'") !== false, "$fn runs inside the extrafields check and store");
}
foreach (['invoice' => 'admin/invoices/manage_invoice.php', 'party' => 'admin/parties/manage_party.php', 'asset' => 'admin/assets/manage_asset.php', 'ticket' => 'admin/tickets/manage_ticket.php'] as $type => $f) {
    check(strpos($read($f), "ExtrafieldService::formBlock('$type'") !== false, "the $type form asks for the extra fields");
}
foreach (['invoice' => 'admin/invoices/view.php', 'asset' => 'admin/assets/view_asset.php', 'ticket' => 'admin/tickets/view_ticket.php'] as $type => $f) {
    check(strpos($read($f), "ExtrafieldService::viewBlock('$type'") !== false, "the $type page shows the extra fields");
}
$svc = $read('src/Services/ExtrafieldService.php');
check(strpos($svc, 'public static function formBlock') !== false && strpos($svc, 'public static function viewBlock') !== false, 'the form and view helpers exist');
$st = $read('admin/settings/extrafields.php');
check(strpos($st, 'ExtrafieldService::ELEMENTS') !== false, 'the Settings page lists the entities from the one shared list');
echo "All checks passed.\n";
