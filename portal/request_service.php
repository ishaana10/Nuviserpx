<?php
// Service request link: sends the signed-in portal customer to the company's own request page with a short-lived signed link saying who they are.
require_once('../config.php');

$ctx = \App\Support\CustomerPortal::context($conn);
if (!$ctx) {
    \App\Support\CustomerPortal::clearSession();
    redirect('portal/login.php');
    exit;
}
if (!empty($ctx['preview'])) {
    http_response_code(403);
    exit('The request link is not available while previewing the portal.');
}
$pid = (int)$ctx['party_id'];
$tid = (int)$ctx['tenant_id'];
$q = $conn->prepare('SELECT id, name, email, phone, tin, address FROM party_list WHERE id = ? AND tenant_id = ? AND delete_flag = 0 LIMIT 1');
$q->bind_param('ii', $pid, $tid);
$q->execute();
$party = $q->get_result()->fetch_assoc();
$ap = \App\Support\PartnerRequestLink::forTenant($conn, $tid);
$url = $party ? \App\Support\PartnerRequestLink::build($ap['url'], $ap['secret'], $tid, $party, time()) : null;
if ($url === null) {
    http_response_code(404);
    exit('Service requests are not set up for this portal.');
}
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('Location: ' . $url);
exit;
