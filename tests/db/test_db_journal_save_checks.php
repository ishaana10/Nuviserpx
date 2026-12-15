<?php
// Manual journals post straight to the ledger: a real date (31 February must not roll over), plain debit/credit numbers, list values
// refused (a list id used to edit journal 1, a list account used account 1), a known status, and a refused journal leaves nothing behind.
require __DIR__ . '/_harness.php';
class SystemSettings {
    public function active_tenant_id() { return 1; }
    public function userdata($k = '') { return $k === 'id' ? 1 : null; }
    public function log_audit(...$a) {}
    public function set_flashdata(...$a) {}
    public function base_currency($t = null) { return 'FJD'; }
    public function currency_tag() { return 'FJD'; }
}
[$c, $db] = nv_fresh_db();
(new \App\Database\LegacySchemaCatchup($c))->run();
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$c->query("DELETE FROM account_list WHERE tenant_id = 1"); \App\Services\ChartProvisioner::provision($c, 1);
$accts = array_column($c->query("SELECT id FROM account_list WHERE tenant_id = 1 AND delete_flag = 0 ORDER BY id LIMIT 2")->fetch_all(MYSQLI_ASSOC), 'id');
[$a1, $a2] = $accts;
$svc = new \App\Services\JournalService($c, new SystemSettings());
$good = ['journal_date' => '2026-03-02', 'description' => 'Test journal', 'status' => 'posted',
    'account_id' => [(string)$a1, (string)$a2], 'debit' => ['100', ''], 'credit' => ['', '100'], 'line_description' => ['', ''], 'tax_rate' => ['No Tax (0%)', 'No Tax (0%)']];
$save = function (array $o = []) use ($svc, $good) {
    try { return json_decode($svc->saveJournal($o + $good), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . get_class($e) . ' ' . $e->getMessage()]; }
};
$st = fn(array $o = []) => $save($o)['status'] ?? '';
$jrn = fn() => (int)$c->query("SELECT COUNT(*) FROM journal_entries WHERE tenant_id = 1")->fetch_row()[0];
$items = fn() => (int)$c->query("SELECT COUNT(*) FROM journal_items")->fetch_row()[0];
$refused = function (string $name, array $o) use ($st, $jrn, $items) { $j = $jrn(); $i = $items(); check($name, $st($o) === 'failed' && $jrn() === $j && $items() === $i); };

$refused('31 February as the journal date is refused', ['journal_date' => '2026-02-31']);
$refused('31 April as the journal date is refused', ['journal_date' => '2026-04-31']);
$refused('text as the journal date is refused', ['journal_date' => 'tomorrow']);
$refused('an auto-reversing date of 31 June is refused', ['auto_reversing_date' => '2026-06-31']);
$refused('an auto-reversing date typed as text is refused', ['auto_reversing_date' => 'later']);
$refused('a status that is not draft or posted is refused', ['status' => 'hacked']);
foreach (['1e2', 'abc', '-5'] as $bad) $refused("a debit of '$bad' is refused", ['debit' => [$bad, ''], 'credit' => ['', '100']]);
foreach (['1e2', 'abc'] as $bad) $refused("a credit of '$bad' is refused", ['credit' => ['', $bad]]);
foreach (['journal_date', 'description', 'status', 'id', 'auto_reversing_date', 'tax_mode', 'default_narration', 'show_cash_basis'] as $f) $refused("a list as $f is refused, not a crash", [$f => ['x']]);
$refused('a list as an account is refused, not read as account 1', ['account_id' => [['x'], (string)$a2]]);
$refused('a list inside a debit is refused', ['debit' => [['100'], '']]);
$refused('a list inside a line description is refused', ['line_description' => [['x'], '']]);
$refused('a narration over 1000 characters is refused', ['description' => str_repeat('n', 1001)]);
$refused('a tax mode over 50 characters is refused', ['tax_mode' => str_repeat('t', 51)]);
$refused('a line description over 500 characters is refused', ['line_description' => [str_repeat('d', 501), '']]);
$refused('an unbalanced journal is refused', ['credit' => ['', '90']]);

$n = $jrn();
$r = $save();
check('a good journal is posted', ($r['status'] ?? '') === 'success' && $jrn() === $n + 1);
$id = (int)($r['id'] ?? 0);
check('a draft is saved', $st(['status' => 'draft', 'description' => 'A draft']) === 'success');
$d = $save(['status' => 'draft', 'description' => 'Draft to edit']);
$did = (int)$d['id'];
$before = $c->query("SELECT description FROM journal_entries WHERE id = $id")->fetch_row()[0];
check('a list as the id does not edit another journal', $st(['id' => [(string)$did], 'description' => 'Hijacked']) === 'failed' && $c->query("SELECT description FROM journal_entries WHERE id = $id")->fetch_row()[0] === $before && $c->query("SELECT description FROM journal_entries WHERE id = $did")->fetch_row()[0] === 'Draft to edit');
check('a draft can be edited', $st(['id' => (string)$did, 'status' => 'draft', 'description' => 'Draft edited']) === 'success' && $c->query("SELECT description FROM journal_entries WHERE id = $did")->fetch_row()[0] === 'Draft edited');
check('an edit of a journal that does not exist is refused', $st(['id' => '99999']) === 'failed');

// reversal date and opening balances
$rev = fn($date) => json_decode($svc->reverseJournal($id, $date), true)['status'] ?? '';
check('31 February as a reversal date is refused', $rev('2026-02-31') === 'failed');
check('text as a reversal date is refused', $rev('whenever') === 'failed');
$ob = fn(array $o) => json_decode($svc->postOpeningBalances($o + ['as_at' => '2026-01-01', 'account_id' => [(string)$a1], 'debit' => ['50'], 'credit' => ['']]), true)['status'] ?? '';
$j0 = $jrn();
check('31 February as the opening-balance date is refused', $ob(['as_at' => '2026-02-31']) === 'failed' && $jrn() === $j0);
check('an opening balance of 1e2 is refused', $ob(['debit' => ['1e2']]) === 'failed' && $jrn() === $j0);
check('an opening balance of text is refused', $ob(['debit' => ['abc']]) === 'failed' && $jrn() === $j0);
check('a list as an opening-balance account is refused', $ob(['account_id' => [['x']]]) === 'failed' && $jrn() === $j0);
check('good opening balances are posted', $ob([]) === 'success');
