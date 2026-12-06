<?php
// Public page: a new staff member opens the emailed link and chooses their own password.
require_once(__DIR__ . '/config.php');
$token = isset($_GET['token']) ? (string)$_GET['token'] : '';
$who = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $q = $conn->prepare("SELECT username, firstname FROM users WHERE email_verify_token = ? AND email_verify_expires >= NOW() AND password = ?");
    $hash = hash('sha256', $token);
    $unset = \App\Services\StaffAccessService::UNSET;
    $q->bind_param('ss', $hash, $unset);
    $q->execute();
    $who = $q->get_result()->fetch_assoc() ?: null;
}
$nvAuth = ['portal' => 'employee', 'heading' => $who ? 'Choose your password' : 'Link not valid', 'sub' => $who ? 'Welcome, ' . $who['firstname'] . '. Choose a password to finish setting up your account.' : ''];
require_once(__DIR__ . '/portal/_auth_top.php');
?>
<?php if ($who): ?>
        <div class="nv-note">Your username for signing in is your email address:<br><strong><?php echo htmlspecialchars((string)$who['username']) ?></strong></div>
        <form id="setpw-frm" action="" method="post">
          <input type="hidden" name="token" value="<?php echo htmlspecialchars($token) ?>">
          <div class="nv-field">
            <label for="sp_password">New password</label>
            <div class="nv-pass">
              <input type="password" class="nv-input" id="sp_password" name="password" autofocus placeholder="8+ characters, letters and numbers" autocomplete="new-password" required>
              <button type="button" class="btn-eye" aria-label="Show password"><i class="far fa-eye" aria-hidden="true"></i></button>
            </div>
            <div class="caps-hint" id="caps-hint" role="status"><i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>Caps Lock is on.</div>
          </div>
          <div class="nv-field">
            <label for="sp_confirm">Confirm password</label>
            <input type="password" class="nv-input" id="sp_confirm" name="confirm" placeholder="Type it again" autocomplete="new-password" required>
          </div>
          <button type="submit" class="nv-btn">Save password</button>
        </form>
<?php else: ?>
        <div class="nv-alert nv-alert-warn" role="alert">This link is not valid, has already been used, or has expired. Ask your administrator to send a new one, or <a href="<?php echo base_url ?>admin/login.php" class="nv-link">sign in</a> if you have already chosen a password.</div>
<?php endif; ?>
<?php require_once(__DIR__ . '/portal/_auth_bottom.php'); ?>
  <script>
    $(document).ready(function(){
      end_loader();
      $('#setpw-frm').submit(function(e){
        e.preventDefault();
        start_loader();
        $.ajax({
          url: _base_url_ + 'classes/Master.php?f=staff_set_password', method: 'POST', data: $(this).serialize(), dataType: 'json',
          error: function(){ alert_toast("An error occurred", 'error'); end_loader(); },
          success: function(resp){
            if(resp.status == 'success'){ location.href = _base_url_ + 'admin/login.php'; }
            else { alert_toast(resp.msg || "Could not save the password", 'error'); end_loader(); }
          }
        });
      });
    });
  </script>
</body>
</html>
