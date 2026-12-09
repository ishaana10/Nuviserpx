<?php
/**
 * Opening half of the customer / employee portal sign-in pages: document head, brand panel, and the start of the form side.
 * Set $nvAuth before requiring this file:  ['portal' => 'customer'|'employee', 'heading' => '...', 'sub' => '...'].
 * The page then prints its form and finishes with _auth_bottom.php, then its own script and </body></html>.
 */
$nvAuth = $nvAuth ?? [];
$nvPortal = ($nvAuth['portal'] ?? 'customer') === 'employee' ? 'employee' : 'customer';
$nvCompany = (string)$_settings->info('name');
$nvLogo = \App\Support\PortalBranding::logoUrl($conn);
// The company's own colour tints the main button, but only when it is a plain #rrggbb value.
$nvTint = (string)$_settings->info('portal_primary_color');
$nvTint = preg_match('/^#[0-9a-fA-F]{6}$/', $nvTint) && strtolower($nvTint) !== '#0284c7' ? $nvTint : ''; // #0284c7 = old default, not a brand choice
if ($nvPortal === 'employee') {
    $nvTitle = 'Your pay and leave, in one place.';
    $nvLead = 'See your payslips, year-to-date totals and leave balances, and request time off.';
    $nvPoints = [['fa-file-invoice-dollar', 'Every payslip, with year-to-date totals.'], ['fa-calendar-check', 'Leave balances, requests and a team calendar.'], ['fa-user-lock', 'Your details are visible to you only.']];
    $nvLabel = 'Employee Portal';
} else {
    $nvTitle = 'Your account, always up to date.';
    $nvLead = 'View and download your invoices, and see the payments we have received.';
    $nvPoints = [['fa-file-invoice', 'Invoices and statements, ready to download.'], ['fa-receipt', 'Every payment we receive from you, listed.'], ['fa-bell', 'A notice when a new invoice or payment is added.']];
    $nvLabel = 'Customer Portal';
}
?>
<!DOCTYPE html>
<html lang="en">
<?php require_once(__DIR__ . '/../admin/inc/header.php') ?>
<body class="hold-transition login-page nv-login">
  <link rel="stylesheet" href="<?php echo base_url ?>dist/css/nuvis-auth.css?v=<?php echo (int)@filemtime(base_app . 'dist/css/nuvis-auth.css') ?>">
<?php if ($nvTint !== ''): ?>
  <style>.nv-btn { background: <?php echo htmlspecialchars($nvTint) ?>; box-shadow: 0 6px 16px -6px <?php echo htmlspecialchars($nvTint) ?>; }</style>
<?php endif; ?>
  <div class="nv-shell">
    <aside class="nv-brand">
      <div class="nv-brand-id">
        <img src="<?php echo htmlspecialchars($nvLogo) ?>" alt="">
        <span><?php echo htmlspecialchars($nvCompany) ?></span>
      </div>
      <div class="nv-brand-copy">
        <span class="nv-eyebrow"><?php echo htmlspecialchars($nvLabel) ?></span>
        <h2><?php echo htmlspecialchars($nvTitle) ?></h2>
        <p><?php echo htmlspecialchars($nvLead) ?></p>
        <ul class="nv-points">
<?php foreach ($nvPoints as [$ic, $tx]): ?>
          <li><i class="fas <?php echo htmlspecialchars($ic) ?>" aria-hidden="true"></i><span><?php echo htmlspecialchars($tx) ?></span></li>
<?php endforeach; ?>
        </ul>
      </div>
      <div class="nv-art" aria-hidden="true">
        <svg viewBox="0 0 560 560"><circle cx="280" cy="280" r="215"/><circle cx="280" cy="280" r="248"/><circle cx="280" cy="280" r="278"/></svg>
        <div class="nv-mark"><img src="<?php echo htmlspecialchars($nvLogo) ?>" alt=""><span class="nv-shine"></span></div>
      </div>
    </aside>

    <main class="nv-formside">
      <div class="nv-form">
        <h1><?php echo htmlspecialchars((string)($nvAuth['heading'] ?? 'Sign in')) ?></h1>
<?php if (!empty($nvAuth['sub'])): ?>
        <p class="nv-sub"><?php echo htmlspecialchars((string)$nvAuth['sub']) ?></p>
<?php endif; ?>
