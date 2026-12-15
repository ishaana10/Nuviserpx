<?php
// An id sent as a list (id[]=2) must never be read as a number: PHP turns any non-empty list into 1, so the request would act
// on record 1. Ids go through Input::int(), which gives 0 (record not found) for anything that is not a single value.
require __DIR__ . '/../vendor/autoload.php';
$root = dirname(__DIR__);
$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }
$bad = [];
foreach (glob($root . '/classes/*.php') as $f) {
    foreach (file($f) as $i => $line) {
        if (preg_match('~(intval\(\s*\(?\s*|\(int\)\s*\(?\s*)\$_(POST|GET|REQUEST)\[~', $line) || preg_match('~array_map\(\s*.intval.\s*,\s*\$_(POST|GET|REQUEST)~', $line)) $bad[] = basename($f) . ':' . ($i + 1);
    }
}
check('no request class reads $_POST/$_GET/$_REQUEST straight into intval()/(int)' . ($bad ? ' (' . count($bad) . ': ' . implode(', ', array_slice($bad, 0, 6)) . '...)' : ''), $bad === []);
$ok = class_exists('App\Support\Input');
check('Input::int exists', $ok);
if ($ok) {
    check('a plain number is read as a number', \App\Support\Input::int('42') === 42 && \App\Support\Input::int(7) === 7);
    check('a list gives 0, not 1', \App\Support\Input::int(['2']) === 0 && \App\Support\Input::int([]) === 0);
    check('missing, blank and text give 0', \App\Support\Input::int(null) === 0 && \App\Support\Input::int('') === 0 && \App\Support\Input::int('abc') === 0);
    check('a number with trailing text keeps its leading digits, as before', \App\Support\Input::int('12abc') === 12);
}
echo $fail ? "$fail FAILED\n" : "All passed\n";
exit($fail ? 1 : 0);
