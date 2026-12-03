<?php
// Portal bell wiring: endpoint safety rules, bells in both portal headers, JS config hook.
$root = dirname(__DIR__);
$fail = 0;
function check($n, $ok) { echo ($ok ? 'PASS' : 'FAIL') . " - $n\n"; if (!$ok) { $GLOBALS['fail']++; } }
$read = fn($p) => is_file("$root/$p") ? file_get_contents("$root/$p") : '';

$api = $read('portal/notifications_api.php');
check('endpoint exists', $api !== '');
check('identity from PortalNotifyAuth only', strpos($api, 'PortalNotifyAuth::identity') !== false);
check('endpoint never reads tenant or recipient from the request', !preg_match('/\$_(GET|POST|REQUEST)\[\s*[\'"](tenant|tenant_id|recipient|recipient_id|party_id|employee_id|audience)[\'"]/', $api));
check('POST requires CSRF', strpos($api, "require_csrf('json')") !== false);
check('list releases the session (no idle refresh)', strpos($api, 'session_abort()') !== false);
check('no identity answers 401', strpos($api, '401') !== false);
check('preview cannot mark read', strpos($api, "['preview']") !== false);
check('json + no-store headers', strpos($api, 'application/json') !== false && strpos($api, 'no-store') !== false);

$auth = $read('src/Support/PortalNotifyAuth.php');
check('auth helper checks the employee session is still active and not expired', strpos($auth, 'stillActive') !== false && strpos($auth, 'sessionExpired') !== false);
check('auth helper uses CustomerPortal::context for customers', strpos($auth, 'CustomerPortal::context') !== false);

$cust = $read('portal/index.php');
$bell = $read('portal/_bell.php');
check('bell partial has the elements the script needs', strpos($bell, 'id="nv-bell-count"') !== false && strpos($bell, 'id="nv-bell-list"') !== false && strpos($bell, 'id="nv-bell-readall"') !== false);
check('bell partial configures the script and loads it', strpos($bell, 'NV_NOTIFY') !== false && strpos($bell, 'notifications_api.php?portal=') !== false && strpos($bell, 'nuvis-notifications.js') !== false);
check('bell panel is keyboard friendly (button, aria, Escape)', strpos($bell, 'aria-expanded') !== false && strpos($bell, "'Escape'") !== false);
check('customer header shows the customer bell', strpos($cust, "portal_bell('customer')") !== false && strpos($cust, '_bell.php') !== false);
check('customer page gets the csrf meta from the shared header', strpos($cust, 'admin/inc/header.php') !== false && strpos($read('admin/inc/header.php'), 'name="csrf-token"') !== false);

$emp = $read('portal/_employee_layout.php');
check('employee header shows the employee bell', strpos($emp, "portal_bell('employee')") !== false && strpos($emp, '_bell.php') !== false);
check('employee shell gets the csrf meta from the shared header', strpos($emp, 'admin/inc/header.php') !== false);

$js = $read('dist/js/nuvis-notifications.js');
check('JS reads window.NV_NOTIFY for api and link base', strpos($js, 'NV_NOTIFY') !== false);
check('JS still renders with textContent only', strpos($js, 'innerHTML') === false && strpos($js, 'textContent') !== false);
check('JS only follows ./ links', strpos($js, "indexOf('./') === 0") !== false);
exit($fail ? 1 : 0);
