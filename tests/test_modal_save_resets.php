<?php
/** A modal form that stops on its own check (nothing sent) must not leave Save stuck on "Saving…". Run: php tests/test_modal_save_resets.php */
$root = dirname(__DIR__);
function check(bool $c, string $l): void { if (!$c) { fwrite(STDERR, "FAIL: $l\n"); exit(1); } echo "  ✓ $l\n"; }
$js = (string)file_get_contents("$root/dist/js/nuvis-ui.js");
check(preg_match('/NV\.submitModal = function.*?\n    };/s', $js, $m) === 1, 'submitModal found');
$body = $m[0];
$after = substr($body, (int)strpos($body, '$forms.submit()'));
check(strpos($body, '$forms.submit()') !== false, 'submitModal submits the form');
check(strpos($after, "#preloader") !== false && strpos($after, 'NV.setSaving($modal.find(\'#submit\'), false)') !== false,
    'after submitting, if the form started no request (no loader), Save is reset');
echo "All checks passed.\n";
