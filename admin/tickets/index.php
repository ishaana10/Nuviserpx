<?php
require_once(__DIR__ . '/../../config.php');
$tenant_id = $_settings->active_tenant_id();

$status = isset($_GET['status']) ? $_GET['status'] : 'all';
$where = "WHERE t.tenant_id = '{$tenant_id}'";
if(!empty($status) && $status != 'all'){
    $where .= " AND t.status = '{$conn->real_escape_string($status)}'";
}

$slaSvc = new \App\Services\TicketSlaService($conn, $_settings);
$slaPolicies = $slaSvc->policies();
$slaBreaches = $slaSvc->breachCount();
$slaBadge = ['met' => ['success', 'Met'], 'met_late' => ['secondary', 'Met late'], 'on_track' => ['info', 'On track'], 'at_risk' => ['warning', 'At risk'], 'breached' => ['danger', 'Breached']];
$qry = $conn->query("
    SELECT t.*, p.name as party_name, u.username as assigned_user
    FROM `tickets` t
    LEFT JOIN `party_list` p ON t.party_id = p.id
    LEFT JOIN `users` u ON t.assigned_to = u.id
    {$where}
    ORDER BY t.id DESC
");
?>

<div class="card card-outline card-primary shadow-sm rounded-0">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h3 class="card-title font-weight-bold"><i class="fas fa-headset text-primary mr-2"></i> Helpdesk & Support Tickets</h3>
        <div class="card-tools">
            <?php if ($_settings->can_access('settings_manage')): ?><a href="./?page=tickets/sla" class="btn btn-sm btn-outline-secondary btn-flat mr-1"><i class="fas fa-stopwatch"></i> Service targets</a><?php endif; ?>
            <button type="button" class="btn btn-sm btn-primary btn-flat" id="btn_new_ticket" onclick="uni_modal('Create Support Ticket', 'tickets/manage_ticket.php', 'mid-large')"><i class="fas fa-plus mr-1"></i> New Ticket</button>
        </div>
    </div>
    <div class="card-body">
        <!-- Filter Tabs -->
        <ul class="nav nav-tabs mb-3">
            <li class="nav-item">
                <a class="nav-link <?= $status == 'all' ? 'active font-weight-bold' : '' ?>" href="./?page=tickets&status=all">All Tickets</a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $status == 'new' ? 'active font-weight-bold' : '' ?>" href="./?page=tickets&status=new">New</a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $status == 'in_progress' ? 'active font-weight-bold' : '' ?>" href="./?page=tickets&status=in_progress">In Progress</a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $status == 'resolved' ? 'active font-weight-bold' : '' ?>" href="./?page=tickets&status=resolved">Resolved</a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $status == 'closed' ? 'active font-weight-bold' : '' ?>" href="./?page=tickets&status=closed">Closed</a>
            </li>
        </ul>

        <div class="table-responsive">
            <table class="table table-hover table-striped table-bordered" id="tickets-table">
                <thead>
                    <tr class="bg-gradient-navy text-white">
                        <th class="text-center" style="width: 5%;">#</th>
                        <th>Ticket Code</th>
                        <th>Subject</th>
                        <th>Customer / Contact</th>
                        <th>Priority</th>
                        <th>Assigned To</th>
                        <th>Service target</th>
                        <th class="text-center">Status</th>
                        <th class="text-center" style="width: 10%;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $i = 1;
                    while($row = $qry->fetch_assoc()):
                    ?>
                    <tr>
                        <td class="text-center align-middle"><?= $i++; ?></td>
                        <td class="align-middle font-weight-bold text-primary"><?= htmlspecialchars($row['ticket_code']) ?></td>
                        <td class="align-middle font-weight-bold"><?= htmlspecialchars($row['subject']) ?></td>
                        <td class="align-middle"><?= htmlspecialchars($row['party_name'] ?: 'General Inquiry') ?></td>
                        <td class="align-middle">
                            <?php if($row['priority'] == 'urgent'): ?>
                                <span class="badge badge-danger">Urgent</span>
                            <?php elseif($row['priority'] == 'high'): ?>
                                <span class="badge badge-warning">High</span>
                            <?php elseif($row['priority'] == 'medium'): ?>
                                <span class="badge badge-info">Medium</span>
                            <?php else: ?>
                                <span class="badge badge-secondary">Low</span>
                            <?php endif; ?>
                        </td>
                        <td class="align-middle"><?= htmlspecialchars($row['assigned_user'] ?: 'Unassigned') ?></td>
                        <?php $ev = $slaSvc->evaluateRow($row, $slaPolicies); ?>
                        <td class="align-middle text-xs">
                            <span class="badge badge-<?= $slaBadge[$ev['response']['state']][0] ?>" title="First reply due <?= date('d M H:i', $ev['response']['due']) ?>">Reply: <?= $slaBadge[$ev['response']['state']][1] ?></span>
                            <span class="badge badge-<?= $slaBadge[$ev['resolve']['state']][0] ?>" title="Resolution due <?= date('d M H:i', $ev['resolve']['due']) ?>">Fix: <?= $slaBadge[$ev['resolve']['state']][1] ?><?= !empty($ev['resolve']['paused']) ? ' (paused)' : '' ?></span>
                        </td>
                        <td class="text-center align-middle">
                            <span class="badge badge-<?= $row['status'] == 'resolved' || $row['status'] == 'closed' ? 'success' : ($row['status'] == 'in_progress' ? 'primary' : 'warning') ?> px-2 py-1">
                                <?= strtoupper(str_replace('_', ' ', $row['status'])) ?>
                            </span>
                        </td>
                        <td class="text-center align-middle">
                            <a href="./?page=tickets/view_ticket&id=<?= $row['id'] ?>" class="btn btn-xs btn-outline-primary btn-flat"><i class="fas fa-eye mr-1"></i> View Thread</a>
                            <button type="button" class="btn btn-xs btn-outline-danger btn-flat delete_ticket" data-id="<?= (int)$row['id'] ?>" data-code="<?= htmlspecialchars($row['ticket_code']) ?>"><i class="fas fa-trash mr-1"></i> Delete</button>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    <?php if($qry->num_rows <= 0): ?>
                    <tr>
                        <td colspan="9" class="text-center py-4 text-muted">No support tickets found.</td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
$(document).ready(function(){
    if ($.fn.DataTable.isDataTable('#tickets-table')) {
        $('#tickets-table').DataTable().destroy();
    }
    $('#tickets-table').dataTable();

    $(document).on('click', '.delete_ticket', function(){
        var id = $(this).data('id'), code = $(this).data('code');
        nvConfirm("Delete ticket " + code + "? Its replies are deleted with it. This cannot be undone.", function(){
            start_loader();
            $.ajax({ url: _base_url_ + "classes/Master.php?f=delete_ticket", method: "POST", data: {id: id}, dataType: "json",
                error: function(){ alert_toast("An error occurred.", "error"); end_loader(); },
                success: function(resp){
                    if (resp && resp.status == 'success') { location.reload(); }
                    else { alert_toast((resp && resp.msg) || "An error occurred.", "error"); end_loader(); }
                } });
        });
    });

});
</script>
