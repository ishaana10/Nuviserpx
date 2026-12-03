<?php
require_once('../config.php');
$nvAuth = ['portal' => 'customer', 'heading' => 'Reset your password', 'sub' => 'Enter your portal email and we will send you a link to choose a new password.'];
require_once(__DIR__ . '/_auth_top.php');
?>
        <form id="portal-forgot-frm" action="" method="post" novalidate>
          <div class="nv-field">
            <label for="forgot_email">Email</label>
            <input type="email" class="nv-input" id="forgot_email" name="email" autofocus autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="you@company.com" required>
          </div>
          <button type="submit" class="nv-btn">Send reset link</button>
        </form>
        <div id="forgot-done" class="nv-alert nv-alert-ok" role="status" style="display:none"></div>
        <div class="nv-center"><a href="login.php" class="nv-link"><i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Back to sign in</a></div>
<?php require_once(__DIR__ . '/_auth_bottom.php'); ?>

  <script>
    $(document).ready(function(){
      end_loader();
      $('#portal-forgot-frm').submit(function(e){
        e.preventDefault();
        var f = $(this);
        start_loader();
        $.ajax({
          url: _base_url_ + 'classes/Master.php?f=customer_forgot_password',
          method: 'POST',
          data: f.serialize(),
          dataType: 'json',
          error: function(){ alert_toast("An error occurred", 'error'); end_loader(); },
          success: function(resp){
            end_loader();
            if (resp.status == 'success') {
              f.hide();
              $('#forgot-done').text(resp.msg).show();
            } else {
              alert_toast(resp.msg || "Could not send the link", 'danger');
            }
          }
        });
      });
    });
  </script>
</body>
</html>
