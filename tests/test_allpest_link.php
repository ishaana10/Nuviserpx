<?php
// The signed link from the customer portal to the All Pest request form. The format must match All Pest's ApPortalLink (core/allpest/ApPortalLink.php there).
require dirname(__DIR__) . '/src/Support/AllPestLink.php';
use App\Support\AllPestLink;

$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }

$party = ['id' => 42, 'name' => 'Pacific Timber Ltd', 'email' => 'buyer@example.com', 'phone' => '+679 999 0000', 'tin' => '12-34567-8-9', 'address' => "Lot 1\nLautoka"];
$url = AllPestLink::build('https://ict-fj.com/allpestltd/', 's3cret', 1, $party, 1900000000, 600);
check('goes to the All Pest request form', strpos($url, 'https://ict-fj.com/allpestltd/public_allpest_request.php?erpx=') === 0);
$token = substr($url, strpos($url, 'erpx=') + 5);
[$body, $sig] = explode('.', rawurldecode($token));
$claims = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
check('claims carry tenant, customer and details', $claims['tid'] === 1 && $claims['pid'] === 42 && $claims['email'] === 'buyer@example.com' && $claims['name'] === 'Pacific Timber Ltd');
check('the link expires after the given seconds', $claims['exp'] === 1900000600);
check('signature is HMAC-SHA256 of the first part', hash_equals(rtrim(strtr(base64_encode(hash_hmac('sha256', $body, 's3cret', true)), '+/', '-_'), '='), $sig));
check('a different secret gives a different signature', AllPestLink::build('https://x.test', 'other', 1, $party, 1900000000, 600) !== AllPestLink::build('https://x.test', 's3cret', 1, $party, 1900000000, 600));
check('no address or no secret means no link', AllPestLink::build('', 's3cret', 1, $party, 1900000000, 600) === null && AllPestLink::build('https://x.test', '', 1, $party, 1900000000, 600) === null);
check('only http(s) addresses are accepted', AllPestLink::build('javascript:alert(1)', 's3cret', 1, $party, 1900000000, 600) === null);
check('works with or without a trailing slash', strpos(AllPestLink::build('https://x.test/ap', 's', 1, $party, 1, 60), 'https://x.test/ap/public_allpest_request.php?') === 0);
exit($fail ? 1 : 0);
