<?php
require_once('../config.php');
$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$valid = false;
if ($token !== '') {
    $hash = \App\Support\CustomerPortal::tokenHash($token);
    $st = $conn->prepare("SELECT id FROM `customer_portal_users` WHERE `invite_token` = ? AND `invite_expires_at` >= NOW() AND `status` = 1 LIMIT 1");
    if ($st) {
        $st->bind_param('s', $hash);
        $st->execute();
        $valid = (bool)$st->get_result()->fetch_assoc();
    }
}
$nvAuth = ['portal' => 'customer', 'heading' => 'Choose a new password', 'sub' => $valid ? 'At least 8 characters, with letters and numbers.' : ''];
require_once(__DIR__ . '/_auth_top.php');
?>
<?php if (!$valid): ?>
        <div class="nv-alert nv-alert-danger" role="alert">This reset link is invalid or has expired.</div>
        <div class="nv-center"><a href="forgot_password.php" class="nv-link">Request a new link</a></div>
<?php else: ?>
        <form id="portal-reset-frm" action="" method="post" novalidate>
          <input type="hidden" name="token" value="<?php echo htmlspecialchars($token) ?>">
          <div class="nv-field">
            <label for="reset_password">New password</label>
            <div class="nv-pass">
              <input type="password" class="nv-input" id="reset_password" name="password" autofocus autocomplete="new-password" placeholder="New password" required>
              <button type="button" class="btn-eye" aria-label="Show password"><i class="far fa-eye" aria-hidden="true"></i></button>
            </div>
            <div class="caps-hint" id="caps-hint" role="status"><i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>Caps Lock is on.</div>
          </div>
          <div class="nv-field">
            <label for="reset_confirm">Confirm new password</label>
            <input type="password" class="nv-input" id="reset_confirm" name="confirm_password" autocomplete="new-password" placeholder="Type it again" required>
          </div>
          <button type="submit" class="nv-btn">Change password</button>
        </form>
        <div class="nv-center"><a href="login.php" class="nv-link">Back to sign in</a></div>
<?php endif; ?>
<?php require_once(__DIR__ . '/_auth_bottom.php'); ?>

  <script>
    $(document).ready(function(){
      end_loader();
      $('#portal-reset-frm').submit(function(e){
        e.preventDefault();
        var f = $(this);
        if (f.find('[name=password]').val() !== f.find('[name=confirm_password]').val()) {
          alert_toast("The two passwords do not match", 'warning');
          return;
        }
        start_loader();
        $.ajax({
          url: _base_url_ + 'classes/Master.php?f=customer_reset_password',
          method: 'POST',
          data: f.serialize(),
          dataType: 'json',
          error: function(){ alert_toast("An error occurred", 'error'); end_loader(); },
          success: function(resp){
            end_loader();
            if (resp.status == 'success') {
              alert_toast(resp.msg, 'success');
              setTimeout(function(){ location.href = 'login.php'; }, 1800);
            } else {
              alert_toast(resp.msg || "Could not change the password", 'danger');
            }
          }
        });
      });
    });
  </script>
</body>
</html>
