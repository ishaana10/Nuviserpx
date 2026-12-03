<?php
// All notifications for the signed-in user in the active company (paged). Rendering is escaped.
$nvTenant = (int)$_settings->active_tenant_id();
$nvUser = (int)$_settings->userdata('id');
$nvAdmin = $_settings->is_super_admin() || $_settings->can_access('settings_manage');
$nvSvc = new \App\Services\NotificationService($conn);
$nvPerPage = 25;
$nvTotal = $nvSvc->total($nvTenant, $nvUser, $nvAdmin);
$nvPages = max(1, (int)ceil($nvTotal / $nvPerPage));
$nvPage = min($nvPages, max(1, (int)($_GET['p'] ?? 1)));
$nvRows = $nvSvc->latest($nvTenant, $nvUser, $nvAdmin, $nvPerPage, ($nvPage - 1) * $nvPerPage);
$nvIcons = ['info' => 'fa-info-circle text-info', 'success' => 'fa-check-circle text-success', 'warning' => 'fa-exclamation-triangle text-warning', 'danger' => 'fa-exclamation-circle text-danger'];
?>
<div class="card card-outline card-primary shadow-sm">
  <div class="card-header d-flex justify-content-between align-items-center">
    <h3 class="card-title mb-0">Notifications</h3>
    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="NvNotify.markAll()"><i class="fas fa-check-double mr-1"></i>Mark all read</button>
  </div>
  <div class="card-body p-0">
    <?php if (!$nvRows): ?>
      <p class="text-muted text-center m-4">No notifications</p>
    <?php else: ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($nvRows as $r):
        $link = (is_string($r['link']) && strpos($r['link'], './') === 0) ? './' . ltrim(substr($r['link'], 2), '/') : '';
      ?>
      <li class="list-group-item<?php echo $r['read'] ? '' : ' font-weight-bold bg-light' ?>">
        <i class="fas mr-2 <?php echo $nvIcons[$r['severity']] ?? $nvIcons['info'] ?>"></i>
        <?php if ($link !== ''): ?>
          <a href="<?php echo htmlspecialchars($link, ENT_QUOTES) ?>" onclick="NvNotify.markAndGo(<?php echo (int)$r['id'] ?>, <?php echo htmlspecialchars(json_encode($link), ENT_QUOTES) ?>); return false;"><?php echo htmlspecialchars($r['title']) ?></a>
        <?php else: ?>
          <?php echo htmlspecialchars($r['title']) ?>
        <?php endif; ?>
        <small class="d-block text-muted font-weight-normal"><?php echo htmlspecialchars($r['message']) ?> &middot; <?php echo htmlspecialchars($r['created_at']) ?></small>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
  <?php if ($nvPages > 1): ?>
  <div class="card-footer d-flex justify-content-between">
    <span class="text-muted">Page <?php echo $nvPage ?> of <?php echo $nvPages ?></span>
    <span>
      <?php if ($nvPage > 1): ?><a class="btn btn-sm btn-default" href="./?page=notifications&p=<?php echo $nvPage - 1 ?>">&laquo; Newer</a><?php endif; ?>
      <?php if ($nvPage < $nvPages): ?><a class="btn btn-sm btn-default" href="./?page=notifications&p=<?php echo $nvPage + 1 ?>">Older &raquo;</a><?php endif; ?>
    </span>
  </div>
  <?php endif; ?>
</div>
