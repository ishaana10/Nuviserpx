<?php
/** Pages must not ask can_access() for a "_save" key: permissions are _create / _edit / _delete. Run: php tests/test_no_phantom_permission_keys.php */
$root = dirname(__DIR__);
$bad = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/admin"));
foreach ($it as $f) {
    if (!$f->isFile() || substr($f->getFilename(), -4) !== '.php') { continue; }
    foreach (file($f->getPathname()) as $n => $line) {
        if (preg_match("/can_access\('[a-z_]+_(save|add|update)'\)/", $line)) { $bad[] = str_replace("$root/", '', $f->getPathname()) . ':' . ($n + 1); }
    }
}
if ($bad) { fwrite(STDERR, "FAIL: phantom permission keys at " . implode(', ', $bad) . "\n"); exit(1); }
echo "  ✓ no can_access() call uses a _save/_add/_update key\n\nAll 1 checks passed.\n";
