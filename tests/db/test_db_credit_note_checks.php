<?php
// Raising and refunding a credit note: a real date (31 February must not roll over into March), list values refused, and a
// refused request leaves no note, no journal and no change on the invoice.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : ($k === 'type' ? 1 : null); }
    public function is_super_admin() { return true; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
    public function currency_tag() { return 'FJD'; }
    public function can_access($p) { return true; }
}
$_SESSION['userdata'] = ['id' => 1, 'type' => 1, 'login_type' => 1];
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("DELETE FROM account_list WHERE tenant_id = 1"); \App\Services\ChartProvisioner::provision($c, 1);
$c->query("INSERT INTO party_list (id,tenant_id,party_code,name,email,type) VALUES (1,1,'C1','Alpha','a@x.fj','customer')");
$s = new SystemSettings();
$inv = new \App\Services\InvoiceService($c, $s); $cn = new \App\Services\CreditNoteService($c, $s);
$r = json_decode($inv->saveInvoice(['party_id' => 1, 'invoice_date' => '2026-03-10', 'due_date' => '2026-04-09', 'tax_type' => 'exclusive', 'discount' => 0, 'status' => 'unpaid',
    'item_name' => ['Consulting'], 'item_desc' => [''], 'item_qty' => [2], 'item_price' => [100], 'item_discount_pct' => [0], 'item_tax_rate' => [0], 'subtotal' => 200, 'tax_amount' => 0, 'total' => 200]), true);
$invId = (int)$r['id'];
$c->query("UPDATE invoice_list SET paid_amount = 200, status = 'paid' WHERE id = $invId");   // paid in full, so a note can be refunded
$good = ['note_type' => 'credit', 'document_id' => (string)$invId, 'note_date' => '2026-03-28', 'reason' => 'Faulty',
    'line_desc' => ['Returned'], 'line_qty' => ['1'], 'line_price' => ['40'], 'line_tax' => ['0'], 'line_product' => ['0'], 'line_return' => ['0']];
$issue = function (array $o = []) use ($cn, $good) {
    try { return json_decode($cn->issue($o + $good), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . get_class($e)]; }
};
$st = fn(array $o = []) => $issue($o)['status'] ?? '';
$notes = fn() => (int)$c->query("SELECT COUNT(*) FROM credit_notes")->fetch_row()[0];
$jrn = fn() => (int)$c->query("SELECT COUNT(*) FROM journal_entries")->fetch_row()[0];
$cred = fn() => (float)$c->query("SELECT credited_amount FROM invoice_list WHERE id = $invId")->fetch_row()[0];
$refused = function (string $name, array $o) use ($st, $notes, $jrn, $cred) {
    $n = $notes(); $j = $jrn(); $cr = $cred();
    check($name, $st($o) === 'failed' && $notes() === $n && $jrn() === $j && $cred() === $cr);
};
$refused('31 February as the note date is refused', ['note_date' => '2026-02-31']);
$refused('31 April as the note date is refused', ['note_date' => '2026-04-31']);
$refused('text as the note date is refused', ['note_date' => 'soon']);
$refused('a list as the note date is refused, not a crash', ['note_date' => ['2026-03-28']]);
$refused('a list as the document is refused, not a crash', ['document_id' => [(string)$invId]]);
$refused('a list as the reason is refused, not a crash', ['reason' => ['x']]);
$refused('a list as the note type is refused, not a crash', ['note_type' => ['credit']]);
$refused('a list inside a line quantity is refused, not a crash', ['line_qty' => [['1']]]);
$refused('a list inside a line description is refused, not a crash', ['line_desc' => [['x']]]);
$refused('a quantity of 1e3 is refused', ['line_qty' => ['1e3']]);
$refused('a note larger than the invoice owes is refused', ['line_price' => ['5000']]);
check('a good note is raised', $st() === 'success' && $notes() === 1 && $cred() === 40.0);
$nid = (int)$c->query("SELECT id FROM credit_notes LIMIT 1")->fetch_row()[0];
$refund = function (array $o = []) use ($cn, $nid) {
    $g = ['note_id' => (string)$nid, 'refund_date' => '2026-03-29', 'amount' => '10', 'method' => 'bank_transfer', 'reference' => ''];
    try { return json_decode($cn->refund($o + $g), true)['status'] ?? ''; } catch (\Throwable $e) { return 'CRASH ' . get_class($e); }
};
$refs = fn() => (int)$c->query("SELECT COUNT(*) FROM credit_note_refunds")->fetch_row()[0];
$rb = $refs();
foreach ([['refund_date', '2026-02-31'], ['refund_date', 'x'], ['refund_date', ['2026-03-29']], ['amount', '1e1'], ['amount', ['10']], ['amount', '-5'], ['note_id', ['1']], ['method', ['x']], ['reference', ['x']], ['bank_account_id', ['1']]] as [$f, $v]) {
    check("a refund with $f of " . json_encode($v) . " is refused", $refund([$f => $v]) === 'failed' && $refs() === $rb);
}
check('a good refund is recorded', $refund() === 'success' && $refs() === $rb + 1);
