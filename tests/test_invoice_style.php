<?php
// Invoice template choices are plain colours, known fonts and known layouts: nothing else reaches the page's CSS.
$root = dirname(__DIR__);
require_once "$root/src/Support/InvoiceStyle.php";
use App\Support\InvoiceStyle as S;
$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }

check('hex colours pass, lower-cased', S::colour('#0F172A') === '#0f172a' && S::colour(' #fff ') === '#fff');
check('anything else is not a colour', S::colour('red') === null && S::colour('#12') === null && S::colour('#ggg') === null && S::colour('red; background:url(//x)') === null && S::colour('') === null && S::colour(null) === null);
check('known font families pass', S::family('serif') === 'serif' && S::family('Monospace') === 'monospace');
check('other font text does not', S::family('Arial, x; color:red') === null && S::family('') === null);
check('known layouts pass', S::layout('compact') === 'compact' && S::layout('standard') === 'standard');
check('unknown layout does not', S::layout('../../etc') === null && S::layout('') === null);

$view = file_get_contents("$root/admin/invoices/view.php");
$mst = file_get_contents("$root/classes/Master.php");
check('the invoice page cleans the ?color and ?view overrides', strpos($view, 'InvoiceStyle::colour($_GET[\'color\'])') !== false && strpos($view, 'InvoiceStyle::layout($_GET[\'view\'])') !== false);
$dts = file_get_contents("$root/src/Services/DocumentTemplateService.php");
check('the template save refuses anything off the list', strpos($dts, 'InvoiceStyle::colour($post[\'bg_color\']') !== false && strpos($dts, 'InvoiceStyle::family(') !== false && strpos($dts, 'InvoiceStyle::layout(') !== false);
exit($fail ? 1 : 0);
