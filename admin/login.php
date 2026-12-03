<?php require_once('../config.php') ?>
<!DOCTYPE html>
<html lang="en">
<?php require_once('inc/header.php') ?>
<body class="hold-transition login-page nv-login">
  <script>start_loader()</script>
  <style>
    /* Nuvis corporate palette (taken from the logo): navy #0a1f44, blue #2563eb, gold #d9b25a.
       System fonts only: nothing is loaded from outside. */
    body.nv-login.login-page {
      display: block; height: auto; min-height: 100vh; margin: 0; background: #ffffff;
      font-family: "Segoe UI Variable Text", "Segoe UI", system-ui, -apple-system, Roboto, "Helvetica Neue", Arial, sans-serif;
      color: #0f172a; -webkit-font-smoothing: antialiased;
    }
    .nv-shell { display: grid; grid-template-columns: minmax(420px, 46%) 1fr; min-height: 100vh; }

    /* ---- brand panel ---- */
    .nv-brand {
      position: relative; overflow: hidden; color: #fff; padding: 3rem 3.25rem; display: flex; flex-direction: column;
      background:
        radial-gradient(circle at 80% 90%, rgba(217, 178, 90, .22), transparent 52%),
        linear-gradient(155deg, #06142e 0%, #0c2850 55%, #123b7a 100%);
    }
    .nv-brand::after { /* thin gold edge between the two halves */
      content: ''; position: absolute; top: 0; right: 0; bottom: 0; width: 3px;
      background: linear-gradient(180deg, rgba(217, 178, 90, 0) 0%, #d9b25a 50%, rgba(217, 178, 90, 0) 100%);
    }
    .nv-brand-id { display: flex; align-items: center; gap: .85rem; position: relative; z-index: 2; }
    .nv-brand-id img { width: 48px; height: 48px; object-fit: contain; border-radius: 50%; }
    .nv-brand-id span { font-size: 1.05rem; font-weight: 600; letter-spacing: .01em; }
    .nv-brand-copy { position: relative; z-index: 2; max-width: 30rem; margin-top: 4.5rem; }
    .nv-brand-copy h2 { font-size: 2.25rem; line-height: 1.15; font-weight: 600; letter-spacing: -.015em; margin: 0 0 1rem; color: #fff; }
    .nv-brand-copy p { font-size: 1.05rem; line-height: 1.55; color: rgba(255, 255, 255, .8); margin: 0 0 2rem; }
    .nv-points { list-style: none; margin: 0; padding: 0; display: grid; gap: .9rem; }
    .nv-points li { display: flex; align-items: flex-start; gap: .8rem; color: rgba(255, 255, 255, .9); font-size: .97rem; line-height: 1.45; }
    .nv-points i { color: #e6c36d; width: 1.25rem; text-align: center; margin-top: .2rem; }

    /* the logo's gold ring, echoed: one logo and thin rings bleeding off the corner (drawn once on load) */
    .nv-art { position: absolute; right: -170px; bottom: -190px; width: 560px; height: 560px; z-index: 1; pointer-events: none; }
    .nv-art img { position: absolute; inset: 70px; width: 420px; height: 420px; object-fit: contain; opacity: .95; }
    .nv-art svg { position: absolute; inset: 0; width: 100%; height: 100%; }
    .nv-art circle { fill: none; stroke: #d9b25a; stroke-width: 1; stroke-dasharray: 2000; stroke-dashoffset: 2000; animation: nv-ring 2.6s cubic-bezier(.2, .7, .2, 1) forwards; }
    .nv-art circle:nth-child(1) { opacity: .55; }
    .nv-art circle:nth-child(2) { opacity: .35; animation-delay: .15s; }
    .nv-art circle:nth-child(3) { opacity: .2;  animation-delay: .3s; }
    @keyframes nv-ring { to { stroke-dashoffset: 0; } }

    /* ---- form side ---- */
    .nv-formside { background: #f6f8fb; display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 3rem 1.5rem 4rem; position: relative; }
    .nv-form { width: 100%; max-width: 25rem; }
    .nv-form h1, .nv-form h2.nv-h { font-size: 1.85rem; line-height: 1.2; font-weight: 700; letter-spacing: -.01em; color: #0a1f44; margin: 0 0 .4rem; }
    .nv-sub { color: #475569; font-size: .98rem; line-height: 1.5; margin: 0 0 1.75rem; }
    .nv-field { margin-bottom: 1.15rem; }
    .nv-field label { display: block; font-size: .875rem; font-weight: 600; color: #1e293b; margin-bottom: .4rem; }
    .nv-input {
      display: block; width: 100%; height: 3rem; padding: 0 .95rem; font-size: 1rem; color: #0f172a; background: #fff;
      border: 1px solid #8392a7; border-radius: .6rem; transition: border-color .15s, box-shadow .15s;
    }
    .nv-input::placeholder { color: #8392a7; }
    .nv-input:hover { border-color: #5b6b82; }
    .nv-input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, .22); }
    .nv-pass { position: relative; }
    .nv-pass .nv-input { padding-right: 3rem; }
    .nv-pass .btn-eye {
      position: absolute; top: 0; right: 0; height: 3rem; width: 3rem; display: flex; align-items: center; justify-content: center;
      background: transparent; border: 0; color: #475569; border-radius: 0 .6rem .6rem 0; padding: 0;
    }
    .nv-pass .btn-eye:hover { color: #1d4ed8; }
    .caps-hint { display: none; margin-top: .45rem; font-size: .85rem; color: #92400e; }
    .caps-hint.on { display: block; }
    .nv-row { display: flex; justify-content: flex-end; margin: -.3rem 0 1.4rem; }
    .nv-link { color: #1d4ed8; text-decoration: none; font-weight: 500; font-size: .92rem; }
    .nv-link:hover { text-decoration: underline; color: #1e40af; }
    .nv-btn {
      display: block; width: 100%; height: 3rem; border: 0; border-radius: .6rem; color: #fff; font-size: 1rem; font-weight: 600; letter-spacing: .01em; cursor: pointer;
      background: linear-gradient(135deg, #0f2a66 0%, #2563eb 55%, #1d4ed8 100%);
      box-shadow: 0 6px 16px -6px rgba(29, 78, 216, .55); transition: transform .15s, box-shadow .15s, filter .15s;
    }
    .nv-btn:hover { transform: translateY(-1px); box-shadow: 0 12px 22px -8px rgba(29, 78, 216, .6); filter: brightness(1.05); }
    .nv-btn:active { transform: translateY(0); box-shadow: 0 4px 10px -4px rgba(29, 78, 216, .5); }
    .nv-center { text-align: center; margin-top: 1.1rem; }
    .nv-other { margin-top: 1.75rem; padding-top: 1.25rem; border-top: 1px solid #e2e8f0; font-size: .9rem; color: #475569; text-align: center; }
    .nv-legal { margin-top: 2.5rem; font-size: .82rem; color: #64748b; text-align: center; }
    .nv-otp { text-align: center; font-weight: 700; letter-spacing: .4em; font-size: 1.2rem; }

    .nv-login-version {
      position: fixed; right: 14px; bottom: 10px; z-index: 1; font-size: .72rem; color: #64748b;
      font-family: ui-monospace, "Cascadia Code", Consolas, monospace;
    }

    /* keyboard focus, everywhere on this page */
    .nv-login a:focus-visible, .nv-login button:focus-visible { outline: 3px solid #2563eb; outline-offset: 2px; border-radius: .35rem; }

    /* ---- small screens: the brand panel shrinks to a header band ---- */
    @media (max-width: 860px) {
      .nv-shell { grid-template-columns: 1fr; }
      .nv-brand { padding: 1.25rem 1.5rem; }
      .nv-brand::after { top: auto; left: 0; width: auto; height: 3px; background: linear-gradient(90deg, rgba(217, 178, 90, 0), #d9b25a 50%, rgba(217, 178, 90, 0)); }
      .nv-brand-copy, .nv-art { display: none; }
      .nv-formside { justify-content: flex-start; padding-top: 2rem; }
      .nv-form h1, .nv-form h2.nv-h { font-size: 1.6rem; }
    }
    @media (max-height: 820px) and (min-width: 861px) { .nv-art { display: none; } }   /* short screens: the copy needs the room */
    @media (prefers-reduced-motion: reduce) {
      .nv-art circle { animation: none; stroke-dashoffset: 0; }
      .nv-btn, .nv-input { transition: none; }
      .nv-btn:hover { transform: none; }
    }
  </style>

  <div class="nv-shell">
    <aside class="nv-brand">
      <div class="nv-brand-id">
        <img src="<?= validate_image($_settings->info('logo')) ?>" alt="">
        <span><?php echo htmlspecialchars((string)$_settings->info('name')) ?></span>
      </div>
      <div class="nv-brand-copy">
        <h2>One ledger for every company you run.</h2>
        <p>Sales, purchasing, inventory, payroll and accounting in a single system.</p>
        <ul class="nv-points">
          <li><i class="fas fa-building" aria-hidden="true"></i><span>Each company's records stay separate from every other company's.</span></li>
          <li><i class="fas fa-user-shield" aria-hidden="true"></i><span>Staff see only what their role allows.</span></li>
          <li><i class="fas fa-clipboard-list" aria-hidden="true"></i><span>Every sign-in and change is recorded in the audit log.</span></li>
        </ul>
      </div>
      <div class="nv-art" aria-hidden="true">
        <svg viewBox="0 0 560 560"><circle cx="280" cy="280" r="215"/><circle cx="280" cy="280" r="248"/><circle cx="280" cy="280" r="278"/></svg>
        <img src="<?= validate_image($_settings->info('logo')) ?>" alt="">
      </div>
    </aside>

    <main class="nv-formside">
      <div class="nv-form">

        <!-- Login View -->
        <div id="login-view">
          <h1>Sign in</h1>
          <p class="nv-sub">Use your ERPX username or email.</p>
          <form id="login-frm" action="" method="post">
            <div class="nv-field">
              <label for="login_username">Username or email</label>
              <input type="text" class="nv-input" id="login_username" name="username" autofocus autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="e.g. jsmith" required>
            </div>
            <div class="nv-field">
              <label for="login_password">Password</label>
              <div class="nv-pass">
                <input type="password" class="nv-input" id="login_password" name="password" autocomplete="current-password" placeholder="Your password" required>
                <button type="button" class="btn-eye" aria-label="Show password"><i class="far fa-eye" aria-hidden="true"></i></button>
              </div>
              <div class="caps-hint" id="caps-hint" role="status"><i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>Caps Lock is on.</div>
            </div>
            <div class="nv-row"><a href="javascript:void(0)" id="btn-forgot-toggle" class="nv-link">Forgot password?</a></div>
            <button type="submit" class="nv-btn">Sign in</button>
          </form>
          <p class="nv-other">Employee viewing payslips? <a href="<?php echo base_url ?>portal/employee_login.php" class="nv-link">Employee Portal</a></p>
        </div>

        <!-- Forgot Password View -->
        <div id="forgot-view" style="display: none;">
          <h2 class="nv-h">Reset your password</h2>
          <p class="nv-sub">Enter your username or registered email. We'll send a 6-digit code to your email.</p>
          <form id="forgot-frm" action="" method="post">
            <div class="nv-field">
              <label for="forgot_email">Username or email</label>
              <input type="text" class="nv-input" id="forgot_email" name="email" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="e.g. jsmith@company.com" required>
            </div>
            <button type="submit" class="nv-btn">Send code</button>
            <div class="nv-center"><a href="javascript:void(0)" class="btn-login-toggle nv-link"><i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Back to sign in</a></div>
          </form>
        </div>

        <!-- OTP Reset Password View -->
        <div id="otp-view" style="display: none;">
          <h2 class="nv-h">Enter your code</h2>
          <p class="nv-sub">Check your inbox for the 6-digit code, then choose a new password.</p>
          <form id="otp-frm" action="" method="post">
            <input type="hidden" name="email" id="otp_email" value="">
            <div class="nv-field">
              <label for="otp_code">6-digit code</label>
              <input type="text" class="nv-input nv-otp" id="otp_code" name="otp_code" maxlength="6" inputmode="numeric" autocomplete="one-time-code" placeholder="000000" required>
            </div>
            <div class="nv-field">
              <label for="otp_password">New password</label>
              <input type="password" class="nv-input" id="otp_password" name="password" placeholder="At least 8 characters" minlength="8" maxlength="72" autocomplete="new-password" required>
            </div>
            <button type="submit" class="nv-btn">Reset password</button>
            <div class="nv-center"><a href="javascript:void(0)" class="btn-login-toggle nv-link"><i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Back to sign in</a></div>
          </form>
        </div>

        <p class="nv-legal">&copy; <?php echo date('Y') ?> Nuvis ERPX. A property of <a href="https://nuvistechnologies.com.fj/ERPX" target="_blank" rel="noopener" class="nv-link">Nuvis Technologies</a>.</p>
      </div>
    </main>
  </div>

  <div class="nv-login-version" title="<?= htmlspecialchars(\App\Support\AppVersion::get('full')) ?>">
    v<?= htmlspecialchars(\App\Support\AppVersion::get('version')) ?> &middot; build <?= htmlspecialchars(\App\Support\AppVersion::get('build')) ?>
  </div>

<script>
  $(document).ready(function(){
    end_loader();

    $('.btn-eye').click(function(){
      var inp = $(this).closest('.nv-pass').find('input');
      var show = inp.attr('type') === 'password';
      inp.attr('type', show ? 'text' : 'password');
      $(this).attr('aria-label', show ? 'Hide password' : 'Show password')
             .find('i').attr('class', show ? 'far fa-eye-slash' : 'far fa-eye');
    });

    $('#btn-forgot-toggle').click(function(){
      $('#login-view').slideUp();
      $('#forgot-view').slideDown();
    });

    $('.btn-login-toggle').click(function(){
      $('#forgot-view, #otp-view').slideUp();
      $('#login-view').slideDown();
    });

    $('#login-frm').submit(function(e){
      e.preventDefault();
      start_loader();
      $.ajax({
        url:_base_url_+'classes/Login.php?f=login',
        method:'POST',
        data:$(this).serialize(),
        dataType:'json',
        error:err=>{
          console.log(err);
          alert_toast("An error occurred",'error');
          end_loader();
        },
        success:function(resp){
          if(resp.status == 'success'){
            location.href = _base_url_ + 'admin/';
          }else if(resp.status == 'locked'){
            alert_toast(resp.msg || "Too many failed attempts. Try again later.",'error');
            end_loader();
          }else if(resp.status == 'incorrect'){
            alert_toast("Incorrect username or password.",'error');
            end_loader();
          }else{
            alert_toast("An error occurred",'error');
            end_loader();
          }
        }
      });
    });

    $('#forgot-frm').submit(function(e){
      e.preventDefault();
      start_loader();
      $.ajax({
        url:_base_url_+'classes/Login.php?f=request_otp',
        method:'POST',
        data:$(this).serialize(),
        dataType:'json',
        error:err=>{
          console.log(err);
          alert_toast("An error occurred",'error');
          end_loader();
        },
        success:function(resp){
          end_loader();
          if(resp.status == 'success'){
            alert_toast(resp.msg, 'success');
            $('#otp_email').val($('#forgot-frm [name=email]').val());
            $('#forgot-view').slideUp();
            $('#otp-view').slideDown();
          }else{
            alert_toast(resp.msg, 'error');
          }
        }
      });
    });

    $('#otp-frm').submit(function(e){
      e.preventDefault();
      start_loader();
      $.ajax({
        url:_base_url_+'classes/Login.php?f=reset_password_otp',
        method:'POST',
        data:$(this).serialize(),
        dataType:'json',
        error:err=>{
          console.log(err);
          alert_toast("An error occurred",'error');
          end_loader();
        },
        success:function(resp){
          end_loader();
          if(resp.status == 'success'){
            alert_toast(resp.msg, 'success');
            $('#otp-view').slideUp();
            $('#login-view').slideDown();
          }else{
            alert_toast(resp.msg, 'error');
          }
        }
      });
    });
  });
</script>

<script>
  // Caps Lock warning on the password field.
  (function(){
    var pw = document.getElementById('login_password'), hint = document.getElementById('caps-hint');
    if (!pw || !hint) return;
    function check(e){ hint.classList.toggle('on', !!(e.getModifierState && e.getModifierState('CapsLock'))); }
    pw.addEventListener('keydown', check);
    pw.addEventListener('keyup', check);
    pw.addEventListener('blur', function(){ hint.classList.remove('on'); });
  })();
</script>
</body>
</html>
