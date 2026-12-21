<?php
// Enterprise finish: the stylesheet exists, loads last on every admin page, and navy is the default accent.
echo "=== TEST: enterprise UI ===\n";
$root = dirname(__DIR__);
$css = file_get_contents("$root/dist/css/nuvis-enterprise.css");
$hdr = file_get_contents("$root/admin/inc/header.php");
require_once "$root/vendor/autoload.php";
$strip = preg_replace('#/\*.*?\*/#s', '', $css);
$checks = [
    'the stylesheet braces balance' => substr_count($strip, '{') === substr_count($strip, '}') && substr_count($strip, '{') > 40,
    'it is loaded after the personal theme' => strpos($hdr, 'nuvis-enterprise.css') > strpos($hdr, 'nuvis-theme.css'),
    'it covers tables, cards, forms, the top bar and modals' => str_contains($css, 'table.table thead th') && str_contains($css, '.card > .card-header') && str_contains($css, '.form-control') && str_contains($css, '.main-header.navbar') && str_contains($css, '.modal-content'),
    'it follows dark mode and the personal accent' => str_contains($css, 'data-nv-eff="dark"') && str_contains($css, '--nv-accent'),
    'figures use tabular numerals' => str_contains($css, 'tabular-nums'),
    'navy is a named accent and the default' => \App\Services\UiPrefsService::ACCENTS['navy'] === '#1e40af' && \App\Services\UiPrefsService::DEFAULTS['accent'] === '#1e40af',
];
$fail = 0;
foreach ($checks as $label => $ok) { echo ($ok ? "  ✓ " : "  ✗ FAILED: ") . $label . "\n"; $fail += $ok ? 0 : 1; }
exit($fail ? 1 : 0);
