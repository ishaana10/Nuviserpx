<?php
/**
 * A customer's own payment receipt as a PDF, built in memory and sent straight to the browser (nothing is stored).
 * ?id=N   (add &download=1 to save instead of view)
 * Only posted receipts of the signed-in customer, in the company's own letterhead and template.
 */
require_once('../config.php');

$portalCtx = \App\Support\CustomerPortal::context($conn);
if (!$portalCtx) {
    \App\Support\CustomerPortal::clearSession();
    http_response_code(401);
    die('Sign in to the customer portal to download this receipt.');
}

$pdf = (new \App\Services\PaymentService($conn, $_settings))
    ->receiptPdfForPortal(\App\Support\Input::int($_GET['id'] ?? 0), (int)$portalCtx['party_id'], (int)$portalCtx['tenant_id']);
if ($pdf === null) {
    http_response_code(404);
    die('Receipt not found.');
}

header('Content-Type: application/pdf');
header('Content-Disposition: ' . (isset($_GET['download']) ? 'attachment' : 'inline') . '; filename="' . $pdf['name'] . '"');
header('Content-Length: ' . strlen($pdf['data']));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $pdf['data'];
exit;
