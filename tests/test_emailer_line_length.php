<?php
/** Mail bodies must respect RFC 5322 line limits (a remote server rejected one with "550 Maximum line length exceeded"). */
if (!defined('base_url')) define('base_url', 'http://localhost/');
if (!defined('base_app')) define('base_app', dirname(__DIR__) . '/');
require_once base_app . 'classes/Emailer.php';
function check($n, $ok) { echo ($ok ? 'PASS' : 'FAIL') . " - $n\n"; if (!$ok) $GLOBALS['bad'] = 1; }

class EmailerProbe extends Emailer {
    public static function mime($html, $att = []) { return self::mime_body($html, $att); }
    public static function hdr($s) { return self::encode_header($s); }
    public static function stuff($m) { return self::dot_stuff($m); }
}
$long = '<p style="' . str_repeat('color:#123456;', 400) . '">Hello &rarr; caf' . "\xC3\xA9" . '</p><a href="https://x.fj/verify?token=' . str_repeat('a', 1500) . '">go</a>';
$html = "<html>\n" . $long . "\n.starts with a dot\n</html>";

[$ctype, $body] = EmailerProbe::mime($html);
$max = 0; foreach (preg_split('/\r\n/', $body) as $l) { $max = max($max, strlen($l)); }
check('plain HTML body lines are short (<= 998, here <= 76)', $max <= 76);
check('body is declared quoted-printable', stripos($body . $ctype, 'quoted-printable') !== false);
$decoded = quoted_printable_decode(preg_replace('/^.*?\r\n\r\n/s', '', $body, 1) ?: $body);
check('body round-trips unchanged', str_replace("\r\n", "\n", $decoded) === $html || str_replace("\r\n", "\n", quoted_printable_decode($body)) === $html);

[$ct2, $multi] = EmailerProbe::mime($html, [['name' => 'a.pdf', 'mime' => 'application/pdf', 'data' => random_bytes(5000)]]);
$max = 0; foreach (preg_split('/\r\n/', $multi) as $l) { $max = max($max, strlen($l)); }
check('multipart body lines are short', $max <= 998);

check('non-ASCII subject is encoded', preg_match('/^[\x20-\x7e]+$/', EmailerProbe::hdr("Your account \xE2\x80\x93 Demo")) === 1 && strpos(EmailerProbe::hdr("Your account \xE2\x80\x93 Demo"), '=?UTF-8?B?') !== false);
$longsub = str_repeat("Caf\xC3\xA9 \xE2\x80\x93 ", 40);
$enc = EmailerProbe::hdr($longsub);
$lines = preg_split('/\r\n/', 'Subject: ' . $enc); $maxl = 0; foreach ($lines as $l) { $maxl = max($maxl, strlen($l)); }
check('long non-ASCII subject is folded to short lines', $maxl <= 76);
$dec = ''; foreach (preg_split('/\r\n\s/', $enc) as $part) { if (preg_match('/^=\?UTF-8\?B\?(.*)\?=$/', $part, $m)) { $dec .= base64_decode($m[1]); } else { $dec .= $part; } }
check('encoded subject decodes back to the original (no multibyte character split)', $dec === trim($longsub) && mb_check_encoding($dec, 'UTF-8'));
check('encoding does not depend on the mbstring extension', strpos(file_get_contents(base_app . 'classes/Emailer.php'), 'mb_encode_mimeheader') === false);
check('ASCII subject untouched', EmailerProbe::hdr('Welcome') === 'Welcome');
check('a line that starts with a dot is escaped for SMTP', strpos(EmailerProbe::stuff("a\r\n.b\r\n"), "\r\n..b") !== false);
exit(empty($GLOBALS['bad']) ? 0 : 1);
