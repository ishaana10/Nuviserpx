<?php
/** nvPrompt can insist on an answer: a blank reply keeps the dialog open with a message, instead of closing and doing nothing. Run: php tests/test_prompt_required.php */
$root = dirname(__DIR__);
$fail = [];
$js = (string)file_get_contents("$root/dist/js/script.js");
if (!preg_match('/window\.nvPrompt\s*=\s*function\s*\(msg,\s*def,\s*onOk,\s*opts\)/', $js)) { $fail[] = 'nvPrompt must accept a 4th argument, opts'; }
if (strpos($js, 'opts.required') === false) { $fail[] = 'nvPrompt must read opts.required'; }
if (strpos($js, 'nv_prompt_error') === false) { $fail[] = 'nvPrompt must show an inline message for a blank answer'; }
// Prompts that are allowed to be left blank or only show text.
$optional = ['Reference given by the tax authority (optional):', 'Send this private link to the customer'];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/admin"));
foreach ($it as $f) {
    if (!$f->isFile() || substr($f->getFilename(), -4) !== '.php') { continue; }
    $src = (string)file_get_contents($f->getPathname());
    $off = 0;
    while (($p = strpos($src, 'nvPrompt(', $off)) !== false) {
        $off = $p + 9; $depth = 1; $i = $off; $len = strlen($src);
        while ($i < $len && $depth > 0) { $c = $src[$i]; if ($c === '(') { $depth++; } elseif ($c === ')') { $depth--; } $i++; }
        $call = substr($src, $p, $i - $p);
        foreach ($optional as $o) { if (strpos($call, $o) !== false) { continue 2; } }
        if (!preg_match('/\{\s*required\s*:/', $call)) {
            $fail[] = str_replace("$root/", '', $f->getPathname()) . ': ' . substr(preg_replace('/\s+/', ' ', $call), 0, 70);
        }
    }
}
if ($fail) { fwrite(STDERR, "FAIL: " . implode("\n      ", $fail) . "\n"); exit(1); }
echo "  ✓ nvPrompt supports required answers\n  ✓ every reason, email and date prompt requires an answer\n\nAll checks passed.\n";
