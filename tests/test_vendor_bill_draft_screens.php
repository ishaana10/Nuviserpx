<?php
// Vendor bill screens: Save as Draft and Post Bill (with a confirmation), a Draft/Posted label and a Show filter on the list.
echo "=== TEST: vendor bill draft screens ===\n";
$form = file_get_contents(__DIR__ . '/../admin/purchases/manage_bill.php');
$list = file_get_contents(__DIR__ . '/../admin/purchases/vendor_bills.php');
$checks = [
    'the form has a Save as Draft button' => str_contains($form, 'id="btn_save_draft"'),
    'the form has a Post Bill button that asks first' => str_contains($form, 'id="btn_post_bill"') && (bool)preg_match('/nvConfirm\(/', $form),
    'a posted bill keeps a plain Save button, not Save as Draft' => str_contains($form, '$nv_is_posted_edit'),
    'the list filters through the fixed-clause helper' => str_contains($list, 'PurchaseService::billStatusFilterSql('),
    'the list has a Show filter with Draft and Posted' => str_contains($list, 'name="show"') && str_contains($list, "'draft' =>") && str_contains($list, "'posted' =>"),
    'the list has a Posting column showing Draft or Posted' => str_contains($list, '<th>Posting</th>') && str_contains($list, '>DRAFT<') && str_contains($list, '>POSTED<'),
    'a draft row offers Review and post' => str_contains($list, 'Review and post'),
];
$fail = 0;
foreach ($checks as $label => $ok) { echo ($ok ? "  ✓ " : "  ✗ FAILED: ") . $label . "\n"; $fail += $ok ? 0 : 1; }
exit($fail ? 1 : 0);
