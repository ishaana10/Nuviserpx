<?php
require_once('../config.php');
// Invitations sent before the link was corrected pointed here; hand them on to the activation page.
if (!empty($_GET['token']) && is_string($_GET['token'])) {
    header('Location: register.php?token=' . rawurlencode($_GET['token']), true, 302);
    exit;
}
$nvAuth = ['portal' => 'customer', 'heading' => 'Sign in', 'sub' => 'View your invoices and payments.'];
require_once(__DIR__ . '/_auth_top.php');
?>
        <form id="portal-login-frm" action="" method="post">
          <div class="nv-field">
            <label for="portal_email">Email</label>
            <input type="email" class="nv-input" id="portal_email" name="email" autofocus autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="you@company.com" required>
          </div>
          <div class="nv-field">
            <label for="portal_password">Password</label>
            <div class="nv-pass">
              <input type="password" class="nv-input" id="portal_password" name="password" autocomplete="current-password" placeholder="Your password" required>
              <button type="button" class="btn-eye" aria-label="Show password"><i class="far fa-eye" aria-hidden="true"></i></button>
            </div>
            <div class="caps-hint" id="caps-hint" role="status"><i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>Caps Lock is on.</div>
          </div>
          <div class="nv-row"><a href="forgot_password.php" class="nv-link">Forgot password?</a></div>
          <button type="submit" class="nv-btn">Sign in</button>
        </form>
<?php require_once(__DIR__ . '/_auth_bottom.php'); ?>

  <script>
    $(document).ready(function(){
      end_loader();
      $('#portal-login-frm').submit(function(e){
        e.preventDefault();
        start_loader();
        $.ajax({
          url: _base_url_ + 'classes/Master.php?f=customer_login',
          method: 'POST',
          data: $(this).serialize(),
          dataType: 'json',
          error: err => {
            console.log(err);
            alert_toast("An error occurred", 'error');
            end_loader();
          },
          success: function(resp){
            if(resp.status == 'success'){
              location.href = _base_url_ + 'portal/';
            } else {
              alert_toast(resp.msg || "Invalid credentials", 'danger');
              end_loader();
            }
          }
        });
      });
    });
  </script>
</body>
</html>
