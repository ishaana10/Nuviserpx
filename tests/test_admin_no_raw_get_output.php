<?php
// No admin page may print a URL or form value into the page unescaped (reflected XSS), e.g. as an input's value attribute.
$root = dirname(__DIR__);
$fail = 0;
function check($n, $c) { global $fail; echo ($c ? 'PASS' : 'FAIL') . " - $n\n"; if (!$c) { $fail++; } }
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/admin', FilesystemIterator::SKIP_DOTS));
$bad = [];
foreach ($it as $f) {
    if ($f->getExtension() !== 'php') continue;
    foreach (file($f->getPathname()) as $i => $line) {
        // a print statement that outputs the raw value, directly or as one branch of a ternary
        $prints = preg_match('~(<\?=|<\?php\s+echo|\becho)\s*[^;]*?(\?\s*)?\$_(GET|POST|REQUEST)\[[^\]]+\]\s*(:|\?>|;)~', $line);
        $safe = preg_match('~htmlspecialchars|\(int\)|intval|\(float\)|floatval|urlencode|json_encode|isset\(\$_(GET|POST|REQUEST)\[[^\]]+\]\)\s*\?\s*[\'"]~', $line);
        if ($prints && !$safe) $bad[] = str_replace($root . '/', '', $f->getPathname()) . ':' . ($i + 1);
    }
}
check('no admin page prints a raw $_GET/$_POST/$_REQUEST value' . ($bad ? ' (' . implode(', ', $bad) . ')' : ''), $bad === []);
check('the dead appointment-status page is gone', !is_file($root . '/admin/journals/update_status.php'));
foreach (['ems_export', 'fnpf_schedule'] as $pg) {
    $src = file_get_contents($root . "/admin/payroll/$pg.php");
    check("$pg: the download file name only keeps letters, digits, dots, dashes and underscores", (bool)preg_match("~preg_replace\('/\[\^A-Za-z0-9_\.-\]/'~", $src));
}
echo $fail ? "$fail FAILED\n" : "All passed\n";
exit($fail ? 1 : 0);
