<?php
require_once('../config.php');
use App\Services\EmployeePortalService;

if (isset($_SESSION['employee_portal'])) {
    header('Location: ' . base_url . 'portal/employee.php');
    exit;
}
$token = isset($_GET['token']) ? (string)$_GET['token'] : '';
$invitation = null;
$invalid = false;
if ($token !== '') {
    $invitation = (new EmployeePortalService($conn, $_settings))->invitation($token);
    $invalid = $invitation === null;
}
$nvAuth = ['portal' => 'employee', 'heading' => $invitation ? 'Activate your account' : 'Sign in', 'sub' => $invitation ? 'Welcome, ' . $invitation['name'] . '. Choose a password to activate your account.' : 'Your username is the email address HR has on file for you. If you already have a staff login, its username and password work here too.'];
require_once(__DIR__ . '/_auth_top.php');
?>
<?php if ($invitation): ?>
        <div class="nv-note">Your username for signing in is your email address:<br><strong><?php echo htmlspecialchars((string)$invitation['email']) ?></strong></div>
        <form id="activate-frm" action="" method="post">
          <input type="hidden" name="token" value="<?php echo htmlspecialchars($token) ?>">
          <div class="nv-field">
            <label for="act_password">New password</label>
            <div class="nv-pass">
              <input type="password" class="nv-input" id="act_password" name="password" autofocus placeholder="8+ characters, letters and numbers" autocomplete="new-password" required>
              <button type="button" class="btn-eye" aria-label="Show password"><i class="far fa-eye" aria-hidden="true"></i></button>
            </div>
            <div class="caps-hint" id="caps-hint" role="status"><i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>Caps Lock is on.</div>
          </div>
          <div class="nv-field">
            <label for="act_confirm">Confirm password</label>
            <input type="password" class="nv-input" id="act_confirm" name="confirm" placeholder="Type it again" autocomplete="new-password" required>
          </div>
          <button type="submit" class="nv-btn">Activate and sign in</button>
        </form>
<?php else: ?>
<?php if ($invalid): ?>
        <div class="nv-alert nv-alert-warn" role="alert">This invitation link is invalid, already used or has expired. Ask HR to send a new one, or sign in below if your account is already active.</div>
<?php endif; ?>
        <form id="emp-login-frm" action="" method="post">
          <div class="nv-field">
            <label for="emp_email">Email address or staff username</label>
            <input type="text" inputmode="email" class="nv-input" id="emp_email" name="email" autofocus autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="you@company.com or your staff username" required>
          </div>
          <div class="nv-field">
            <label for="emp_password">Password</label>
            <div class="nv-pass">
              <input type="password" class="nv-input" id="emp_password" name="password" autocomplete="current-password" placeholder="Your password" required>
              <button type="button" class="btn-eye" aria-label="Show password"><i class="far fa-eye" aria-hidden="true"></i></button>
            </div>
            <div class="caps-hint" id="caps-hint" role="status"><i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>Caps Lock is on.</div>
          </div>
          <button type="submit" class="nv-btn">Sign in</button>
        </form>
<?php endif; ?>
        <p class="nv-other">Looking for company accounts? <a href="<?php echo base_url ?>admin/login.php" class="nv-link">Staff sign-in</a></p>
<?php require_once(__DIR__ . '/_auth_bottom.php'); ?>

  <script>
    $(document).ready(function(){
      end_loader();
      function wire(sel, fn){
        $(sel).submit(function(e){
          e.preventDefault();
          start_loader();
          $.ajax({
            url: _base_url_ + 'classes/Master.php?f=' + fn, method: 'POST', data: $(this).serialize(), dataType: 'json',
            error: function(){ alert_toast("An error occurred", 'error'); end_loader(); },
            success: function(resp){
              if(resp.status == 'success'){ location.href = _base_url_ + 'portal/employee.php'; }
              else { alert_toast(resp.msg || "Could not sign in", 'error'); end_loader(); }
            }
          });
        });
      }
      wire('#emp-login-frm', 'employee_portal_login');
      wire('#activate-frm', 'employee_portal_activate');
    });
  </script>
</body>
</html>
