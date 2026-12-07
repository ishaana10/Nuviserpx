<?php
// The signed link from the customer portal to a company's own service request page. The receiving app checks the token: base64url JSON claims . base64url HMAC-SHA256.
require dirname(__DIR__) . '/src/Support/PartnerRequestLink.php';
use App\Support\PartnerRequestLink;

$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }

$party = ['id' => 42, 'name' => 'Pacific Timber Ltd', 'email' => 'buyer@example.com', 'phone' => '+679 999 0000', 'tin' => '12-34567-8-9', 'address' => "Lot 1\nLautoka"];
$url = PartnerRequestLink::build('https://app.example.test/request.php', 's3cret', 1, $party, 1900000000, 600);
check('goes to the address given with the token added', strpos($url, 'https://app.example.test/request.php?erpx=') === 0);
$token = substr($url, strpos($url, 'erpx=') + 5);
[$body, $sig] = explode('.', rawurldecode($token));
$claims = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
check('claims carry tenant, customer and details', $claims['tid'] === 1 && $claims['pid'] === 42 && $claims['email'] === 'buyer@example.com' && $claims['name'] === 'Pacific Timber Ltd');
check('the link expires after the given seconds', $claims['exp'] === 1900000600);
check('signature is HMAC-SHA256 of the first part', hash_equals(rtrim(strtr(base64_encode(hash_hmac('sha256', $body, 's3cret', true)), '+/', '-_'), '='), $sig));
check('a different secret gives a different signature', PartnerRequestLink::build('https://x.test', 'other', 1, $party, 1900000000, 600) !== PartnerRequestLink::build('https://x.test', 's3cret', 1, $party, 1900000000, 600));
check('no address or no secret means no link', PartnerRequestLink::build('', 's3cret', 1, $party, 1900000000, 600) === null && PartnerRequestLink::build('https://x.test', '', 1, $party, 1900000000, 600) === null);
check('only http(s) addresses are accepted', PartnerRequestLink::build('javascript:alert(1)', 's3cret', 1, $party, 1900000000, 600) === null);
check('an address that already has a query keeps it', strpos(PartnerRequestLink::build('https://x.test/r.php?lang=en', 's', 1, $party, 1, 60), 'https://x.test/r.php?lang=en&erpx=') === 0);
exit($fail ? 1 : 0);
