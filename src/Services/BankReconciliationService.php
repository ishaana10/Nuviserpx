<?php

declare(strict_types=1);

namespace App\Services;

use mysqli;
use SystemSettings;

/**
 * BankReconciliationService — reconcile a bank/cash GL account against a bank statement.
 *
 * Flow:
 *   1. User picks a bank account (account_list.type = 'Bank' or containing 'cash')
 *      and starts a reconciliation with the statement's opening/closing balance and date.
 *   2. Statement lines are imported (CSV) or entered by hand. Amount is signed:
 *      positive = money in, negative = money out.
 *   3. Each statement line is matched to a posted journal entry that touches the bank
 *      account (matched on journal_entries.id — a stable PK — so core tables are untouched).
 *   4. When the matched book movement agrees with the statement movement
 *      (closing - opening), the reconciliation can be finalized.
 *
 * Signed bank movement of a journal on the bank account:
 *   debit lines (side 1) increase the bank balance (+), credit lines (side 2) decrease it (-).
 */
class BankReconciliationService
{
    public function __construct(
        private readonly mysqli $conn,
        private readonly SystemSettings $settings
    ) {}

    /** account_list types that are bank/cash accounts, mirroring LedgerService::classify. */
    /** Condition for bank/cash accounts. The queries that use it read `account_list` without an alias, so the default is unqualified. */
    private function bankAccountWhere(string $alias = ''): string
    {
        $p = $alias === '' ? '' : "{$alias}.";
        return "(LOWER({$p}`type`) = 'bank' OR LOWER({$p}`type`) LIKE '%cash%')";
    }

    /**
     * The amount a statement is compared with. A company-currency account compares base amounts. A foreign-currency
     * account's statement is in its own currency, so it compares the foreign amounts recorded on the lines; lines
     * with no foreign amount (a revaluation, or an entry made before the account was foreign) don't move it.
     */
    private function movementAmountSql(int $accountId): string
    {
        $foreign = (new FxService($this->conn, $this->settings))->bankCurrency($accountId) !== null;
        return $foreign ? "(CASE WHEN ji.currency IS NOT NULL AND ji.currency <> '' THEN COALESCE(ji.amount_fc, 0) ELSE 0 END)" : 'ji.amount';
    }

    /**
     * Signed book movement of one journal entry on a given bank account.
     * Positive = net debit (money in), negative = net credit (money out).
     */
    private function journalBankMovement(int $journal_id, int $account_id, int $tenant_id): float
    {
        $side = LedgerService::SIDE_SQL;
        $amt = $this->movementAmountSql($account_id);
        $sql = "SELECT COALESCE(SUM(CASE WHEN {$side} = 1 THEN {$amt} ELSE -{$amt} END),0) mv
                FROM journal_items ji
                INNER JOIN journal_entries j ON j.id = ji.journal_id
                LEFT JOIN group_list g ON g.id = ji.group_id
                WHERE ji.journal_id = ? AND ji.account_id = ? AND j.tenant_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return 0.0;
        }
        $stmt->bind_param('iii', $journal_id, $account_id, $tenant_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        return round((float)($row['mv'] ?? 0), 2);
    }

    /* ===================================================================
     *  Reconciliation sessions
     * =================================================================== */

    private static function realDate(string $d): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }

    private function fail(string $msg): string
    {
        return json_encode(['status' => 'failed', 'msg' => $msg]);
    }

    /** A plain signed amount that fits decimal(14,2), or null when it is not one. Blank is zero. */
    private static function signedAmount(mixed $v): ?float
    {
        $s = trim(str_replace(',', '', (string)$v));
        if ($s === '') {
            return 0.0;
        }
        if (!preg_match('/^-?(\d+\.?\d*|\.\d+)$/', $s) || abs((float)$s) > 999999999999.99) {
            return null;
        }
        return round((float)$s, 2);
    }

    /** The statement date, balances and notes of a reconciliation form, or a failure message. @return array{0:string,1:float,2:float,3:string}|string */
    private function sessionFields(array $post)
    {
        foreach (['statement_date', 'opening_balance', 'closing_balance', 'notes'] as $k) {
            if (isset($post[$k]) && !is_scalar($post[$k])) {
                return 'Some of the details are not in a valid form. Check them and try again.';
            }
        }
        $date = trim((string)($post['statement_date'] ?? ''));
        if ($date === '') {
            $date = date('Y-m-d');
        }
        if (!self::realDate($date)) {
            return 'Enter a real statement date.';
        }
        $opening = self::signedAmount($post['opening_balance'] ?? '');
        $closing = self::signedAmount($post['closing_balance'] ?? '');
        if ($opening === null || $closing === null) {
            return 'The opening and closing balances must be plain numbers.';
        }
        $notes = trim((string)($post['notes'] ?? ''));
        if (mb_strlen($notes) > 2000) {
            return 'The notes can be at most 2000 characters.';
        }
        return [$date, $opening, $closing, $notes];
    }

    public function startReconciliation(array $post): string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $user_id = (int)$this->settings->userdata('id');
        if (isset($post['account_id']) && !is_scalar($post['account_id'])) {
            return $this->fail('Please select a valid bank or cash account.');
        }
        $account_id = \App\Support\Input::int($post['account_id'] ?? 0);
        $f = $this->sessionFields($post);
        if (is_string($f)) {
            return $this->fail($f);
        }
        [$statement_date, $opening_balance, $closing_balance, $notes] = $f;

        // Validate it is actually a bank account.
        $acc = $this->conn->query("SELECT id FROM `account_list` WHERE id = {$account_id} AND tenant_id = {$tenant_id} AND delete_flag = 0 AND " . $this->bankAccountWhere());
        if (!$acc || $acc->num_rows == 0) {
            return $this->fail('Please select a valid bank or cash account.');
        }

        $st = $this->conn->prepare("INSERT INTO `bank_reconciliations` (tenant_id, account_id, statement_date, opening_balance, closing_balance, status, notes, created_by)
            VALUES (?, ?, ?, ?, ?, 'in_progress', ?, ?)");
        $ob = number_format($opening_balance, 2, '.', '');
        $cb = number_format($closing_balance, 2, '.', '');
        $st->bind_param('iissssi', $tenant_id, $account_id, $statement_date, $ob, $cb, $notes, $user_id);
        $st->execute();
        $rec_id = $this->conn->insert_id;

        if (!$rec_id) {
            return \App\Support\Db::fail($this->conn, 'Could not start reconciliation.');
        }
        $this->settings->set_flashdata('success', ' Reconciliation started.');
        return json_encode(['status' => 'success', 'id' => (int)$rec_id]);
    }

    /** The reconciliation's status, or null when it is not this company's. */
    private function recStatus(int $id): ?string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $r = $this->conn->query("SELECT status FROM `bank_reconciliations` WHERE id = {$id} AND tenant_id = {$tenant_id}");
        $row = $r ? $r->fetch_assoc() : null;
        return $row ? (string)$row['status'] : null;
    }

    public function updateReconciliation(array $post): string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        if (isset($post['id']) && !is_scalar($post['id'])) {
            return $this->fail('Reconciliation not found.');
        }
        $id = \App\Support\Input::int($post['id'] ?? 0);
        $f = $this->sessionFields($post);
        if (is_string($f)) {
            return $this->fail($f);
        }
        [$statement_date, $opening_balance, $closing_balance, $notes] = $f;
        $status = $this->recStatus($id);
        if ($status === null) {
            return $this->fail('Reconciliation not found.');
        }
        if ($status !== 'in_progress') {
            return $this->fail('Could not update (it is already finalized).');
        }

        $ob = number_format($opening_balance, 2, '.', '');
        $cb = number_format($closing_balance, 2, '.', '');
        $st = $this->conn->prepare("UPDATE `bank_reconciliations` SET statement_date = ?, opening_balance = ?, closing_balance = ?, notes = ?
            WHERE id = ? AND tenant_id = ? AND status = 'in_progress'");
        $st->bind_param('ssssii', $statement_date, $ob, $cb, $notes, $id, $tenant_id);
        if ($st->execute()) {
            $this->settings->set_flashdata('success', ' Reconciliation updated.');
            return json_encode(['status' => 'success']);
        }
        return $this->fail('Could not update the reconciliation.');
    }

    public function deleteReconciliation(int $id): string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $status = $this->recStatus($id);
        if ($status === null) {
            return $this->fail('Reconciliation not found.');
        }
        if ($status !== 'in_progress') {
            return $this->fail('A finalized reconciliation is locked. Reopen it before deleting it.');
        }
        // CASCADE removes statement lines + matches.
        $del = $this->conn->query("DELETE FROM `bank_reconciliations` WHERE id = {$id} AND tenant_id = {$tenant_id} AND status = 'in_progress'");
        if ($del) {
            $this->settings->set_flashdata('success', ' Reconciliation deleted.');
            return json_encode(['status' => 'success']);
        }
        return \App\Support\Db::fail($this->conn);
    }

    /* ===================================================================
     *  Statement lines
     * =================================================================== */

    /**
     * Add statement lines in bulk (from CSV import or the manual grid).
     * Expects parallel arrays: line_date[], description[], reference[], amount[].
     */
    public function addStatementLines(array $post): string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        if (isset($post['reconciliation_id']) && !is_scalar($post['reconciliation_id'])) {
            return $this->fail('Reconciliation not found or already finalized.');
        }
        $rec_id = \App\Support\Input::int($post['reconciliation_id'] ?? 0);
        if ($this->recStatus($rec_id) !== 'in_progress') {
            return $this->fail('Reconciliation not found or already finalized.');
        }

        $line_date = $post['line_date'] ?? null;
        if (!is_array($line_date)) {
            return $this->fail('No statement lines provided.');
        }
        foreach (['amount', 'description', 'reference'] as $k) {
            if (isset($post[$k]) && !is_array($post[$k])) {
                return $this->fail('The statement lines are not in a valid form.');
            }
        }
        // Check every line before saving any, so a bad row does not leave half a statement behind.
        $rows = [];
        foreach ($line_date as $k => $d) {
            $n = (int)$k + 1;
            $cells = [$d, $post['amount'][$k] ?? '', $post['description'][$k] ?? '', $post['reference'][$k] ?? ''];
            foreach ($cells as $cell) {
                if (!is_scalar($cell) && $cell !== null) {
                    return $this->fail("Line {$n}: the statement lines are not in a valid form.");
                }
            }
            $ld = trim((string)$d);
            $amt = self::signedAmount($post['amount'][$k] ?? '');
            if ($amt === null) {
                return $this->fail("Line {$n}: the amount must be a plain number.");
            }
            if ($ld === '' || $amt == 0.0) {
                continue;
            }
            if (!self::realDate($ld)) {
                return $this->fail("Line {$n}: enter a real date.");
            }
            $desc = trim((string)($post['description'][$k] ?? ''));
            $ref = trim((string)($post['reference'][$k] ?? ''));
            if (mb_strlen($desc) > 255) {
                return $this->fail("Line {$n}: the description can be at most 255 characters.");
            }
            if (mb_strlen($ref) > 100) {
                return $this->fail("Line {$n}: the reference can be at most 100 characters.");
            }
            $rows[] = [$ld, $desc, $ref, number_format($amt, 2, '.', '')];
        }

        $st = $this->conn->prepare("INSERT INTO `bank_statement_lines` (reconciliation_id, tenant_id, line_date, description, reference, amount) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($rows as [$ld, $desc, $ref, $amt]) {
            $st->bind_param('iissss', $rec_id, $tenant_id, $ld, $desc, $ref, $amt);
            $st->execute();
        }
        $added = count($rows);
        $this->settings->set_flashdata('success', " {$added} statement line(s) added.");
        return json_encode(['status' => 'success', 'added' => $added]);
    }

    /** The statement line's reconciliation status, or null when the line is not this company's. */
    private function lineRecStatus(int $lineId): ?string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $r = $this->conn->query("SELECT r.status FROM `bank_statement_lines` sl INNER JOIN `bank_reconciliations` r ON r.id = sl.reconciliation_id
            WHERE sl.id = {$lineId} AND sl.tenant_id = {$tenant_id} AND r.tenant_id = {$tenant_id}");
        $row = $r ? $r->fetch_assoc() : null;
        return $row ? (string)$row['status'] : null;
    }

    public function deleteStatementLine(int $id): string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $status = $this->lineRecStatus($id);
        if ($status === null) {
            return $this->fail('Statement line not found.');
        }
        if ($status !== 'in_progress') {
            return $this->fail('This reconciliation is finalized. Reopen it to change its lines.');
        }
        $this->conn->query("DELETE FROM `bank_reconciliation_matches` WHERE statement_line_id = {$id} AND tenant_id = {$tenant_id}");
        $del = $this->conn->query("DELETE FROM `bank_statement_lines` WHERE id = {$id} AND tenant_id = {$tenant_id}");
        if ($del) {
            return json_encode(['status' => 'success']);
        }
        return \App\Support\Db::fail($this->conn);
    }

    /* ===================================================================
     *  Matching
     * =================================================================== */

    /**
     * Confirm a match between a statement line and a journal entry on the bank account.
     * Records the signed book movement, flags the statement line matched.
     */
    public function matchLine(array $post): string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $user_id = (int)$this->settings->userdata('id');
        foreach (['statement_line_id', 'journal_id'] as $k) {
            if (isset($post[$k]) && !is_scalar($post[$k])) {
                return $this->fail('Some of the details are not in a valid form. Check them and try again.');
            }
        }
        $line_id = \App\Support\Input::int($post['statement_line_id'] ?? 0);
        $journal_id = \App\Support\Input::int($post['journal_id'] ?? 0);

        $line = $this->conn->query("SELECT sl.*, r.account_id, r.status rec_status
            FROM `bank_statement_lines` sl
            INNER JOIN `bank_reconciliations` r ON r.id = sl.reconciliation_id
            WHERE sl.id = {$line_id} AND sl.tenant_id = {$tenant_id}");
        if (!$line || $line->num_rows == 0) {
            return $this->fail('Statement line not found.');
        }
        $line = $line->fetch_assoc();
        if ($line['rec_status'] !== 'in_progress') {
            return $this->fail('This reconciliation is already finalized.');
        }
        $rec_id = (int)$line['reconciliation_id'];
        $account_id = (int)$line['account_id'];

        // Only a posted journal can clear a statement line (the picker only offers posted ones).
        $posted = LedgerService::POSTED_SQL;
        $pj = $this->conn->query("SELECT j.id FROM `journal_entries` j WHERE j.id = {$journal_id} AND j.tenant_id = {$tenant_id} AND {$posted}");
        if (!$pj || $pj->num_rows == 0) {
            return $this->fail('That journal entry was not found or has not been posted.');
        }

        $book_mv = $this->journalBankMovement($journal_id, $account_id, $tenant_id);
        if ($book_mv == 0.0) {
            return $this->fail('That journal entry does not move this bank account.');
        }

        // Guard: this journal is not already matched in this reconciliation.
        $dup = $this->conn->query("SELECT id FROM `bank_reconciliation_matches` WHERE reconciliation_id = {$rec_id} AND journal_id = {$journal_id} AND tenant_id = {$tenant_id}");
        if ($dup && $dup->num_rows > 0) {
            return $this->fail('That journal entry is already matched in this reconciliation.');
        }

        // Clear any previous match on this statement line, then record the new one.
        $this->conn->query("DELETE FROM `bank_reconciliation_matches` WHERE statement_line_id = {$line_id} AND tenant_id = {$tenant_id}");
        $this->conn->query("INSERT INTO `bank_reconciliation_matches` SET
            `reconciliation_id` = {$rec_id},
            `tenant_id` = {$tenant_id},
            `statement_line_id` = {$line_id},
            `journal_id` = {$journal_id},
            `account_id` = {$account_id},
            `book_amount` = '{$book_mv}',
            `matched_by` = {$user_id}");
        $this->conn->query("UPDATE `bank_statement_lines` SET `status` = 'matched', `matched_journal_id` = {$journal_id} WHERE id = {$line_id} AND tenant_id = {$tenant_id}");

        return json_encode(['status' => 'success', 'book_amount' => $book_mv]);
    }

    public function unmatchLine(int $statement_line_id): string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $status = $this->lineRecStatus($statement_line_id);
        if ($status === null) {
            return $this->fail('Statement line not found.');
        }
        if ($status !== 'in_progress') {
            return $this->fail('This reconciliation is finalized. Reopen it to change its matches.');
        }
        $this->conn->query("DELETE FROM `bank_reconciliation_matches` WHERE statement_line_id = {$statement_line_id} AND tenant_id = {$tenant_id}");
        $this->conn->query("UPDATE `bank_statement_lines` SET `status` = 'unmatched', `matched_journal_id` = NULL WHERE id = {$statement_line_id} AND tenant_id = {$tenant_id}");
        return json_encode(['status' => 'success']);
    }

    public function finalize(int $id): string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $summary = $this->summary($id, $tenant_id);
        if (!$summary) {
            return $this->fail('Reconciliation not found.');
        }
        if ($this->recStatus($id) !== 'in_progress') {
            return $this->fail('This reconciliation is already finalized.');
        }
        if (abs($summary['difference']) > 0.009) {
            return $this->fail('Cannot finalize: the statement and book movements still differ by ' . number_format($summary['difference'], 2) . '.');
        }
        $this->conn->query("UPDATE `bank_reconciliations` SET `status` = 'reconciled', `reconciled_at` = NOW() WHERE id = {$id} AND tenant_id = {$tenant_id} AND status = 'in_progress'");
        $this->settings->set_flashdata('success', ' Reconciliation completed and locked.');
        return json_encode(['status' => 'success']);
    }

    public function reopen(int $id): string
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $status = $this->recStatus($id);
        if ($status === null) {
            return $this->fail('Reconciliation not found.');
        }
        if ($status !== 'reconciled') {
            return $this->fail('Only a finalized reconciliation can be reopened.');
        }
        $this->conn->query("UPDATE `bank_reconciliations` SET `status` = 'in_progress', `reconciled_at` = NULL WHERE id = {$id} AND tenant_id = {$tenant_id} AND status = 'reconciled'");
        $this->settings->set_flashdata('success', ' Reconciliation reopened.');
        return json_encode(['status' => 'success']);
    }

    /* ===================================================================
     *  Read helpers (used by the UI)
     * =================================================================== */

    /**
     * Totals for a reconciliation: matched book movement vs the statement movement,
     * and the remaining difference. Difference == 0 means it balances.
     *
     * @return array<string,mixed>|null
     */
    public function summary(int $id, ?int $tenant_id = null): ?array
    {
        $tenant_id ??= (int)$this->settings->active_tenant_id();
        $rec = $this->conn->query("SELECT * FROM `bank_reconciliations` WHERE id = '{$id}' AND tenant_id = '{$tenant_id}'");
        if (!$rec || $rec->num_rows == 0) {
            return null;
        }
        $rec = $rec->fetch_assoc();

        $m = $this->conn->query("SELECT COALESCE(SUM(book_amount),0) matched, COUNT(*) n
            FROM `bank_reconciliation_matches` WHERE reconciliation_id = '{$id}' AND tenant_id = '{$tenant_id}'")->fetch_assoc();
        $matched = round((float)$m['matched'], 2);

        $statement_movement = round((float)$rec['closing_balance'] - (float)$rec['opening_balance'], 2);
        $difference = round($statement_movement - $matched, 2);

        $unm = $this->conn->query("SELECT COUNT(*) n FROM `bank_statement_lines` WHERE reconciliation_id = '{$id}' AND status = 'unmatched'")->fetch_assoc();

        return [
            'reconciliation'     => $rec,
            'matched_movement'   => $matched,
            'matched_count'      => (int)$m['n'],
            'statement_movement' => $statement_movement,
            'difference'         => $difference,
            'unmatched_lines'    => (int)$unm['n'],
            'balanced'           => abs($difference) <= 0.009,
            'currency'           => $cur = (new FxService($this->conn, $this->settings))->bankCurrency((int)$rec['account_id']),
            'untracked_base'     => $cur !== null ? (new FxService($this->conn, $this->settings))->untrackedBase((int)$rec['account_id'], (string)$rec['statement_date']) : 0.0,
        ];
    }

    /**
     * Posted journal entries that touch the bank account and are not yet matched in
     * this reconciliation — candidates to match statement lines against.
     *
     * @return array<int,array<string,mixed>>
     */
    public function unmatchedBookEntries(int $rec_id, int $account_id, ?string $up_to = null): array
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $side = LedgerService::SIDE_SQL;
        $posted = LedgerService::POSTED_SQL;
        $dateClause = $up_to ? "AND j.journal_date <= ?" : '';
        $amt = $this->movementAmountSql($account_id);

        $sql = "SELECT j.id journal_id, j.code, j.journal_date, j.description,
                    COALESCE(SUM(CASE WHEN {$side} = 1 THEN {$amt} ELSE -{$amt} END),0) movement
                FROM journal_items ji
                INNER JOIN journal_entries j ON j.id = ji.journal_id
                LEFT JOIN group_list g ON g.id = ji.group_id
                WHERE ji.account_id = ? AND j.tenant_id = ? AND {$posted}
                    {$dateClause}
                    AND j.id NOT IN (SELECT journal_id FROM `bank_reconciliation_matches` WHERE reconciliation_id = ?)
                GROUP BY j.id, j.code, j.journal_date, j.description
                HAVING movement <> 0
                ORDER BY j.journal_date DESC, j.id DESC";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        if ($up_to) {
            $stmt->bind_param('iisi', $account_id, $tenant_id, $up_to, $rec_id);
        } else {
            $stmt->bind_param('iii', $account_id, $tenant_id, $rec_id);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    }

    /** All bank/cash GL accounts for the tenant. */
    public function bankAccounts(): array
    {
        $tenant_id = (int)$this->settings->active_tenant_id();
        $rows = [];
        $res = $this->conn->query("SELECT id, code, name, type FROM `account_list`
            WHERE tenant_id = '{$tenant_id}' AND delete_flag = 0 AND " . $this->bankAccountWhere() . "
            ORDER BY name ASC");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
        }
        return $rows;
    }
}
