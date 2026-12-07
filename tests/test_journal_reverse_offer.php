<?php
/** The journal list only offers Reverse on a journal that can still be reversed: not one that already has a reversal. Run: php tests/test_journal_reverse_offer.php */
$src = (string)file_get_contents(dirname(__DIR__) . '/admin/journals/index.php');
$fail = [];
if (!preg_match('/reversed_by|is_reversed/', $src)) { $fail[] = 'the list query does not know whether a journal was already reversed'; }
if (!preg_match('/if \(\$st === \'posted\' && !\$src && empty\(\$r\[\'reverses_id\'\]\) && empty\(\$r\[\'(reversed_by|is_reversed)\'\]\)\):/', $src)) { $fail[] = 'the Reverse menu item does not hide for an already-reversed journal'; }
if ($fail) { fwrite(STDERR, "FAIL: " . implode("\n      ", $fail) . "\n"); exit(1); }
echo "  ✓ Reverse is hidden once a journal has a reversal\n\nAll checks passed.\n";
