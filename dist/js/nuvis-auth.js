/* Sign-in pages (customer and employee portals): show/hide password and a Caps Lock warning. No dependencies. */
(function () {
  'use strict';
  Array.prototype.forEach.call(document.querySelectorAll('.nv-pass .btn-eye'), function (btn) {
    btn.addEventListener('click', function () {
      var inp = btn.closest('.nv-pass').querySelector('input');
      if (!inp) return;
      var show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      var i = btn.querySelector('i');
      if (i) i.className = show ? 'far fa-eye-slash' : 'far fa-eye';
    });
  });
  var hint = document.getElementById('caps-hint');
  var pw = document.querySelector('.nv-pass input[type="password"]');
  if (hint && pw) {
    var check = function (e) { hint.classList.toggle('on', !!(e.getModifierState && e.getModifierState('CapsLock'))); };
    pw.addEventListener('keydown', check);
    pw.addEventListener('keyup', check);
    pw.addEventListener('blur', function () { hint.classList.remove('on'); });
  }
})();
