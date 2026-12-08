<?php
// The audit log date filters only take real dates; anything else (markup, junk) falls back to the default and is never echoed raw.
$root = dirname(__DIR__);
$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }
$f = $root . '/src/Support/AuditFilter.php';
check('the filter helper exists', is_file($f));
if (is_file($f)) {
    require_once $f;
    check('a real date is kept', \App\Support\AuditFilter::date('2026-03-05', '2026-01-01') === '2026-03-05');
    check('markup falls back to the default', \App\Support\AuditFilter::date('"><script>alert(1)</script>', '2026-01-01') === '2026-01-01');
    check('31 April falls back to the default', \App\Support\AuditFilter::date('2026-04-31', '2026-01-01') === '2026-01-01');
    check('a missing value falls back to the default', \App\Support\AuditFilter::date(null, '2026-01-01') === '2026-01-01');
    check('a blank value stays blank (no date limit)', \App\Support\AuditFilter::date('', '2026-01-01') === '');
}
$page = file_get_contents($root . '/admin/settings/audit_logs.php');
check('the page uses the helper for both dates', substr_count($page, 'AuditFilter::date(') === 2);
check("no date is printed raw into the form", strpos($page, 'value="<?= $start_date ?>"') === false && strpos($page, 'value="<?= $end_date ?>"') === false);
exit($fail ? 1 : 0);
