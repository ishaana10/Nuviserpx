<?php
/**
 * Journal list: posted, draft and cancelled journals with totals, source and status.
 */
use App\Services\LedgerService;

$tenant_id = (int)$_settings->active_tenant_id();
$status_tab = in_array($_GET['status'] ?? '', ['posted', 'draft', 'pending', 'cancelled'], true) ? $_GET['status'] : 'all';
$from = isset($_GET['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from']) ? $_GET['from'] : date('Y-m-d', strtotime('-12 months'));
$to = isset($_GET['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']) ? $_GET['to'] : date('Y-m-d');

// Super admins and anyone who approves journals see the whole company's list; everyone else sees what they prepared.
$own_only = $_settings->userdata('type') != 1 && !$_settings->can_access('journals_approve');
$uid = (int)$_settings->userdata('id');
$side = LedgerService::SIDE_SQL;

$norm = function ($s): string {
    $s = strtolower((string)$s);
    if (in_array($s, ['cancelled', 'canceled', 'void', '2', '3'], true)) { return 'cancelled'; }
    if ($s === 'pending_approval') { return 'pending'; }
    return $s === 'draft' ? 'draft' : 'posted';
};
// Status values behind each tab. The column is case-insensitive, so plain comparisons need no LOWER() and an index
// can answer them. Posted is "anything that is not one of the others".
$cancelledVals = ['cancelled', 'canceled', 'void', '2', '3'];
$tabValues = ['cancelled' => $cancelledVals, 'pending' => ['pending_approval'], 'draft' => ['draft']];
$postedExclude = "'" . implode("','", array_merge($cancelledVals, ['pending_approval', 'draft'])) . "'";
$scope = "j.tenant_id = ? AND j.journal_date BETWEEN ? AND ?" . ($own_only ? " AND j.user_id = ?" : "");
$scopeTypes = 'iss' . ($own_only ? 'i' : '');
$scopeArgs = $own_only ? [$tenant_id, $from, $to, $uid] : [$tenant_id, $from, $to];

// 1) Tab counts: grouped on the index (tenant, date, status) - the journal rows and their lines are never read.
$counts = ['all' => 0, 'posted' => 0, 'draft' => 0, 'pending' => 0, 'cancelled' => 0];
$cstmt = $conn->prepare("SELECT j.status st, COUNT(*) n FROM journal_entries j WHERE {$scope} GROUP BY j.status");
if ($cstmt) {
    $cstmt->bind_param($scopeTypes, ...$scopeArgs);
    $cstmt->execute();
    foreach ($cstmt->get_result()->fetch_all(MYSQLI_ASSOC) as $c) {
        $counts[$norm($c['st'])] += (int)$c['n'];
        $counts['all'] += (int)$c['n'];
    }
}

// 2) The list: pick the newest ids for the chosen tab from the index alone, then read only those rows and sum only their lines.
$cap = \App\Support\ListWindow::cap();
$limit = $cap === null ? '' : ' LIMIT ' . (int)$cap;
$order = ' ORDER BY j.journal_date DESC, j.id DESC';
// Pick the ids of the journals to show from the index alone. One equality lookup per status value keeps every
// branch on the (tenant, date, status) index; a multi-value IN would make MariaDB read every journal row instead.
if ($status_tab === 'all') {
    $pick = "SELECT j.id FROM journal_entries j WHERE {$scope}{$order}{$limit}";
    $types = $scopeTypes; $args = $scopeArgs;
} elseif ($status_tab === 'posted') {
    $pick = "SELECT j.id FROM journal_entries j WHERE {$scope} AND j.status NOT IN ({$postedExclude}){$order}{$limit}";
    $types = $scopeTypes; $args = $scopeArgs;
} else {
    $vals = $tabValues[$status_tab];
    $branches = []; $types = ''; $args = [];
    foreach ($vals as $v) {
        $branches[] = "(SELECT j.id, j.journal_date FROM journal_entries j WHERE {$scope} AND j.status = ?{$order}{$limit})";
        $types .= $scopeTypes . 's';
        $args = array_merge($args, $scopeArgs, [$v]);
    }
    $pick = count($vals) === 1
        ? "SELECT j.id FROM journal_entries j WHERE {$scope} AND j.status = ?{$order}{$limit}"
        : "SELECT ub.id FROM (" . implode(' UNION ALL ', $branches) . ") ub ORDER BY ub.journal_date DESC, ub.id DESC" . ($cap === null ? '' : ' LIMIT ' . (int)$cap);
    if (count($vals) === 1) { $types = $scopeTypes . 's'; $args = array_merge($scopeArgs, [$vals[0]]); }
}
$sql = "SELECT j.id, j.code, j.journal_date, j.description, j.status, j.user_id, j.reverses_id,
               MAX(CONCAT(u.firstname, ' ', u.lastname)) author,
               COUNT(ji.id) line_count,
               COALESCE(SUM(CASE WHEN {$side} = 1 THEN ji.amount END), 0) debit,
               COALESCE(SUM(CASE WHEN {$side} = 2 THEN ji.amount END), 0) credit,
               (SELECT i.invoice_no FROM invoice_list i WHERE i.journal_id = j.id LIMIT 1) src_invoice,
               (SELECT p.payment_no FROM payment_list p WHERE p.journal_id = j.id LIMIT 1) src_payment,
               (SELECT pr.id FROM payroll_list pr WHERE pr.journal_id = j.id LIMIT 1) src_payroll,
               EXISTS(SELECT 1 FROM journal_entries rv WHERE rv.reverses_id = j.id AND rv.tenant_id = j.tenant_id) is_reversed
        FROM ({$pick}) pick
        INNER JOIN journal_entries j ON j.id = pick.id
        LEFT JOIN journal_items ji ON ji.journal_id = j.id
        LEFT JOIN group_list g ON g.id = ji.group_id
        LEFT JOIN users u ON u.id = j.user_id
        GROUP BY j.id
        ORDER BY j.journal_date DESC, j.id DESC";
$stmt = $conn->prepare($sql);
$rows = [];
if ($stmt) {
    $stmt->bind_param($types, ...$args);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

// Totals are over the journals on screen. Only posted journals affect the ledger, so the posted total and the
// out-of-balance warning apply to the All and Posted tabs; an unbalanced draft is just unfinished.
$tab_total = $counts[$status_tab] ?? $counts['all'];
$capped = $tab_total > count($rows);
$posted_total = 0.0;
$unbalanced = 0;
if (in_array($status_tab, ['all', 'posted'], true)) {
    foreach ($rows as $r) {
        if ($norm($r['status']) !== 'posted') { continue; }
        $posted_total += (float)$r['debit'];
        if (abs((float)$r['debit'] - (float)$r['credit']) >= 0.005) { $unbalanced++; }
    }
}
$window_notice = \App\Support\ListWindow::notice(count($rows), $tab_total, './?' . http_build_query(['page' => 'journals', 'from' => $from, 'to' => $to, 'status' => $status_tab, 'all' => 1]));
$due_reversals = $_settings->can_access('journals_create') ? count((new \App\Services\AutoReversalService($conn, $_settings))->due(date('Y-m-d'))) : 0;
$qs = fn (array $over) => './?' . http_build_query(array_merge(['page' => 'journals', 'from' => $from, 'to' => $to, 'status' => $status_tab], $over));
?>
<style>
    .jl-tabs { display: flex; gap: 4px; border-bottom: 1px solid #e2e8f0; margin-bottom: 14px; flex-wrap: wrap; }
    .jl-tabs a { padding: 8px 14px; font-size: .88rem; font-weight: 500; color: #64748b; border-bottom: 2px solid transparent; margin-bottom: -1px; }
    .jl-tabs a.active { color: #2563eb; border-bottom-color: #2563eb; font-weight: 600; }
    .jl-tabs a:hover { text-decoration: none; color: #0f172a; }
    .jl-tabs .count { font-size: .72rem; background: #f1f5f9; color: #475569; border-radius: 999px; padding: 1px 7px; margin-left: 4px; }
    .jl-filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-bottom: 14px; }
    .jl-filters label { font-size: .72rem; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .04em; margin-bottom: 4px; display: block; }
    .jl-filters .form-control { height: 36px; }
    .jl-note { font-size: .8rem; color: #64748b; }
    .jl-src { font-size: .7rem; font-weight: 600; color: #4f46e5; background: #eef2ff; border-radius: 999px; padding: 1px 8px; margin-left: 6px; white-space: nowrap; }
    tr.jl-cancelled td { color: #94a3b8; }
    tr.jl-cancelled td .jl-narr { text-decoration: line-through; }
</style>
<div class="card card-outline card-primary">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-book text-primary"></i> Manual Journals</h3>
        <div class="card-tools">
            <?php if ($due_reversals): ?>
            <button type="button" class="btn btn-warning btn-sm" id="run_reversals"><i class="fas fa-undo mr-1"></i> Post <?= $due_reversals ?> due reversal<?= $due_reversals === 1 ? '' : 's' ?></button>
            <?php endif; ?>
            <a class="btn btn-default btn-sm" href="./?page=reports/general_ledger"><i class="fas fa-book-open mr-1"></i> General ledger</a>
            <a class="btn btn-primary btn-sm" href="./?page=journals/manage_journal"><i class="fas fa-plus mr-1"></i> New journal</a>
        </div>
    </div>
    <div class="card-body">
        <?php if ($unbalanced): ?>
        <div class="d-flex align-items-center mb-3" style="gap:10px;padding:10px 14px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:.88rem"><i class="fas fa-exclamation-triangle"></i> <span><b><?= $unbalanced ?> posted journal<?= $unbalanced === 1 ? ' is' : 's are' ?> out of balance</b> <?= $capped ? 'among the journals shown' : 'in this period' ?>, so your trial balance won’t agree. Open <?= $unbalanced === 1 ? 'it' : 'them' ?> to correct the lines.</span></div>
        <?php endif; ?>
        <div class="jl-tabs">
            <?php foreach (['all' => 'All', 'posted' => 'Posted', 'draft' => 'Draft', 'pending' => 'Awaiting approval', 'cancelled' => 'Cancelled'] as $k => $lbl): ?>
                <a href="<?= htmlspecialchars($qs(['status' => $k])) ?>" class="<?= $status_tab === $k ? 'active' : '' ?>"><?= $lbl ?><span class="count"><?= $counts[$k] ?></span></a>
            <?php endforeach; ?>
        </div>
        <form class="jl-filters" method="get" action="./">
            <input type="hidden" name="page" value="journals">
            <input type="hidden" name="status" value="<?= htmlspecialchars($status_tab) ?>">
            <div><label for="jl-from">From</label><input type="date" id="jl-from" name="from" value="<?= $from ?>" class="form-control form-control-sm"></div>
            <div><label for="jl-to">To</label><input type="date" id="jl-to" name="to" value="<?= $to ?>" class="form-control form-control-sm"></div>
            <div><button class="btn btn-default" style="height:36px"><i class="fas fa-filter mr-1"></i> Apply</button></div>
            <?php if (in_array($status_tab, ['all', 'posted'], true)): ?><div class="ml-auto jl-note"><?= $capped ? 'Posted (journals shown)' : 'Posted in period' ?>: <b><?= number_format($posted_total, 2) ?></b></div><?php endif; ?>
        </form>
        <?= $window_notice ?>
        <table class="table table-hover" id="journal-list">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Reference</th>
                    <th>Narration</th>
                    <th class="text-right">Debit</th>
                    <th class="text-right">Credit</th>
                    <th>Status</th>
                    <th>Created by</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r):
                $st = $norm($r['status']);
                $src = $r['src_invoice'] ? 'Invoice ' . $r['src_invoice'] : ($r['src_payment'] ? 'Payment ' . $r['src_payment'] : ($r['src_payroll'] ? 'Payroll' : ''));
                $out = $st !== 'cancelled' && abs((float)$r['debit'] - (float)$r['credit']) >= 0.005;
            ?>
                <tr class="<?= $st === 'cancelled' ? 'jl-cancelled' : '' ?>">
                    <td data-order="<?= $r['journal_date'] ?>" style="white-space:nowrap"><?= date('j M Y', strtotime($r['journal_date'])) ?></td>
                    <td style="white-space:nowrap"><a href="javascript:void(0)" class="view_data font-weight-bold" data-id="<?= (int)$r['id'] ?>" data-code="<?= htmlspecialchars($r['code']) ?>"><?= htmlspecialchars($r['code']) ?></a></td>
                    <td>
                        <span class="jl-narr"><?= htmlspecialchars(mb_strimwidth((string)$r['description'], 0, 90, '…')) ?></span>
                        <?php if ($src): ?><span class="jl-src"><?= htmlspecialchars($src) ?></span><?php endif; ?>
                        <div class="small text-muted"><?= (int)$r['line_count'] ?> line<?= (int)$r['line_count'] === 1 ? '' : 's' ?><?= $out ? ' · <span class="text-danger font-weight-bold">out by ' . number_format(abs((float)$r['debit'] - (float)$r['credit']), 2) . '</span>' : '' ?></div>
                    </td>
                    <td class="text-right" data-order="<?= (float)$r['debit'] ?>"><?= number_format((float)$r['debit'], 2) ?></td>
                    <td class="text-right" data-order="<?= (float)$r['credit'] ?>"><?= number_format((float)$r['credit'], 2) ?></td>
                    <td><span class="badge badge-<?= $st === 'posted' ? 'success' : ($st === 'draft' || $st === 'pending' ? 'warning' : 'secondary') ?>"><?= $st === 'pending' ? 'Awaiting approval' : ucfirst($st) ?></span></td>
                    <td><?= htmlspecialchars(trim((string)$r['author']) ?: '—') ?></td>
                    <td class="text-center">
                        <button type="button" class="btn btn-default btn-sm dropdown-toggle dropdown-icon" data-toggle="dropdown">Action</button>
                        <div class="dropdown-menu" role="menu">
                            <a class="dropdown-item view_data" href="javascript:void(0)" data-id="<?= (int)$r['id'] ?>" data-code="<?= htmlspecialchars($r['code']) ?>"><span class="fa fa-eye text-info"></span> View</a>
                            <?php /* Only drafts can change. A posted journal is corrected by reversing it. */ ?>
                            <?php if ($st === 'draft' && !$src): ?>
                            <a class="dropdown-item" href="./?page=journals/manage_journal&id=<?= (int)$r['id'] ?>"><span class="fa fa-edit text-primary"></span> Edit</a>
                            <a class="dropdown-item cancel_data" href="javascript:void(0)" data-id="<?= (int)$r['id'] ?>"><span class="fa fa-ban text-warning"></span> Cancel</a>
                            <?php endif; ?>
                            <a class="dropdown-item" href="./?page=journals/manage_journal&copy=<?= (int)$r['id'] ?>"><span class="far fa-clone text-secondary"></span> Copy</a>
                            <?php if ($st === 'posted' && !$src && empty($r['reverses_id']) && empty($r['is_reversed'])): ?>
                            <a class="dropdown-item reverse_data" href="javascript:void(0)" data-id="<?= (int)$r['id'] ?>" data-code="<?= htmlspecialchars($r['code']) ?>"><span class="fas fa-exchange-alt text-secondary"></span> Reverse</a>
                            <?php endif; ?>
                            <?php if ($st === 'draft' && !$src): ?>
                            <div class="dropdown-divider"></div>
                            <a class="dropdown-item delete_data" href="javascript:void(0)" data-id="<?= (int)$r['id'] ?>" data-code="<?= htmlspecialchars($r['code']) ?>"><span class="fa fa-trash text-danger"></span> Delete</a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<script>
$(function () {
    $('#journal-list').on('click', '.view_data', function () {
        uni_modal('<i class="fas fa-book"></i> Journal ' + $('<i>').text($(this).data('code')).html(), 'journals/view_details.php?id=' + $(this).data('id'), 'modal-lg');
    });
    $('#journal-list').on('click', '.cancel_data', function () {
        _conf('Cancel this draft? It stays on record but never reaches the ledger.', 'nv_cancel_journal', [$(this).data('id')]);
    });
    $('#journal-list').on('click', '.delete_data', function () {
        _conf('Delete draft <b>' + $('<i>').text($(this).data('code')).html() + '</b>? Drafts have not touched the ledger. Posted journals cannot be deleted — reverse them instead.', 'nv_delete_journal', [$(this).data('id')]);
    });
    $('#journal-list').on('click', '.reverse_data', function () {
        _conf('Reverse journal <b>' + $('<i>').text($(this).data('code')).html() + '</b>? A new journal dated today is posted with every line on the opposite side. The original stays on record.', 'nv_reverse_journal', [$(this).data('id')]);
    });
    $('#journal-list').dataTable({ order: [[0, 'desc']], columnDefs: [{ orderable: false, targets: [7] }] });
});
function nv_journal_action(action, id) {
    start_loader();
    $.post(_base_url_ + 'classes/Master.php?f=' + action, { id: id }, null, 'json').done(function (resp) {
        if (resp && resp.status === 'success') { location.reload(); return; }
        alert_toast((resp && resp.msg) || 'Something went wrong.', 'error');
        end_loader();
        $('#confirm_modal').modal('hide');
    }).fail(function () { alert_toast('Something went wrong.', 'error'); end_loader(); });
}
function nv_delete_journal(id) { nv_journal_action('delete_journal', id); }
function nv_cancel_journal(id) { nv_journal_action('cancel_journal', id); }
function nv_reverse_journal(id) { nv_journal_action('reverse_journal', id); }
    $('#run_reversals').on('click', function () {
        start_loader();
        $.ajax({ url: _base_url_ + 'classes/Master.php?f=run_auto_reversals', method: 'POST', dataType: 'json',
            error: function () { alert_toast('An error occurred.', 'error'); end_loader(); },
            success: function (r) {
                if (r && r.status === 'success') { location.reload(); }
                else { alert_toast((r && r.msg) || 'An error occurred.', 'error'); end_loader(); }
            } });
    });
</script>
