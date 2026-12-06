<?php
/**
 * Shared shell for the Employee Portal pages: sign-in check, side menu, top bar.
 * A page does: require '_employee_layout.php'; emp_header('Title', 'home'); ...content...; emp_footer();
 * It sets $svc (EmployeePortalService), $leave (PortalLeaveService), $tenantId, $employeeId, $h() and $m().
 */
require_once(__DIR__ . '/../config.php');
require_once(__DIR__ . '/_bell.php');

use App\Services\EmployeePortalService;
use App\Services\PortalLeaveService;

// Payslips and personal details must not be kept by the browser or shown again from the back button after sign-out.
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    unset($_SESSION['employee_portal']);
    header('Location: ' . base_url . 'portal/employee_login.php');
    exit;
}
$__p = $_SESSION['employee_portal'] ?? null;
$svc = new EmployeePortalService($conn, $_settings);
// Signed in, and HR has not switched the account off since.
// Also: not idle or open too long, the password has not changed since sign-in, and the employee has not left.
if (!is_array($__p) || empty($__p['employee_id']) || empty($__p['id']) || EmployeePortalService::sessionExpired($__p, time())
    || !$svc->stillActive((int)$__p['id'], (int)$__p['tenant_id'], (int)$__p['employee_id'], (string)($__p['pv'] ?? ''), (string)($__p['kind'] ?? 'portal'))) {
    unset($_SESSION['employee_portal']);
    header('Location: ' . base_url . 'portal/employee_login.php');
    exit;
}
$_SESSION['employee_portal']['last_seen'] = time();
// Employee and company come from the session only, never from the request.
$tenantId = (int)$__p['tenant_id'];
$employeeId = (int)$__p['employee_id'];
$leave = new PortalLeaveService($conn, $tenantId, $employeeId);
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$m = fn($v) => number_format((float)$v, 2);
$me = $leave->details() ?? [];
$company = '';
$cq = $conn->prepare("SELECT name FROM tenants WHERE id = ? LIMIT 1");
if ($cq) { $cq->bind_param('i', $tenantId); $cq->execute(); $company = (string)($cq->get_result()->fetch_assoc()['name'] ?? ''); }
if ($company === '') { $company = (string)$_settings->info('name'); }
$leaveOn = $leave->enabled();

/**
 * The same payslip HR sees in payroll (logo, year-to-date, leave balances, employer contributions), for this employee only.
 * It is included from inside a function so its many working variables do not leak into the page, and it runs with
 * PortalSettings, which restricts it to the signed-in employee's own posted payslips.
 */
function emp_render_payslip(int $payrollId): void
{
    global $conn, $tenantId, $employeeId;
    $_settings = new \App\Support\PortalSettings($conn, $tenantId, $employeeId);
    $_GET['id'] = (string)$payrollId;
    include(__DIR__ . '/../admin/payroll/view_payslip.php');
}

function emp_header(string $title, string $active): void
{
    global $h, $company, $me, $leaveOn, $_settings, $conn, $tenantId;
    $first = (string)($me['firstname'] ?? '');
    $full = trim($first . ' ' . (string)($me['lastname'] ?? ''));
    $initials = strtoupper(substr($first, 0, 1) . substr((string)($me['lastname'] ?? ''), 0, 1));
    $menu = [['home', 'employee.php', 'fa-home', 'Home'], ['leave', 'employee_leave.php', 'fa-calendar-check', 'My Leave'],
        ['payslips', 'employee_payslips.php', 'fa-file-invoice-dollar', 'My Payslips'], ['details', 'employee_details.php', 'fa-id-card', 'My Details'],
        ['password', 'employee_password.php', 'fa-key', 'Change Password']];
    if (($_SESSION['employee_portal']['kind'] ?? 'portal') === 'staff') {
        array_pop($menu); // a staff login changes its password from My Account in the main app
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<?php require_once(__DIR__ . '/../admin/inc/header.php') ?>
<body class="pp hold-transition">
<link rel="stylesheet" href="<?php echo base_url ?>dist/css/nuvis-portal.css?v=<?php echo (int)@filemtime(base_app . 'dist/css/nuvis-portal.css') ?>">
<header class="pp-top d-print-none">
  <button class="pp-burger" type="button" id="ppBurger" aria-label="Menu"><i class="fa fa-bars"></i></button>
  <span class="pp-brand"><img src="<?php echo $h(\App\Support\PortalBranding::logoUrl($conn, $tenantId)) ?>" alt="" style="height:28px;width:28px;object-fit:contain;background:#fff;border-radius:7px;padding:2px;margin-right:8px;vertical-align:middle"><?php echo $h($company) ?></span>
  <span class="pp-bell"><?php portal_bell('employee') ?></span>
  <span class="pp-user"><span class="pp-avatar"><?php echo $h($initials) ?></span>
    <span class="pp-who"><b><?php echo $h($full) ?></b><small><?php echo $h($me['designation'] ?? '') ?></small></span></span>
</header>
<nav class="pp-side d-print-none" aria-label="Employee portal">
<?php foreach ($menu as [$key, $file, $icon, $label]): if ($key === 'leave' && !$leaveOn) continue; ?>
  <a href="<?php echo $h($file) ?>" class="<?php echo $key === $active ? 'active' : '' ?>"><i class="fa <?php echo $h($icon) ?>"></i> <?php echo $h($label) ?></a>
<?php endforeach; ?>
  <a href="?action=logout" class="pp-signout"><i class="fa fa-sign-out-alt"></i> Sign out</a>
</nav>
<div class="pp-backdrop" id="ppBackdrop"></div>
<main class="pp-main">
<?php
}

function emp_footer(string $extraJs = ''): void
{
    ?>
</main>
<script>
  (function () {
    var b = document.body;
    document.getElementById('ppBurger').onclick = function () { b.classList.toggle('pp-open'); };
    document.getElementById('ppBackdrop').onclick = function () { b.classList.remove('pp-open'); };
  })();
</script>
<?php echo $extraJs; ?>
</body>
</html>
<?php
}
