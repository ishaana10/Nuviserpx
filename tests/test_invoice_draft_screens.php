<?php
// Invoice screens: Save as Draft and Post Invoice (with a confirmation), a Draft/Posted label and filter on the list,
// and no receipts or emails offered for a draft.
echo "=== TEST: invoice draft screens ===\n";
$form = file_get_contents(__DIR__ . '/../admin/invoices/manage_invoice.php');
$list = file_get_contents(__DIR__ . '/../admin/invoices/index.php');
$view = file_get_contents(__DIR__ . '/../admin/invoices/view.php');
$checks = [
    'the form has a Save as Draft button' => str_contains($form, 'id="btn_save_draft"') && str_contains($form, 'Save as Draft'),
    'the form has a Post Invoice button' => str_contains($form, 'id="btn_post_invoice"'),
    'posting asks for confirmation first' => (bool)preg_match('/btn_post_invoice.{0,200}nvConfirm\(/s', $form),
    'the form sends a status field' => str_contains($form, 'name="status" id="inv_status"'),
    'an already posted invoice keeps the plain Save Invoice button' => str_contains($form, '$nv_is_posted_edit'),
    'the list filters by status through the fixed-clause helper' => str_contains($list, 'InvoiceService::statusFilterSql('),
    'the list has a Show filter with Draft and Posted' => str_contains($list, 'name="show"') && str_contains($list, "'draft' =>") && str_contains($list, "'posted' =>"),
    'the list has a Posting column showing Draft or Posted' => str_contains($list, '<th>Posting</th>') && str_contains($list, '>DRAFT<') && str_contains($list, '>POSTED<'),
    'a draft row offers Review and post, not Send Email or Record Receipt' => str_contains($list, 'Review and post') && str_contains($list, '!$nv_is_draft'),
    'the view page offers Review and post for a draft and hides receipts and email' => str_contains($view, 'Review and post') && str_contains($view, "\$invoice['status'] !== 'draft'"),
];
$fail = 0;
foreach ($checks as $label => $ok) {
    echo ($ok ? "  ✓ " : "  ✗ FAILED: ") . $label . "\n";
    $fail += $ok ? 0 : 1;
}
exit($fail ? 1 : 0);
