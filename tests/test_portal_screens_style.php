<?php
// Portal screens use the corporate navy/blue/gold look, keep tenant colour handling and the menu/behaviour hooks.
$root = dirname(__DIR__);
$fail = 0;
function check($n, $ok) { echo ($ok ? 'PASS' : 'FAIL') . " - $n\n"; if (!$ok) { $GLOBALS['fail']++; } }
$read = fn($p) => is_file("$root/$p") ? file_get_contents("$root/$p") : '';

$css = $read('dist/css/nuvis-portal.css');
check('portal stylesheet uses the corporate palette', strpos($css, '#06142e') !== false && strpos($css, '#0a1f44') !== false && strpos($css, '#2563eb') !== false && strpos($css, '#d9b25a') !== false);
check('employee top bar is navy with a gold edge', preg_match('/\.pp-top\s*\{[^}]*background:[^;}]*#0[0-9a-f]{5}/i', $css) && strpos($css, '.pp-top::after') !== false);
check('customer portal theme block exists', strpos($css, 'body.portal-customer') !== false && strpos($css, '.portal-customer .small-box') !== false);
check('visible keyboard focus in the portals', strpos($css, ':focus-visible') !== false);
check('reduced motion respected', strpos($css, 'prefers-reduced-motion') !== false);
check('responsive breakpoints kept', strpos($css, '@media (min-width: 992px)') !== false && strpos($css, '@media (min-width: 768px)') !== false);
check('print rules kept', strpos($css, '@media print') !== false);
check('no outside resources in the stylesheet', !preg_match('#url\(\s*[\'"]?https?:|@import#i', $css));
check('buttons are centred (text no longer sits at the top)', strpos($css, '.pp-main .btn') !== false && strpos($css, 'align-items: center') !== false);

$cust = $read('portal/index.php');
check('customer page loads the portal stylesheet', strpos($cust, 'nuvis-portal.css') !== false);
check('customer body carries the theme class', strpos($cust, 'portal-customer') !== false);
check('tenant colour is still honoured and validated', strpos($cust, '$portal_theme_color') !== false && preg_match('/\^#\[0-9a-fA-F\]\{6\}\$/', $cust));
check('customer sign-out and invoice links kept', strpos($cust, 'index.php?action=logout') !== false && strpos($cust, 'invoice_pdf.php?id=') !== false && strpos($cust, 'index.php?invoice_id=') !== false);

$emp = $read('portal/_employee_layout.php');
foreach (['employee.php', 'employee_leave.php', 'employee_payslips.php', 'employee_details.php', 'employee_password.php'] as $f) {
    check("employee menu keeps $f", strpos($emp, "'$f'") !== false);
}
check('employee sign-out kept', strpos($emp, '?action=logout') !== false);
check('employee shell still links the portal stylesheet', strpos($emp, 'nuvis-portal.css') !== false);
exit($fail ? 1 : 0);
