<?php
// Vendor bill drafts: a draft books nothing, posting it makes the same bill and journal live, a posted bill cannot go
// back to a draft, and the list filter only ever builds one of its fixed clauses.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function currency_tag($t = null) { return ' (USD)'; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("DELETE FROM account_list WHERE tenant_id = 1"); \App\Services\ChartProvisioner::provision($c, 1);
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("INSERT INTO party_list (id, tenant_id, party_code, name, type) VALUES (10, 1, 'V1', 'Vendor One', 'vendor')");
$pur = new \App\Services\PurchaseService($c, new SystemSettings());
$good = ['vendor_id' => '10', 'bill_date' => '2026-03-02', 'due_date' => '2026-04-01', 'discount' => '0',
    'item_name' => ['Bolts'], 'item_desc' => [''], 'item_qty' => ['10'], 'item_price' => ['2.50'], 'item_tax_rate' => ['10'], 'product_id' => ['']];
$save = fn(array $o) => json_decode($pur->saveVendorBill($o + $good), true);
$row = fn(int $id) => $c->query("SELECT status, journal_id FROM vendor_bill_list WHERE id = $id")->fetch_assoc();
$jstatus = fn($jid) => (string)($c->query("SELECT status FROM journal_entries WHERE id = " . (int)$jid)->fetch_row()[0] ?? '');
$bills = fn() => (int)$c->query("SELECT COUNT(*) FROM vendor_bill_list")->fetch_row()[0];
$jn = fn() => (int)$c->query("SELECT COUNT(*) FROM journal_entries")->fetch_row()[0];

$d = $save(['status' => 'draft']);
$id = (int)($d['id'] ?? 0);
check('a draft saves', ($d['status'] ?? '') === 'success' && $id > 0);
$r = $row($id);
check('it is stored as a draft and its journal does not count', ($r['status'] ?? '') === 'draft' && $jstatus($r['journal_id']) !== 'posted');
$nb = $bills(); $nj = $jn();
$p = $save(['id' => (string)$id, 'status' => 'unpaid']);
$r = $row($id);
check('posting the draft makes the same bill unpaid and its journal posted', ($p['status'] ?? '') === 'success' && $r['status'] === 'unpaid' && $jstatus($r['journal_id']) === 'posted');
check('posting made no second bill or journal', $bills() === $nb && $jn() === $nj);
$back = $save(['id' => (string)$id, 'status' => 'draft']);
check('a posted bill cannot go back to a draft', ($back['status'] ?? '') === 'failed' && $row($id)['status'] === 'unpaid' && $jstatus($r['journal_id']) === 'posted');
check('a posted bill can still be edited and kept posted', ($save(['id' => (string)$id, 'status' => 'unpaid'])['status'] ?? '') === 'success');

$f = fn($v) => \App\Services\PurchaseService::billStatusFilterSql($v);
check('no filter builds nothing', $f('') === '' && $f(null) === '');
check('draft', $f('draft') === " AND b.status = 'draft'");
check('posted covers the posted statuses only', $f('posted') === " AND b.status IN ('unpaid','partially_paid','paid')");
check('single statuses', $f('unpaid') === " AND b.status = 'unpaid'" && $f('partially_paid') === " AND b.status = 'partially_paid'" && $f('paid') === " AND b.status = 'paid'" && $f('cancelled') === " AND b.status = 'cancelled'");
check('unknown values and lists build nothing', $f("x' OR 1=1 --") === '' && $f('Draft') === '' && $f(['draft']) === '');
exit($GLOBALS['nv_fail'] ? 1 : 0);
