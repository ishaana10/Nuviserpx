<?php
/** Admin pages use the app's own confirm dialog (nvConfirm / _conf), never the browser's confirm(). Run: php tests/test_no_native_confirm.php */
$root = dirname(__DIR__);
$js = (string)file_get_contents("$root/dist/js/script.js");
$fail = [];
if (strpos($js, 'window.nvConfirm') === false) { $fail[] = 'dist/js/script.js has no nvConfirm helper'; }
if (strpos($js, "$('<div>').text(String(msg)).html()") === false) { $fail[] = 'nvConfirm must escape its message'; }
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/admin"));
foreach ($it as $f) {
    if (!$f->isFile() || substr($f->getFilename(), -4) !== '.php') { continue; }
    foreach (file($f->getPathname()) as $n => $line) {
        if (preg_match('/(?<![\w.$])(window\.)?confirm\(/', $line) && strpos($line, 'function confirm') === false) {
            $fail[] = str_replace("$root/", '', $f->getPathname()) . ':' . ($n + 1);
        }
    }
}
if ($fail) { fwrite(STDERR, "FAIL: " . implode("\n      ", $fail) . "\n"); exit(1); }
echo "  ✓ no admin page calls the browser's confirm()\n  ✓ nvConfirm helper exists and escapes the message\n\nAll 2 checks passed.\n";
