<?php
// Notification bell wiring: endpoint guards, tenant source, bell markup, script loading, safe rendering.
$root = dirname(__DIR__);
$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }
$read = fn(string $p) => is_file("$root/$p") ? file_get_contents("$root/$p") : '';

$api = $read('admin/notifications/api.php');
check('api.php exists', $api !== '');
check('api requires the app config and a signed-in staff user', strpos($api, "config.php") !== false && strpos($api, 'require_login') !== false && (bool)preg_match('~login_type[^;]*===?\s*1~', $api));
check('api takes the tenant from the session, never from the request', strpos($api, 'active_tenant_id()') !== false && !preg_match('~\$_(GET|POST|REQUEST)\[\s*[\'"]tenant~', $api));
check('api decides admin visibility from settings_manage / super admin', strpos($api, "can_access('settings_manage')") !== false && strpos($api, 'is_super_admin()') !== false);
check('state-changing actions require the CSRF token', strpos($api, 'require_csrf') !== false && (bool)preg_match("~REQUEST_METHOD.*POST~s", $api));
check('api returns JSON, not cached', strpos($api, 'application/json') !== false && strpos($api, 'no-store') !== false);
check('polling (GET list) releases the session without writing it, so it cannot keep an idle session alive', strpos($api, 'session_abort()') !== false);
check('list action runs the daily checks', strpos($api, 'runDailyChecks(') !== false);

$page = $read('admin/notifications/index.php');
check('list page exists and escapes output', $page !== '' && strpos($page, 'htmlspecialchars') !== false && strpos($page, 'No notifications') !== false);
check('list page reads the tenant from the session', strpos($page, 'active_tenant_id()') !== false);

$top = $read('admin/inc/topBarNav.php');
check('top bar has the bell and its badge', strpos($top, 'fa-bell') !== false && strpos($top, 'nv-bell-count') !== false);
$foot = $read('admin/inc/footer.php');
check('footer loads the notifications script after jQuery/Bootstrap', strpos($foot, 'nuvis-notifications.js') !== false && strpos($foot, 'nuvis-notifications.js') > strpos($foot, 'bootstrap.bundle'));

$js = $read('dist/js/nuvis-notifications.js');
check('script exists, polls every 60 s and pauses when the tab is hidden', $js !== '' && strpos($js, '60000') !== false && strpos($js, 'document.hidden') !== false);
check('script renders text with textContent and never innerHTML with message data', strpos($js, 'textContent') !== false && strpos($js, 'innerHTML') === false);
check('script sends the CSRF token on POSTs', strpos($js, 'X-CSRF-TOKEN') !== false);
check('script only follows same-site relative links', strpos($js, "'./'") !== false || strpos($js, '"./"') !== false);

exit($fail ? 1 : 0);
