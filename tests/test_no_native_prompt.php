<?php
/** Admin pages use the app's own input dialog (nvPrompt), never the browser's prompt(), which some browsers drop silently. Run: php tests/test_no_native_prompt.php */
$root = dirname(__DIR__);
$js = (string)file_get_contents("$root/dist/js/script.js");
$fail = [];
if (strpos($js, 'window.nvPrompt') === false) { $fail[] = 'dist/js/script.js has no nvPrompt helper'; }
if (strpos($js, "$('<div>').text(String(msg)).html()") === false) { $fail[] = 'nvPrompt must escape its message'; }
if (strpos($js, 'nvPrompt') !== false && !preg_match('/nvPrompt[\s\S]{0,1500}\.val\(/', $js)) { $fail[] = 'nvPrompt must pass the typed value to its callback'; }
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/admin"));
foreach ($it as $f) {
    if (!$f->isFile() || substr($f->getFilename(), -4) !== '.php') { continue; }
    foreach (file($f->getPathname()) as $n => $line) {
        if (preg_match('/(?<![\w.$])(window\.)?prompt\(/', $line) && strpos($line, 'function prompt') === false) {
            $fail[] = str_replace("$root/", '', $f->getPathname()) . ':' . ($n + 1);
        }
    }
}
if ($fail) { fwrite(STDERR, "FAIL: " . implode("\n      ", $fail) . "\n"); exit(1); }
echo "  ✓ no admin page calls the browser's prompt()\n  ✓ nvPrompt helper exists, escapes the message and returns the typed value\n\nAll checks passed.\n";
