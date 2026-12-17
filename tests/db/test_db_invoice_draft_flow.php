<?php
// Invoice drafts: a draft is saved without touching the ledger, posting it turns the same invoice and journal live (no
// duplicates), a posted invoice cannot go back to draft, and the list filter only ever builds one of its fixed clauses.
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
$inv = new \App\Services\InvoiceService($c, new SystemSettings());
$good = ['party_id' => '1', 'invoice_date' => '2026-03-10', 'due_date' => '2026-04-09', 'tax_type' => 'exclusive', 'discount' => '0',
    'item_name' => ['Consulting'], 'item_desc' => [''], 'item_qty' => ['2'], 'item_price' => ['100'], 'item_discount_pct' => ['0'], 'item_tax_rate' => ['10'],
    'subtotal' => '200', 'tax_amount' => '20', 'total' => '220'];
$save = fn(array $o) => json_decode($inv->saveInvoice($o + $good), true);
$row = fn(int $id) => $c->query("SELECT status, journal_id FROM invoice_list WHERE id = $id")->fetch_assoc();
$jstatus = fn(int $jid) => (string)($c->query("SELECT status FROM journal_entries WHERE id = $jid")->fetch_row()[0] ?? '');
$invCount = fn() => (int)$c->query("SELECT COUNT(*) FROM invoice_list")->fetch_row()[0];
$jCount = fn() => (int)$c->query("SELECT COUNT(*) FROM journal_entries")->fetch_row()[0];

$d = $save(['status' => 'draft']);
$id = (int)($d['id'] ?? 0);
check('a draft saves', ($d['status'] ?? '') === 'success' && $id > 0);
$r = $row($id);
check('the draft is stored as a draft', ($r['status'] ?? '') === 'draft');
check('its journal is a draft, so the ledger does not count it', $jstatus((int)$r['journal_id']) === 'draft');
$ni = $invCount(); $nj = $jCount();
$p = $save(['id' => (string)$id, 'status' => 'unpaid']);
$r = $row($id);
check('posting the draft succeeds', ($p['status'] ?? '') === 'success');
check('the same invoice is now posted (unpaid)', ($r['status'] ?? '') === 'unpaid');
check('its journal is now posted', $jstatus((int)$r['journal_id']) === 'posted');
check('posting made no second invoice or journal', $invCount() === $ni && $jCount() === $nj);
$back = $save(['id' => (string)$id, 'status' => 'draft']);
check('a posted invoice cannot go back to draft', ($back['status'] ?? '') === 'failed' && ($row($id)['status'] ?? '') === 'unpaid' && $jstatus((int)$r['journal_id']) === 'posted');
$again = $save(['id' => (string)$id, 'status' => 'unpaid']);
check('a posted invoice can still be edited and kept posted', ($again['status'] ?? '') === 'success');

// The list filter: only fixed clauses, anything else shows everything.
$f = fn($v) => \App\Services\InvoiceService::statusFilterSql($v);
check('no filter builds nothing', $f('') === '' && $f(null) === '');
check('draft', $f('draft') === " AND i.status = 'draft'");
check('posted covers every posted status but not draft or cancelled', $f('posted') === " AND i.status IN ('unpaid','partially_paid','paid')");
check('unpaid, part paid, paid and cancelled each filter on their own', $f('unpaid') === " AND i.status = 'unpaid'" && $f('partially_paid') === " AND i.status = 'partially_paid'" && $f('paid') === " AND i.status = 'paid'" && $f('cancelled') === " AND i.status = 'cancelled'");
check('an unknown value builds nothing', $f("x' OR 1=1 --") === '' && $f('Draft') === '' && $f('all') === '');
check('a list builds nothing', $f(['draft']) === '');
exit($GLOBALS['nv_fail'] ? 1 : 0);
