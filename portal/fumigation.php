<?php
// "Request a fumigation": sends the signed-in portal customer to the All Pest request form with a short-lived signed link saying who they are.
require_once('../config.php');

$ctx = \App\Support\CustomerPortal::context($conn);
if (!$ctx) {
    \App\Support\CustomerPortal::clearSession();
    redirect('portal/login.php');
    exit;
}
if (!empty($ctx['preview'])) {
    http_response_code(403);
    exit('The fumigation request link is not available while previewing the portal.');
}
$pid = (int)$ctx['party_id'];
$tid = (int)$ctx['tenant_id'];
$q = $conn->prepare('SELECT id, name, email, phone, tin, address FROM party_list WHERE id = ? AND tenant_id = ? AND delete_flag = 0 LIMIT 1');
$q->bind_param('ii', $pid, $tid);
$q->execute();
$party = $q->get_result()->fetch_assoc();
$url = $party ? \App\Support\AllPestLink::build((string)$_settings->info('portal_allpest_url'), (string)$_settings->info('portal_allpest_secret'), $tid, $party, time()) : null;
if ($url === null) {
    http_response_code(404);
    exit('Fumigation requests are not set up for this portal.');
}
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('Location: ' . $url);
exit;
