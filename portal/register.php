<?php
require_once('../config.php');
$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$user = null;

if (!empty($token)) {
    $hash = \App\Support\CustomerPortal::tokenHash((string)$token);
    $st = $conn->prepare("SELECT u.*, p.name as party_name, p.email as party_email FROM `customer_portal_users` u JOIN `party_list` p ON u.party_id = p.id WHERE (u.invite_token = ? OR u.invite_token = ?) AND u.invite_expires_at >= NOW()");
    if ($st) {
        $tok = (string)$token;
        $st->bind_param('ss', $hash, $tok);
        $st->execute();
        $user = $st->get_result()->fetch_assoc() ?: null;
    }
}
$nvAuth = ['portal' => 'customer', 'heading' => 'Activate your account', 'sub' => $user ? 'Choose a password to finish setting up your portal access.' : ''];
require_once(__DIR__ . '/_auth_top.php');
?>
<?php if (!$user): ?>
        <div class="nv-alert nv-alert-danger" role="alert">This invitation link is invalid or has expired. Contact the company for a new invitation.</div>
        <div class="nv-center"><a href="login.php" class="nv-link"><i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Back to sign in</a></div>
<?php else: ?>
        <form id="portal-reg-frm" action="" method="post">
          <input type="hidden" name="token" value="<?php echo htmlspecialchars($token) ?>">
          <div class="nv-field">
            <label for="reg_email">Email address</label>
            <input type="email" class="nv-input" id="reg_email" value="<?php echo htmlspecialchars($user['email']) ?>" readonly>
          </div>
          <div class="nv-field">
            <label for="reg_account">Account</label>
            <input type="text" class="nv-input" id="reg_account" value="<?php echo htmlspecialchars((string)$user['party_name']) ?>" readonly>
          </div>
          <div class="nv-field">
            <label for="reg_password">Password</label>
            <div class="nv-pass">
              <input type="password" class="nv-input" id="reg_password" name="password" placeholder="8+ characters, letters and numbers" autocomplete="new-password" required minlength="8">
              <button type="button" class="btn-eye" aria-label="Show password"><i class="far fa-eye" aria-hidden="true"></i></button>
            </div>
            <div class="caps-hint" id="caps-hint" role="status"><i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>Caps Lock is on.</div>
          </div>
          <div class="nv-field">
            <label for="reg_confirm">Confirm password</label>
            <input type="password" class="nv-input" id="reg_confirm" name="confirm_password" placeholder="Type it again" autocomplete="new-password" required minlength="8">
          </div>
          <button type="submit" class="nv-btn">Activate account</button>
        </form>
<?php endif; ?>
<?php require_once(__DIR__ . '/_auth_bottom.php'); ?>

  <script>
    $(document).ready(function(){
      $('#portal-reg-frm').submit(function(e){
        e.preventDefault();
        var pass = $('input[name="password"]').val();
        var confirm_pass = $('input[name="confirm_password"]').val();
        if(pass !== confirm_pass){
          alert_toast("Passwords do not match", 'warning');
          return false;
        }
        start_loader();
        $.ajax({
          url: _base_url_ + 'classes/Master.php?f=customer_register',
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
              alert_toast(resp.msg || "Registration failed", 'danger');
              end_loader();
            }
          }
        });
      });
    });
  </script>
</body>
</html>
