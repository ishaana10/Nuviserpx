<?php
// Customer and employee sign-in pages share the staff login look (nuvis-auth.css) and keep every form id, field name and endpoint.
$root = dirname(__DIR__);
$fail = 0;
function check($n, $ok) { echo ($ok ? 'PASS' : 'FAIL') . " - $n\n"; if (!$ok) { $GLOBALS['fail']++; } }
$read = fn($p) => is_file("$root/$p") ? file_get_contents("$root/$p") : '';

$css = $read('dist/css/nuvis-auth.css');
check('shared stylesheet exists with the shell, brand, field and button rules', $css !== '' && strpos($css, '.nv-shell') !== false && strpos($css, '.nv-brand') !== false && strpos($css, '.nv-input') !== false && strpos($css, '.nv-btn') !== false && strpos($css, '.nv-pass') !== false);
check('stylesheet keeps the corporate colours', strpos($css, '#0a1f44') !== false && strpos($css, '#2563eb') !== false && strpos($css, '#d9b25a') !== false);
check('stylesheet has focus-visible, reduced motion and a mobile breakpoint', strpos($css, ':focus-visible') !== false && strpos($css, 'prefers-reduced-motion') !== false && strpos($css, 'max-width: 860px') !== false);
check('stylesheet loads nothing from outside', !preg_match('#url\(\s*[\'"]?https?:|@import#i', $css));
check('portal states exist (alert, note, readonly)', strpos($css, '.nv-alert') !== false && strpos($css, '.nv-note') !== false && strpos($css, '.nv-input[readonly]') !== false);

$top = $read('portal/_auth_top.php');
$bot = $read('portal/_auth_bottom.php');
check('layout partials exist', $top !== '' && $bot !== '');
check('top partial links the shared stylesheet and the shared header', strpos($top, 'nuvis-auth.css') !== false && strpos($top, 'admin/inc/header.php') !== false);
check('top partial shows the company logo and name from branding', strpos($top, 'PortalBranding::logoUrl') !== false && strpos($top, "info('name')") !== false);
check('tenant colour is only used when it is a #rrggbb value', strpos($top, '#^\#[0-9a-fA-F]{6}$#') !== false || strpos($top, '/^#[0-9a-fA-F]{6}$/') !== false);
check('top partial escapes what it prints', substr_count($top, 'htmlspecialchars') >= 4);
check('page language and viewport are set', strpos($top, '<html lang="en"') !== false);

$staff = $read('admin/login.php');
check('staff login uses the shared stylesheet, not an inline copy', strpos($staff, 'nuvis-auth.css') !== false && strpos($staff, '.nv-shell {') === false);

// page => [required form ids, required field names, required endpoints]
$pages = [
    'portal/login.php' => [['portal-login-frm'], ['email', 'password'], ['customer_login'], 'forgot_password.php'],
    'portal/register.php' => [['portal-reg-frm'], ['token', 'password', 'confirm_password'], ['customer_register'], 'login.php'],
    'portal/forgot_password.php' => [['portal-forgot-frm', 'forgot-done'], ['email'], ['customer_forgot_password'], 'login.php'],
    'portal/reset_password.php' => [['portal-reset-frm'], ['token', 'password', 'confirm_password'], ['customer_reset_password'], 'forgot_password.php'],
    'portal/employee_login.php' => [['emp-login-frm', 'activate-frm'], ['email', 'password', 'token', 'confirm'], ['employee_portal_login', 'employee_portal_activate'], 'admin/login.php'],
];
foreach ($pages as $file => [$ids, $names, $endpoints, $link]) {
    $s = $read($file);
    $b = basename($file);
    check("$b: php syntax", $s !== '' && (int)shell_exec('php -l ' . escapeshellarg("$root/$file") . ' >/dev/null 2>&1; echo $?') === 0);
    check("$b: uses the shared auth layout", strpos($s, '_auth_top.php') !== false && strpos($s, '_auth_bottom.php') !== false);
    foreach ($ids as $id) { check("$b: keeps id $id", strpos($s, 'id="' . $id . '"') !== false); }
    foreach ($names as $nm) { check("$b: keeps field name $nm", strpos($s, 'name="' . $nm . '"') !== false); }
    foreach ($endpoints as $ep) { check("$b: keeps endpoint $ep", strpos($s, $ep) !== false); }
    check("$b: keeps its link to $link", strpos($s, $link) !== false);
    check("$b: old card markup is gone", strpos($s, 'card card-outline') === false && strpos($s, 'ep-card') === false && strpos($s, 'bg-dark') === false);
    check("$b: no external resources", !preg_match('#(src|href)=["\']https?://#i', $s));
    // every visible input has a label tied to it
    preg_match_all('#<input\b[^>]*>#i', $s, $m);
    $bad = [];
    foreach ($m[0] as $tag) {
        if (preg_match('#type="hidden"#', $tag)) continue;
        if (!preg_match('#\bid="([^"]+)"#', $tag, $idm) || !preg_match('#<label[^>]*\bfor="' . preg_quote($idm[1], '#') . '"#', $s)) { $bad[] = $tag; }
    }
    check("$b: every visible input has a label", !$bad);
}
check('employee page still posts hidden token', strpos($read('portal/employee_login.php'), 'name="token"') !== false);
check('login keeps the loader cleared on page ready', strpos($read('portal/login.php'), 'end_loader()') !== false);
exit($fail ? 1 : 0);
