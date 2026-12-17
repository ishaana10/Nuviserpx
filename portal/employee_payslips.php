<?php
require_once(__DIR__ . '/_employee_layout.php');
$slip = isset($_GET['id']) ? $svc->payslip($tenantId, $employeeId, \App\Support\Input::int($_GET['id']), (string)($_SERVER['REMOTE_ADDR'] ?? '')) : null;
emp_header('My Payslips', 'payslips');
?>
<?php if ($slip): ?>
    <div class="d-print-none mb-2"><a href="employee_payslips.php" class="btn btn-default btn-sm"><i class="fa fa-arrow-left"></i> All payslips</a></div>
    <style>.pp-slip [data-dismiss="modal"] { display: none; }</style>
    <div class="pp-slip"><?php emp_render_payslip((int)$slip['id']); ?></div>
<?php else: ?>
    <?php
    $years = $svc->payslipYears($tenantId, $employeeId);
    $year = \App\Services\EmployeePortalService::pickYear($years, $_GET['year'] ?? null);
    $totals = $year !== null ? $svc->yearTotals($tenantId, $employeeId, $year) : null;
    ?>
    <h1 class="pp-h1">My Payslips</h1>
    <?php if (isset($_GET['id'])): ?><div class="alert alert-warning">That payslip was not found.</div><?php endif; ?>
    <?php if ($year !== null): ?>
    <form method="get" class="d-print-none d-flex align-items-center mb-3" style="gap:10px">
      <label for="pp-year" class="mb-0">Year</label>
      <select id="pp-year" name="year" class="form-control" style="max-width:140px" onchange="this.form.submit()">
        <?php foreach ($years as $y): ?><option value="<?php echo (int)$y ?>"<?php echo $y === $year ? ' selected' : '' ?>><?php echo (int)$y ?></option><?php endforeach; ?>
      </select>
      <noscript><button type="submit" class="btn btn-primary btn-sm">Show</button></noscript>
    </form>
    <div class="pp-ytd">
      <div><span><?php echo $year === (int)date('Y') ? 'Year to date, gross' : $h($year) . ' gross' ?></span><b><?php echo $m($totals['gross']) ?></b></div>
      <div><span>Net pay</span><b><?php echo $m($totals['net']) ?></b></div>
      <div><span>Deductions</span><b><?php echo $m($totals['deductions']) ?></b></div>
    </div>
    <?php endif; ?>
    <div class="pp-card"><div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead><tr><th>Month</th><th>Pay date</th><th class="text-right">Gross</th><th class="text-right">Net</th><th></th></tr></thead>
        <tbody>
        <?php $rows = $year !== null ? $svc->payslips($tenantId, $employeeId, $year) : []; foreach ($rows as $r): ?>
          <tr>
            <td><?php echo $h($r['salary_month']) ?></td>
            <td><?php echo !empty($r['pay_date']) ? $h(date('M d, Y', strtotime($r['pay_date']))) : '&mdash;' ?></td>
            <td class="text-right"><?php echo $m($r['gross_salary']) ?></td>
            <td class="text-right font-weight-bold"><?php echo $m($r['net_salary']) ?></td>
            <td class="text-right"><a class="btn btn-sm btn-primary" href="?id=<?php echo (int)$r['id'] ?>">View</a></td>
          </tr>
        <?php endforeach; if (!$rows): ?>
          <tr><td colspan="5" class="text-center text-muted py-4">No payslips yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div></div>
<?php endif; ?>
<?php emp_footer(); ?>
