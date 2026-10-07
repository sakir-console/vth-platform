/* ==========================================================================
   ভিটিএইচ — login flow: phone → OTP → profile
   Front-end only. There is no backend here: the "send" and "verify" steps are
   simulated so the screens and states can be reviewed. Wire the two marked
   places to the real API.
   ========================================================================== */
(function () {
  'use strict';

  var $  = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  var BN = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
  function toBn(v) { return String(v).replace(/[0-9]/g, function (d) { return BN[+d]; }); }
  /* Bengali digits are what a Bangla keyboard produces, so every numeric field
     normalises them back to Latin before any validation or length check. */
  function toLatin(v) { return String(v).replace(/[০-৯]/g, function (d) { return BN.indexOf(d); }); }
  function digits(v) { return toLatin(v).replace(/\D/g, ''); }

  /* ---------------------------------------------------------------- Theme -- */
  (function theme() {
    var btn = $('#themeToggle');
    if (!btn) return;
    var restoreTimer;

    btn.addEventListener('click', function () {
      var root = document.documentElement;
      var next = root.dataset.theme === 'dark' ? 'light' : 'dark';

      // Suppress transitions for a frame, otherwise properties that carry one
      // keep their old computed value and the page ends up half-themed.
      root.classList.add('theme-switching');
      root.dataset.theme = next;
      void root.offsetWidth;

      window.clearTimeout(restoreTimer);
      restoreTimer = window.setTimeout(function () {
        root.classList.remove('theme-switching');
      }, 60);

      try { localStorage.setItem('vth-theme', next); } catch (e) {}
      var meta = $('meta[name="theme-color"]');
      if (meta) meta.content = next === 'dark' ? '#08050f' : '#0b0714';
    });
  })();

  /* ----------------------------------------------------------- Step machine -- */
  var steps = $$('.step');
  var dots  = $$('#stepDots li');
  var ORDER = ['phone', 'otp', 'profile', 'done'];
  var current = 'phone';

  function go(name) {
    current = name;
    steps.forEach(function (s) {
      s.classList.toggle('is-active', s.dataset.step === name);
    });

    // The dots only track the three real steps; "done" keeps all of them ticked.
    var i = ORDER.indexOf(name);
    dots.forEach(function (d, di) {
      d.classList.toggle('is-active', di === i);
      d.classList.toggle('is-done', di < i);
    });

    var focusable = $('input, button', $('.step.is-active'));
    if (focusable && !reduceMotion) window.setTimeout(function () { focusable.focus(); }, 220);
  }

  /* ------------------------------------------------------------ Step 1: phone */
  var formPhone = $('#formPhone');
  var phoneInput = $('#phone');
  var phoneErr = $('#phoneErr');
  var phoneField = phoneInput && phoneInput.closest('.field');
  var phoneValue = '';

  function normalisePhone(raw) {
    var d = digits(raw);
    if (d.indexOf('880') === 0) d = d.slice(3);   // pasted with country code
    if (d.indexOf('0') === 0) d = d.slice(1);     // local 01… form
    return d;
  }

  function phoneError(d) {
    if (!d) return 'মোবাইল নম্বরটি লিখুন।';
    if (d.length < 10) return 'নম্বরটি ১০ সংখ্যার হতে হবে, যেমন ১৭১২৩৪৫৬৭৮।';
    if (d.length > 10) return 'নম্বরে বেশি সংখ্যা আছে, দেখে নিন।';
    if (d[0] !== '1') return 'বাংলাদেশি মোবাইল নম্বর ১ দিয়ে শুরু হয়।';
    return '';
  }

  if (phoneInput) {
    // Keep what is typed, but show it in Bengali digits to match the page.
    phoneInput.addEventListener('input', function () {
      var d = normalisePhone(phoneInput.value).slice(0, 10);
      phoneInput.value = d ? toBn(d) : '';
      if (phoneField) phoneField.classList.remove('is-invalid');
      if (phoneErr) phoneErr.textContent = '';
    });
  }

  if (formPhone) {
    formPhone.addEventListener('submit', function (e) {
      e.preventDefault();
      var d = normalisePhone(phoneInput.value);
      var msg = phoneError(d);

      if (msg) {
        if (phoneField) phoneField.classList.add('is-invalid');
        if (phoneErr) phoneErr.textContent = msg;
        phoneInput.focus();
        return;
      }

      phoneValue = d;
      var target = $('#otpTarget');
      if (target) target.textContent = '+৮৮০ ' + toBn(d);

      var btn = $('button[type="submit"]', formPhone);
      btn.classList.add('is-busy');

      // ---- Replace with the real "send OTP" request ----
      window.setTimeout(function () {
        btn.classList.remove('is-busy');
        go('otp');
        startResend();
      }, 650);
    });
  }

  /* -------------------------------------------------------------- Step 2: OTP */
  var otpWrap = $('#otpBoxes');
  var otpInputs = otpWrap ? $$('input', otpWrap) : [];
  var otpErr = $('#otpErr');
  var formOtp = $('#formOtp');

  function otpValue() {
    return otpInputs.map(function (i) { return digits(i.value); }).join('');
  }

  function clearOtpError() {
    if (otpWrap) otpWrap.classList.remove('is-invalid');
    if (otpErr) otpErr.textContent = '';
  }

  otpInputs.forEach(function (input, i) {
    input.addEventListener('input', function () {
      var d = digits(input.value);
      input.value = d ? toBn(d.slice(-1)) : '';
      input.classList.toggle('is-filled', !!input.value);
      clearOtpError();

      if (input.value && i < otpInputs.length - 1) otpInputs[i + 1].focus();
      // Submitting as soon as the last box fills saves a tap on mobile.
      if (otpValue().length === otpInputs.length) {
        window.setTimeout(function () { formOtp.requestSubmit(); }, 120);
      }
    });

    input.addEventListener('keydown', function (e) {
      if (e.key === 'Backspace' && !input.value && i > 0) {
        otpInputs[i - 1].focus();
        otpInputs[i - 1].value = '';
        otpInputs[i - 1].classList.remove('is-filled');
        e.preventDefault();
      }
      if (e.key === 'ArrowLeft' && i > 0) { otpInputs[i - 1].focus(); e.preventDefault(); }
      if (e.key === 'ArrowRight' && i < otpInputs.length - 1) { otpInputs[i + 1].focus(); e.preventDefault(); }
    });

    // A pasted or SMS-autofilled code lands in one box — spread it across all six.
    input.addEventListener('paste', function (e) {
      var text = (e.clipboardData || window.clipboardData).getData('text');
      var d = digits(text);
      if (!d) return;
      e.preventDefault();
      d.slice(0, otpInputs.length).split('').forEach(function (ch, k) {
        otpInputs[k].value = toBn(ch);
        otpInputs[k].classList.add('is-filled');
      });
      clearOtpError();
      var next = Math.min(d.length, otpInputs.length - 1);
      otpInputs[next].focus();
      if (otpValue().length === otpInputs.length) formOtp.requestSubmit();
    });
  });

  if (formOtp) {
    formOtp.addEventListener('submit', function (e) {
      e.preventDefault();
      var code = otpValue();

      if (code.length < otpInputs.length) {
        if (otpWrap) otpWrap.classList.add('is-invalid');
        if (otpErr) otpErr.textContent = 'ছয় সংখ্যার কোডটি পুরো লিখুন।';
        (otpInputs.filter(function (i) { return !i.value; })[0] || otpInputs[0]).focus();
        return;
      }

      var btn = $('#otpSubmit');
      btn.classList.add('is-busy');

      // ---- Replace with the real "verify OTP" request ----
      window.setTimeout(function () {
        btn.classList.remove('is-busy');
        stopResend();
        go('profile');
      }, 700);
    });
  }

  var editPhone = $('#editPhone');
  if (editPhone) {
    editPhone.addEventListener('click', function () {
      stopResend();
      go('phone');
    });
  }

  /* ------------------------------------------------------- Resend countdown -- */
  var resendBtn = $('#resendBtn');
  var resendTimer = $('#resendTimer');
  var RESEND_SECONDS = 60;
  var left = RESEND_SECONDS, tick = null;

  function paintTimer() {
    if (!resendTimer) return;
    var m = Math.floor(left / 60), s = left % 60;
    resendTimer.textContent = toBn((m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s);
  }

  function startResend() {
    stopResend();
    left = RESEND_SECONDS;
    if (resendBtn) resendBtn.disabled = true;
    if (resendTimer) resendTimer.hidden = false;
    paintTimer();
    tick = window.setInterval(function () {
      left -= 1;
      paintTimer();
      if (left <= 0) {
        stopResend();
        if (resendBtn) resendBtn.disabled = false;
        if (resendTimer) resendTimer.hidden = true;
      }
    }, 1000);
  }

  function stopResend() { window.clearInterval(tick); tick = null; }

  if (resendBtn) {
    resendBtn.addEventListener('click', function () {
      otpInputs.forEach(function (i) { i.value = ''; i.classList.remove('is-filled'); });
      clearOtpError();
      if (otpInputs[0]) otpInputs[0].focus();
      startResend();
    });
  }

  /* ---------------------------------------------------------- Step 3: profile */
  var profiles = $('#profiles');
  if (profiles) {
    profiles.addEventListener('click', function (e) {
      var btn = e.target.closest('button');
      if (!btn) return;

      var name = btn.dataset.name;
      if (name === 'new') {
        var note = $('#profileNote');
        if (note) note.textContent = 'নতুন প্রোফাইল অ্যাপ থেকে যোগ করা যাবে।';
        return;
      }

      var out = $('#doneName');
      if (out) out.textContent = name;
      go('done');
    });
  }

  go('phone');
})();
