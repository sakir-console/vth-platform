/* ==========================================================================
   ভিটিএইচ (Virtual Tutorial Home) — landing page behaviour
   No dependencies. Every block guards against its nodes being absent.
   ========================================================================== */
(function () {
  'use strict';

  var $  = function (sel, ctx) { return (ctx || document).querySelector(sel); };
  var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); };
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* Latin digits -> Bengali digits, used by every number the page animates. */
  var BN = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
  function toBn(value) {
    return String(value).replace(/[0-9]/g, function (d) { return BN[+d]; });
  }

  /* ---------------------------------------------------------------- Theme -- */
  (function theme() {
    var btn = $('#themeToggle');
    if (!btn) return;
    var restoreTimer;

    btn.addEventListener('click', function () {
      var root = document.documentElement;
      var next = root.dataset.theme === 'dark' ? 'light' : 'dark';

      // Transitions are suppressed for one frame while the theme flips. Without
      // this, any property that carries a transition (body background, card
      // border-color, the header's backdrop) keeps its previous computed value
      // instead of re-resolving the new token, leaving the page half-themed.
      root.classList.add('theme-switching');
      root.dataset.theme = next;
      void root.offsetWidth;                       // force a synchronous restyle

      // setTimeout rather than requestAnimationFrame: rAF does not fire at all
      // in a hidden tab, which would leave the class — and every transition on
      // the page — stuck off until the tab was looked at again.
      window.clearTimeout(restoreTimer);
      restoreTimer = window.setTimeout(function () {
        root.classList.remove('theme-switching');
      }, 60);

      try { localStorage.setItem('vth-theme', next); } catch (e) {}
      var meta = document.querySelector('meta[name="theme-color"]');
      if (meta) meta.content = next === 'dark' ? '#08050f' : '#0b0714';
    });
  })();

  /* -------------------------------------------------------- Sticky header -- */
  (function stickyHeader() {
    var header = $('#header');
    if (!header) return;

    var ticking = false;
    function update() {
      header.classList.toggle('is-stuck', window.scrollY > 24);
      ticking = false;
    }
    window.addEventListener('scroll', function () {
      if (!ticking) { window.requestAnimationFrame(update); ticking = true; }
    }, { passive: true });
    update();
  })();

  /* ------------------------------------------------------ Nav dropdowns -- */
  (function dropdowns() {
    var items = $$('[data-dropdown]');
    if (!items.length) return;

    var closeTimer;

    function closeAll(except) {
      items.forEach(function (item) {
        if (item === except) return;
        item.classList.remove('is-open');
        var btn = $('.nav__link', item);
        if (btn) btn.setAttribute('aria-expanded', 'false');
      });
    }

    items.forEach(function (item) {
      var btn = $('.nav__link', item);

      // Pointer: open on hover with a small close delay so the gap is forgiving.
      item.addEventListener('mouseenter', function () {
        window.clearTimeout(closeTimer);
        closeAll(item);
        item.classList.add('is-open');
        if (btn) btn.setAttribute('aria-expanded', 'true');
      });
      item.addEventListener('mouseleave', function () {
        closeTimer = window.setTimeout(function () {
          item.classList.remove('is-open');
          if (btn) btn.setAttribute('aria-expanded', 'false');
        }, 160);
      });

      // Keyboard / touch: toggle on click.
      if (btn) {
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          var open = item.classList.contains('is-open');
          closeAll();
          item.classList.toggle('is-open', !open);
          btn.setAttribute('aria-expanded', String(!open));
        });
      }
    });

    document.addEventListener('click', function (e) {
      if (!e.target.closest('[data-dropdown]')) closeAll();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeAll();
    });
  })();

  /* --------------------------------------------------------- Mobile drawer -- */
  (function drawer() {
    var burger = $('#burger');
    var scrim  = $('#drawerScrim');
    var close  = $('#drawerClose');
    var panel  = $('#drawer');
    if (!burger || !panel) return;

    function setOpen(open) {
      document.body.classList.toggle('drawer-open', open);
      document.body.classList.toggle('no-scroll', open);
      burger.setAttribute('aria-expanded', String(open));
    }

    burger.addEventListener('click', function () {
      setOpen(!document.body.classList.contains('drawer-open'));
    });
    if (scrim) scrim.addEventListener('click', function () { setOpen(false); });
    if (close) close.addEventListener('click', function () { setOpen(false); });

    // Close after tapping any in-page link inside the drawer.
    $$('a[href^="#"]', panel).forEach(function (a) {
      a.addEventListener('click', function () { setOpen(false); });
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') setOpen(false);
    });

    // Drop back to desktop nav if the viewport grows past the breakpoint.
    window.addEventListener('resize', function () {
      if (window.innerWidth > 1100) setOpen(false);
    });

    // Drawer accordion groups
    $$('[data-acc-nav]').forEach(function (group) {
      var btn = $('.acc-nav__btn', group);
      if (!btn) return;
      btn.addEventListener('click', function () {
        var open = group.classList.contains('is-open');
        $$('[data-acc-nav]').forEach(function (g) { g.classList.remove('is-open'); });
        group.classList.toggle('is-open', !open);
      });
    });
  })();

  /* --------------------------------------------------------- Search panel -- */
  (function search() {
    var panel = $('#searchPanel');
    var open  = $('#searchOpen');
    var input = $('#searchInput');
    if (!panel || !open) return;

    function setOpen(state) {
      panel.classList.toggle('is-open', state);
      document.body.classList.toggle('no-scroll', state);
      if (state && input) window.setTimeout(function () { input.focus(); }, 60);
    }

    open.addEventListener('click', function () { setOpen(true); });
    panel.addEventListener('click', function (e) {
      if (e.target === panel) setOpen(false);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') setOpen(false);
      // "/" focuses search, unless the user is already typing in a field.
      if (e.key === '/' && !/^(INPUT|TEXTAREA)$/.test(document.activeElement.tagName)) {
        e.preventDefault();
        setOpen(true);
      }
    });
    $$('.search-tags button', panel).forEach(function (tag) {
      tag.addEventListener('click', function () {
        if (input) { input.value = tag.textContent.trim(); input.focus(); }
      });
    });
  })();

  /* --------------------------------------------------------- Scroll reveal -- */
  (function reveal() {
    var nodes = $$('.reveal');
    if (!nodes.length) return;

    if (reduceMotion || !('IntersectionObserver' in window)) {
      nodes.forEach(function (n) { n.classList.add('is-in'); });
      return;
    }

    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-in');
        io.unobserve(entry.target);
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });

    nodes.forEach(function (n) { io.observe(n); });
  })();

  /* ------------------------------------------------------- Stat counters -- */
  (function counters() {
    var wrap = $('#stats');
    if (!wrap) return;
    var nums = $$('[data-count]', wrap);
    if (!nums.length) return;

    function run(el) {
      var target   = parseFloat(el.dataset.count);
      var decimals = parseInt(el.dataset.decimals || '0', 10);
      var suffix   = el.dataset.suffix || '';

      if (reduceMotion) {
        el.textContent = toBn(target.toFixed(decimals)) + suffix;
        return;
      }

      var duration = 1500;
      var start = null;
      function step(now) {
        if (start === null) start = now;
        var p = Math.min((now - start) / duration, 1);
        var eased = 1 - Math.pow(1 - p, 3);           // easeOutCubic
        el.textContent = toBn((target * eased).toFixed(decimals)) + suffix;
        if (p < 1) window.requestAnimationFrame(step);
      }
      window.requestAnimationFrame(step);
    }

    if (!('IntersectionObserver' in window)) { nums.forEach(run); return; }

    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        nums.forEach(run);
        io.disconnect();
      });
    }, { threshold: 0.4 });
    io.observe(wrap);
  })();

  /* ------------------------------------------------- Seamless ticker loop -- */
  (function ticker() {
    var track = $('#tickerTrack');
    if (!track) return;
    // The CSS animation translates by -50%, so the content must be duplicated once.
    track.innerHTML += track.innerHTML;
    $$('a', track).slice(track.children.length / 2).forEach(function (a) {
      a.setAttribute('aria-hidden', 'true');
      a.setAttribute('tabindex', '-1');
    });

    var bar = track.closest('.ticker');
    var pause = $('#tickerPause');
    if (bar && pause) {
      pause.addEventListener('click', function () {
        var paused = bar.classList.toggle('is-paused');
        pause.setAttribute('aria-pressed', String(paused));
        pause.setAttribute('aria-label', paused ? 'সার্কুলার স্ক্রল চালু করুন' : 'সার্কুলার স্ক্রল থামান');
      });
    }
  })();

  /* ------------------------------------------------------ Feature carousel -- */
  (function featureCarousel() {
    var track = $('#fcarTrack');
    if (!track) return;

    var cards = $$('.fcard', track);
    if (!cards.length) return;

    var dotsWrap = $('#fcarDots');
    var prev = $('#fcarPrev');
    var next = $('#fcarNext');

    // One card plus one gap, measured rather than assumed, so the CSS stays
    // the single source of truth for how many cards are visible.
    function step() {
      return cards.length > 1
        ? cards[1].offsetLeft - cards[0].offsetLeft
        : cards[0].offsetWidth;
    }

    function pageCount() {
      var s = step();
      if (!s) return 1;
      var perView = Math.max(1, Math.round(track.clientWidth / s));
      return Math.max(1, cards.length - perView + 1);
    }

    function activeIndex() {
      var s = step();
      return s ? Math.round(track.scrollLeft / s) : 0;
    }

    function sync() {
      var n = pageCount();
      var i = Math.min(activeIndex(), n - 1);
      if (dotsWrap) {
        $$('button', dotsWrap).forEach(function (b, bi) {
          b.classList.toggle('is-active', bi === i);
        });
      }
      var atStart = track.scrollLeft <= 2;
      var atEnd = track.scrollLeft >= track.scrollWidth - track.clientWidth - 2;
      if (prev) prev.classList.toggle('is-off', atStart);
      if (next) next.classList.toggle('is-off', atEnd);
    }

    function buildDots() {
      if (dotsWrap) {
        var n = pageCount();
        dotsWrap.innerHTML = '';
        for (var i = 0; i < n; i++) {
          var b = document.createElement('button');
          b.type = 'button';
          b.dataset.i = i;
          b.setAttribute('aria-label', 'ফিচার ' + toBn(i + 1));
          dotsWrap.appendChild(b);
        }
      }
      sync();
    }

    if (prev) prev.addEventListener('click', function () { track.scrollLeft -= step(); });
    if (next) next.addEventListener('click', function () { track.scrollLeft += step(); });
    if (dotsWrap) {
      dotsWrap.addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (b) track.scrollLeft = (+b.dataset.i) * step();
      });
    }

    var scrollTimer;
    track.addEventListener('scroll', function () {
      window.clearTimeout(scrollTimer);
      scrollTimer = window.setTimeout(sync, 80);
    }, { passive: true });

    var resizeTimer;
    window.addEventListener('resize', function () {
      window.clearTimeout(resizeTimer);
      resizeTimer = window.setTimeout(buildDots, 160);
    });

    buildDots();
  })();

  /* ----------------------------------------------------- Demo exam preview -- */
  (function demoExam() {
    var qEl   = $('#examQ');
    var sEl   = $('#examSubject');
    var oEl   = $('#examOpts');
    var iEl   = $('#examIndex');
    var bar   = $('#examBar');
    var timer = $('#examTimer');
    var dots  = $('#examDots');
    if (!qEl || !oEl) return;

    // Primary-level NCTB questions. Each carries the plain-Bangla explanation
    // VTH would give — that explanation is the point of the demo, not the score.
    var QUESTIONS = [
      {
        subject: '৩য় শ্রেণি · প্রাথমিক গণিত',
        q: '৭ × ৬ = কত?',
        options: ['৩৬', '৪২', '৪৮', '৪৯'],
        answer: 1,
        why: '৭ কে ৬ বার যোগ করলেই হয়: ৭+৭+৭+৭+৭+৭ = ৪২। নামতা মনে না থাকলে ছয়টা ঘরে সাতটা করে আম সাজিয়ে গুনে দেখো।'
      },
      {
        subject: '৩য় শ্রেণি · আমার বাংলা বই',
        q: '‘বন্ধু’ শব্দে যুক্তবর্ণটি কোনটি?',
        options: ['ন্ধ', 'ব্ধ', 'ন্দ', 'দ্ধ'],
        answer: 0,
        why: '‘বন্ধু’ ভাঙলে হয় ব + ন্‌ + ধ + উ। এখানে ন্‌ আর ধ মিলে তৈরি হয়েছে ন্ধ।'
      },
      {
        subject: '৩য় শ্রেণি · প্রাথমিক বিজ্ঞান',
        q: 'উদ্ভিদ খাবার তৈরি করে কোনটির সাহায্যে?',
        options: ['চাঁদের আলো', 'সূর্যের আলো', 'বাতাসের গতি', 'মাটির রং'],
        answer: 1,
        why: 'পাতা সূর্যের আলো, পানি আর বাতাস কাজে লাগিয়ে নিজের খাবার বানায়। তাই গাছ রোদের দিকে ঝুঁকে থাকে।'
      },
      {
        subject: '৩য় শ্রেণি · প্রাথমিক গণিত',
        q: '১৮ ÷ ৩ = কত?',
        options: ['৫', '৬', '৭', '৯'],
        answer: 1,
        why: '১৮টা আম তিন ভাগে ভাগ করলে প্রতি ভাগে পড়ে ৬টা। এখানে ভুল হলে আগে ৩-এর নামতাটা ঝালিয়ে নেওয়া দরকার।'
      }
    ];

    var KEYS = ['ক', 'খ', 'গ', 'ঘ'];
    var idx = 0;
    var seconds = 1185;                       // 19:45 — the 20-minute routine
    var cycleTimer = null;
    var whyEl = $('#examWhy');

    function showWhy(on) {
      if (!whyEl) return;
      whyEl.textContent = on ? QUESTIONS[idx].why : '';
      whyEl.hidden = !on;
    }

    function pad(n) { return (n < 10 ? '0' : '') + n; }

    function renderDots() {
      if (!dots) return;
      dots.innerHTML = QUESTIONS.map(function (_, i) {
        return '<i class="' + (i <= idx ? 'on' : '') + '"></i>';
      }).join('');
    }

    function render() {
      var item = QUESTIONS[idx];
      if (sEl) sEl.textContent = item.subject;
      qEl.textContent = item.q;
      if (iEl) iEl.textContent = toBn(pad(idx + 1));
      if (bar) bar.style.width = ((idx + 1) / QUESTIONS.length * 100) + '%';
      renderDots();

      oEl.innerHTML = item.options.map(function (text, i) {
        return '<button class="opt" type="button" data-i="' + i + '">' +
               '<span class="opt__key">' + KEYS[i] + '</span><span>' + text + '</span></button>';
      }).join('');
      showWhy(false);

      if (reduceMotion) { showWhy(true); return; }

      // Auto-play: reveal the correct option with its explanation, then advance.
      cycleTimer = window.setTimeout(function () {
        var btns = $$('.opt', oEl);
        if (btns[item.answer]) btns[item.answer].classList.add('is-correct');
        showWhy(true);
        cycleTimer = window.setTimeout(function () {
          idx = (idx + 1) % QUESTIONS.length;
          render();
        }, 3600);
      }, 2400);
    }

    // Clicking an option stops autoplay and grades that choice.
    oEl.addEventListener('click', function (e) {
      var btn = e.target.closest('.opt');
      if (!btn) return;
      window.clearTimeout(cycleTimer);
      $$('.opt', oEl).forEach(function (b) { b.classList.remove('is-correct', 'is-wrong'); });
      var chosen = +btn.dataset.i;
      var correct = QUESTIONS[idx].answer;
      btn.classList.add(chosen === correct ? 'is-correct' : 'is-wrong');
      if (chosen !== correct) $$('.opt', oEl)[correct].classList.add('is-correct');
      showWhy(true);                          // a wrong answer earns the explanation
      cycleTimer = window.setTimeout(function () {
        idx = (idx + 1) % QUESTIONS.length;
        render();
      }, 4200);
    });

    if (timer && !reduceMotion) {
      window.setInterval(function () {
        seconds = seconds > 0 ? seconds - 1 : 899;
        timer.textContent = toBn(pad(Math.floor(seconds / 60)) + ':' + pad(seconds % 60));
      }, 1000);
    }

    render();
  })();

  /* -------------------------------------------------------- Guideline tabs -- */
  (function tabs() {
    var buttons = $$('.tab');
    var panels  = $$('.guide');
    if (!buttons.length || !panels.length) return;

    buttons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var key = btn.dataset.tab;
        buttons.forEach(function (b) {
          var on = b === btn;
          b.classList.toggle('is-active', on);
          b.setAttribute('aria-selected', String(on));
        });
        panels.forEach(function (p) {
          p.classList.toggle('is-active', p.dataset.panel === key);
        });
      });
    });
  })();

  /* ---------------------------------------------------------- FAQ accordion -- */
  (function faq() {
    var items = $$('.acc__item');
    if (!items.length) return;

    items.forEach(function (item) {
      var btn = $('.acc__btn', item);
      if (!btn) return;
      btn.addEventListener('click', function () {
        var open = item.classList.contains('is-open');
        items.forEach(function (other) {
          other.classList.remove('is-open');
          var b = $('.acc__btn', other);
          if (b) b.setAttribute('aria-expanded', 'false');
        });
        item.classList.toggle('is-open', !open);
        btn.setAttribute('aria-expanded', String(!open));
      });
    });
  })();

  /* ------------------------------------------------------------- Back to top -- */
  (function backToTop() {
    var btn = $('#toTop');
    if (!btn) return;
    var ticking = false;

    function update() {
      btn.classList.toggle('is-on', window.scrollY > 600);
      ticking = false;
    }
    window.addEventListener('scroll', function () {
      if (!ticking) { window.requestAnimationFrame(update); ticking = true; }
    }, { passive: true });

    btn.addEventListener('click', function () {
      window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
    });
  })();

  /* ------------------------------------------------------------ Misc bits -- */
  (function misc() {
    var year = $('#year');
    if (year) year.textContent = toBn(new Date().getFullYear());

    var form = $('#newsForm');
    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var btn = $('button', form);
        var input = $('input', form);
        if (!btn) return;
        var original = btn.textContent;
        btn.textContent = 'ধন্যবাদ!';
        btn.disabled = true;
        if (input) input.value = '';
        window.setTimeout(function () {
          btn.textContent = original;
          btn.disabled = false;
        }, 2600);
      });
    }
  })();
})();
