<?php
// Bank reconciliation: real dates, plain amounts, single values where a single value belongs, a locked (reconciled)
// reconciliation really is locked, ids that don't exist say so, and a refused request changes nothing.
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
\App\Services\ChartProvisioner::provision($c, 1);
$c->query("INSERT INTO users (id, firstname, lastname, username, password) VALUES (1,'A','B','u','x')");
$S = new SystemSettings();
$svc = new \App\Services\BankReconciliationService($c, $S);
$bank = (int)($c->query("SELECT id FROM account_list WHERE tenant_id=1 AND type='Bank' AND delete_flag=0 LIMIT 1")->fetch_row()[0] ?? 0);
if (!$bank) { $c->query("INSERT INTO account_list (tenant_id,code,name,type,status,delete_flag) VALUES (1,'1099','Test Bank','Bank',1,0)") or die($c->error); $bank = (int)$c->insert_id; }
$other = (int)$c->query("SELECT id FROM account_list WHERE tenant_id=1 AND type NOT IN ('Bank') AND LOWER(type) NOT LIKE '%cash%' AND delete_flag=0 LIMIT 1")->fetch_row()[0];
$run = function (callable $f) { try { return json_decode($f(), true); } catch (\Throwable $e) { return ['status' => 'CRASH ' . $e->getMessage()]; } };
$cnt = fn($t) => (int)$c->query("SELECT COUNT(*) FROM $t")->fetch_row()[0];
$start = fn(array $o = []) => $run(fn() => $svc->startReconciliation($o + ['account_id' => (string)$bank, 'statement_date' => '2026-03-31', 'opening_balance' => '0', 'closing_balance' => '100', 'notes' => 'n']));
$refStart = function (string $name, array $o) use ($start, $cnt) { $n = $cnt('bank_reconciliations'); check($name, ($start($o)['status'] ?? '') === 'failed' && $cnt('bank_reconciliations') === $n); };

$refStart('31 February as the statement date is refused', ['statement_date' => '2026-02-31']);
$refStart('text as the statement date is refused', ['statement_date' => 'march']);
foreach (['opening_balance', 'closing_balance'] as $f) { $refStart("1e3 as $f is refused", [$f => '1e3']); $refStart("text as $f is refused", [$f => 'abc']); }
foreach (['account_id', 'statement_date', 'opening_balance', 'closing_balance', 'notes'] as $f) $refStart("a list as $f is refused", [$f => ['1']]);
$refStart('a non-bank account is refused', ['account_id' => (string)$other]);
$refStart('notes over 2000 characters are refused', ['notes' => str_repeat('n', 2001)]);
$r = $start();
check('a good reconciliation starts', ($r['status'] ?? '') === 'success');
$rid = (int)$r['id'];
check('a negative closing balance is allowed (overdrawn)', ($start(['closing_balance' => '-50.25'])['status'] ?? '') === 'success');

$upd = fn(array $o = []) => $run(fn() => $svc->updateReconciliation($o + ['id' => (string)$rid, 'statement_date' => '2026-03-31', 'opening_balance' => '0', 'closing_balance' => '100', 'notes' => 'n']));
check('31 February is refused on update', ($upd(['statement_date' => '2026-02-31'])['status'] ?? '') === 'failed');
check('1e3 is refused on update', ($upd(['closing_balance' => '1e3'])['status'] ?? '') === 'failed');
check('a list id is refused on update', ($upd(['id' => [(string)$rid]])['status'] ?? '') === 'failed');
check('updating a reconciliation that does not exist is refused', ($upd(['id' => '99999'])['status'] ?? '') === 'failed');
check('a good update works', ($upd(['notes' => 'edited'])['status'] ?? '') === 'success');

$lines = fn(array $o = []) => $run(fn() => $svc->addStatementLines($o + ['reconciliation_id' => (string)$rid, 'line_date' => ['2026-03-05'], 'description' => ['Deposit'], 'reference' => ['R1'], 'amount' => ['100']]));
$refLines = function (string $name, array $o) use ($lines, $cnt) { $n = $cnt('bank_statement_lines'); check($name, ($lines($o)['status'] ?? '') === 'failed' && $cnt('bank_statement_lines') === $n); };
$refLines('31 February as a line date is refused', ['line_date' => ['2026-02-31']]);
$refLines('text as a line date is refused', ['line_date' => ['soon']]);
$refLines('1e3 as a line amount is refused', ['amount' => ['1e3']]);
$refLines('text as a line amount is refused', ['amount' => ['abc']]);
$refLines('a list inside a line amount is refused', ['amount' => [['1']]]);
$refLines('a list inside a description is refused', ['description' => [['x']]]);
$refLines('a list as the reconciliation id is refused', ['reconciliation_id' => [(string)$rid]]);
$refLines('a description over 255 characters is refused', ['description' => [str_repeat('d', 256)]]);
$refLines('a reference over 100 characters is refused', ['reference' => [str_repeat('r', 101)]]);
$refLines('a line with a bad second row refuses the whole batch', ['line_date' => ['2026-03-05', '2026-02-31'], 'amount' => ['10', '20'], 'description' => ['a', 'b'], 'reference' => ['', '']]);
check('lines for a reconciliation that does not exist are refused', ($lines(['reconciliation_id' => '99999'])['status'] ?? '') === 'failed');
$ok = $lines();
check('a good line is added', ($ok['status'] ?? '') === 'success' && ($ok['added'] ?? 0) === 1);
$lid = (int)$c->query("SELECT id FROM bank_statement_lines WHERE reconciliation_id=$rid LIMIT 1")->fetch_row()[0];

// a posted journal that moves the bank
$j = new \App\Services\JournalService($c, $S);
$jr = json_decode($j->saveJournal(['journal_date' => '2026-03-05', 'description' => 'Deposit', 'status' => 'posted', 'account_id' => [(string)$bank, (string)$other], 'debit' => ['100', ''], 'credit' => ['', '100'], 'line_description' => ['', ''], 'tax_rate' => ['No Tax (0%)', 'No Tax (0%)']]), true);
$jid = (int)($jr['id'] ?? 0);
$dr = json_decode($j->saveJournal(['journal_date' => '2026-03-05', 'description' => 'Draft', 'status' => 'draft', 'account_id' => [(string)$bank, (string)$other], 'debit' => ['100', ''], 'credit' => ['', '100'], 'line_description' => ['', ''], 'tax_rate' => ['No Tax (0%)', 'No Tax (0%)']]), true);
$did = (int)($dr['id'] ?? 0);
$match = fn(array $o = []) => $run(fn() => $svc->matchLine($o + ['statement_line_id' => (string)$lid, 'journal_id' => (string)$jid]));
$matched = fn() => (int)$c->query("SELECT COUNT(*) FROM bank_reconciliation_matches")->fetch_row()[0];
check('a list as the statement line id is refused', ($match(['statement_line_id' => [(string)$lid]])['status'] ?? '') === 'failed' && $matched() === 0);
check('a list as the journal id is refused', ($match(['journal_id' => [(string)$jid]])['status'] ?? '') === 'failed' && $matched() === 0);
check('a draft journal cannot be matched', ($match(['journal_id' => (string)$did])['status'] ?? '') === 'failed' && $matched() === 0);
check('a good match works', ($match()['status'] ?? '') === 'success' && $matched() === 1);

$un = fn($id) => $run(fn() => $svc->unmatchLine($id));
check('unmatching a line that does not exist is refused', ($un(99999)['status'] ?? '') === 'failed');
$fin = $run(fn() => $svc->finalize($rid));
check('a balanced reconciliation is finalized', ($fin['status'] ?? '') === 'success');
check('finalizing again says it is already finalized', ($run(fn() => $svc->finalize($rid))['status'] ?? '') === 'failed');
check('a finalized reconciliation cannot have a line unmatched', ($un($lid)['status'] ?? '') === 'failed' && $matched() === 1);
check('a finalized reconciliation cannot have a line deleted', ($run(fn() => $svc->deleteStatementLine($lid))['status'] ?? '') === 'failed' && (int)$c->query("SELECT COUNT(*) FROM bank_statement_lines WHERE id=$lid")->fetch_row()[0] === 1);
check('a finalized reconciliation cannot be deleted', ($run(fn() => $svc->deleteReconciliation($rid))['status'] ?? '') === 'failed' && (int)$c->query("SELECT COUNT(*) FROM bank_reconciliations WHERE id=$rid")->fetch_row()[0] === 1);
check('reopening a reconciliation that does not exist is refused', ($run(fn() => $svc->reopen(99999))['status'] ?? '') === 'failed');
check('a reconciliation can be reopened', ($run(fn() => $svc->reopen($rid))['status'] ?? '') === 'success');
check('a line can be unmatched once reopened', ($un($lid)['status'] ?? '') === 'success' && $matched() === 0);
check('reopening one that is not finalized is refused', ($run(fn() => $svc->reopen($rid))['status'] ?? '') === 'failed');
check('deleting a statement line that does not exist is refused', ($run(fn() => $svc->deleteStatementLine(99999))['status'] ?? '') === 'failed');
check('a line can be deleted', ($run(fn() => $svc->deleteStatementLine($lid))['status'] ?? '') === 'success');
check('deleting a reconciliation that does not exist is refused', ($run(fn() => $svc->deleteReconciliation(99999))['status'] ?? '') === 'failed');
check('an open reconciliation can be deleted', ($run(fn() => $svc->deleteReconciliation($rid))['status'] ?? '') === 'success');
