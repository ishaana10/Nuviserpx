<?php
// Staff login page: corporate navy/blue/gold design, form wiring unchanged, accessible, no outside dependencies.
$root = dirname(__DIR__);
$p = file_get_contents($root . '/admin/login.php') . "\n" . file_get_contents($root . '/dist/css/nuvis-auth.css');   // markup + the shared stylesheet it links

$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }

// --- form wiring the script and Login.php depend on (must not change)
foreach (['login-view', 'forgot-view', 'otp-view', 'login-frm', 'forgot-frm', 'otp-frm', 'btn-forgot-toggle', 'otp_email'] as $id) {
    check("id #$id kept", strpos($p, 'id="' . $id . '"') !== false);
}
check('field names kept', strpos($p, 'name="username"') !== false && strpos($p, 'name="password"') !== false && strpos($p, 'name="email"') !== false && strpos($p, 'name="otp_code"') !== false);
check('back-to-sign-in links keep their class', substr_count($p, 'btn-login-toggle') >= 3);   // 2 links + the script's selector
check('endpoints unchanged', strpos($p, 'Login.php?f=login') !== false && strpos($p, 'Login.php?f=request_otp') !== false && strpos($p, 'Login.php?f=reset_password_otp') !== false);
check('employee portal link kept', strpos($p, 'portal/employee_login.php') !== false);

// --- corporate look: navy panel, blue action, gold accent, logo from settings
check('navy brand panel with a 3-stop gradient', (bool)preg_match('~linear-gradient\([^)]*#[0-9a-fA-F]{6}[^)]*#[0-9a-fA-F]{6}[^)]*#[0-9a-fA-F]{6}~', $p));
check('corporate blue and gold are used', stripos($p, '#2563eb') !== false && (stripos($p, '#d9b25a') !== false || stripos($p, '#d4af37') !== false));
check('staff login shows the shipped NuvisERPX logo, and the name comes from settings', strpos($p, 'PortalBranding::DEFAULT_LOGO') !== false && strpos($p, "validate_image(\$_settings->info('logo'))") === false && strpos($p, "\$_settings->info('name')") !== false);

// --- brand refresh: blue to light blue (no black), whole logo visible, SaaS wording
$css = file_get_contents($root . '/dist/css/nuvis-auth.css');
preg_match('~\.nv-brand\s*\{[^}]*\}~s', $css, $bm);
preg_match_all('~#([0-9a-fA-F]{6})~', $bm[0] ?? '', $hx);
$lum = fn($h) => (hexdec(substr($h, 0, 2)) * 299 + hexdec(substr($h, 2, 2)) * 587 + hexdec(substr($h, 4, 2)) * 114) / 1000;
check('brand panel has no near-black colour', count($hx[1]) >= 3 && min(array_map($lum, $hx[1])) > 40);
check('brand panel ends in a light blue', max(array_map($lum, $hx[1])) > 150);
check('top logo is not clipped into a circle (the X would be trimmed)', !preg_match('~\.nv-brand-id img\s*\{[^}]*border-radius~', $css));
check('bottom logo sits fully inside the panel (no negative offsets)', preg_match('~\.nv-art\s*\{[^}]*\}~', $css, $am) === 1 && !preg_match('~(right|bottom)\s*:\s*-~', $am[0]));
check('bottom logo has a glow / shine effect', strpos($css, 'nv-shine') !== false && strpos($css, 'drop-shadow') !== false);
check('company-isolation line replaced with a cloud (SaaS) line', strpos($p, "records stay separate") === false && strpos($p, 'fa-cloud') !== false && stripos($p, 'nothing to install') !== false);

// --- accessibility
check('every visible input has a label tied to it by for/id', preg_match_all('~<label[^>]+for="([^"]+)"~', $p, $m) >= 5 && count(array_filter($m[1], fn($id) => strpos($p, 'id="' . $id . '"') !== false)) === count($m[1]));
check('autocomplete hints on credentials', strpos($p, 'autocomplete="username"') !== false && strpos($p, 'autocomplete="current-password"') !== false && strpos($p, 'autocomplete="new-password"') !== false);
check('visible keyboard focus', strpos($p, ':focus-visible') !== false);
check('reduced motion respected', strpos($p, 'prefers-reduced-motion') !== false);
check('responsive: brand panel collapses on small screens', (bool)preg_match('~@media\s*\(max-width:\s*\d+px\)~', $p));
check('decorative art is hidden from screen readers', strpos($p, 'aria-hidden="true"') !== false);
check('caps lock warning for the password field', strpos($p, 'getModifierState') !== false && strpos($p, 'caps-hint') !== false);
check('password show/hide toggle wired', strpos($p, 'btn-eye') !== false && strpos($p, "inp.attr('type', show ? 'text' : 'password')") !== false && strpos($p, 'aria-label="Show password"') !== false);

// --- no outside dependencies (CDN fonts/scripts/images)
preg_match_all('~(?:src|href)=["\'](https?://[^"\']+)["\']~', $p, $urls);
check('no external scripts, styles, fonts or images (only the company website link)', count(array_filter($urls[1], fn($u) => strpos($u, 'https://nuvistechnologies.com.fj') !== 0)) === 0 && strpos($p, '@import') === false && strpos($p, 'fonts.googleapis') === false);

// --- version badge stays, escaped
check('version pinned bottom right', strpos($p, 'nv-login-version') !== false && strpos($p, 'position: fixed;') !== false && strpos($p, "AppVersion::get('version')") !== false && strpos($p, "AppVersion::get('build')") !== false);
check('version output is escaped', substr_count($p, 'htmlspecialchars(\App\Support\AppVersion::get(') === 3);
check('page is valid PHP', trim((string)shell_exec('php -l ' . escapeshellarg($root . '/admin/login.php') . ' 2>&1')) === 'No syntax errors detected in ' . $root . '/admin/login.php');

// --- the loader must not get stuck after a failed sign-in (two loaders can be open at once, sharing one id)
$js = file_get_contents($root . '/dist/js/script.js');
check('end_loader clears every loader, not just the first element with that id', (bool)preg_match('~function end_loader\(\)\s*\{[^}]*\$\(\'\[id="preloader"\]\'\)[^}]*\$\(this\)\.remove\(\)~s', $js));
check('password toggle finds the input inside its own wrapper', strpos($p, "closest('.nv-pass')") !== false && strpos($p, "closest('.input-group')") === false);

echo $fail ? "$fail FAILED\n" : "All passed\n";
exit($fail ? 1 : 0);
