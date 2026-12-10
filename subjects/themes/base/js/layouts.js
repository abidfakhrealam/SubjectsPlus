/*
 * SubjectsPlus 4.8 — behaviour for theme page structures (see css/layouts.css in the same theme).
 * Everything is progressive: without this file every list, panel and menu item is still reachable.
 *  - guide-type tabs (ARIA tabs: arrows, Home, End), "Expand all" for guide groups, #hash activation
 *  - A–Z guide filter
 *  - mega-menu panels (disclosure buttons; Escape, outside click and focus leaving close them)
 *  - off-canvas drawer for the slim header
 *  - guide pages: table of contents + "On this page" (toc), collapsible boxes (accordion)
 */
(function () {
  'use strict';
  var root = document.documentElement;
  function ready(fn) { if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); } }
  function $all(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
  function txt(key, fallback) { return (window.SP_I18N && window.SP_I18N[key]) || fallback; }

  /* ── guide-type tabs ── */
  function initTabs(box) {
    var tabs = $all('[role="tab"]', box);
    if (!tabs.length) { return; }
    function select(tab, focus) {
      tabs.forEach(function (t) {
        var on = t === tab;
        t.setAttribute('aria-selected', on ? 'true' : 'false');
        t.tabIndex = on ? 0 : -1;
        var p = document.getElementById(t.getAttribute('aria-controls'));
        if (p) { p.classList.toggle('is-active', on); p.hidden = !on; }
      });
      if (focus) { tab.focus(); }
    }
    tabs.forEach(function (t, i) {
      t.addEventListener('click', function () { select(t, false); });
      t.addEventListener('keydown', function (e) {
        var n = null;
        if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { n = tabs[(i + 1) % tabs.length]; }
        else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { n = tabs[(i - 1 + tabs.length) % tabs.length]; }
        else if (e.key === 'Home') { n = tabs[0]; } else if (e.key === 'End') { n = tabs[tabs.length - 1]; }
        if (n) { e.preventDefault(); select(n, true); }
      });
    });
    var current = tabs.filter(function (t) { return t.getAttribute('aria-selected') === 'true'; })[0] || tabs[0];
    select(current, false);
    function fromHash() {
      var id = decodeURIComponent((location.hash || '').slice(1));
      var t = id && tabs.filter(function (x) { return x.getAttribute('aria-controls') === id; })[0];
      if (t) { select(t, false); }
    }
    fromHash();
    window.addEventListener('hashchange', fromHash);
    $all('[data-sp-tab-link]').forEach(function (a) {
      a.addEventListener('click', function (e) {
        var t = document.getElementById(a.getAttribute('data-sp-tab-link'));
        if (t && box.contains(t)) { e.preventDefault(); select(t, false); box.scrollIntoView({ block: 'start' }); t.focus(); }
      });
    });
  }

  /* ── parent guides (4.8.6): the name opens the guide, the "N guides" button shows or hides its child guides ── */
  function setGroup(btn, open) {
    var list = document.getElementById(btn.getAttribute('aria-controls'));
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (list) { list.hidden = !open; }
  }
  function initGroups() {
    $all('[data-sp-group-toggle]').forEach(function (btn) {
      if (btn.getAttribute('data-sp-ready')) { return; }
      btn.setAttribute('data-sp-ready', '1');
      setGroup(btn, false);
      btn.addEventListener('click', function () { setGroup(btn, btn.getAttribute('aria-expanded') !== 'true'); });
    });
  }

  function initExpandAll(btn) {
    var scope = btn.closest('[data-sp-tabs], .sp-az') || document;
    var groups = $all('[data-sp-group-toggle]', scope);
    if (!groups.length) { return; }
    btn.hidden = false;
    var collapsed = txt('expand_all', 'Expand all'), expanded = txt('collapse_all', 'Collapse all');
    btn.addEventListener('click', function () {
      var open = btn.getAttribute('aria-pressed') !== 'true';
      groups.forEach(function (g) { setGroup(g, open); });
      btn.setAttribute('aria-pressed', open ? 'true' : 'false');
      btn.textContent = open ? expanded : collapsed;
    });
  }

  /* ── "Continue where you left off" (4.8.6): the last guides opened, in this browser only ── */
  var RECENT = 'sp-recent-guides';
  function readRecent() { try { var v = JSON.parse(window.localStorage.getItem(RECENT) || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; } }
  function rememberGuide() {
    var h = document.querySelector('h1'), title = h ? h.textContent.replace(/\s+/g, ' ').trim() : '';
    var url = location.pathname + location.search;
    if (!title || title.length > 200) { return; }
    var list = readRecent().filter(function (x) { return x && x.u !== url; });
    list.unshift({ t: title, u: url });
    try { window.localStorage.setItem(RECENT, JSON.stringify(list.slice(0, 5))); } catch (e) { /* storage off: nothing to keep */ }
  }
  function initRecent(box) {
    var list = readRecent().filter(function (x) { return x && typeof x.t === 'string' && typeof x.u === 'string' && x.u.charAt(0) === '/' && x.u.charAt(1) !== '/'; });
    if (!list.length) { return; }
    var ul = box.querySelector('ul');
    list.slice(0, 4).forEach(function (x) {
      var li = document.createElement('li'), a = document.createElement('a');
      a.href = x.u; a.textContent = x.t; li.appendChild(a); ul.appendChild(li);
    });
    box.hidden = false;
    var clear = box.querySelector('[data-sp-recent-clear]');
    if (clear) { clear.addEventListener('click', function () { try { window.localStorage.removeItem(RECENT); } catch (e) { /* ignore */ } box.hidden = true; }); }
  }

  /* ── "Copy link" on guide pages (4.8.6) ── */
  function initCopyLink(btn) {
    var status = btn.parentNode.querySelector('[data-sp-copy-status]');
    btn.addEventListener('click', function () {
      var url = location.href.split('#')[0], done = function () {
        var label = btn.textContent;
        btn.textContent = btn.getAttribute('data-sp-done') || 'Link copied';
        if (status) { status.textContent = btn.textContent; }
        setTimeout(function () { btn.textContent = label; if (status) { status.textContent = ''; } }, 2500);
      };
      if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(url).then(done, function () { fallback(url); done(); }); } else { fallback(url); done(); }
    });
    function fallback(url) {
      var i = document.createElement('textarea');
      i.value = url; i.setAttribute('readonly', ''); i.style.position = 'fixed'; i.style.opacity = '0';
      document.body.appendChild(i); i.select();
      try { document.execCommand('copy'); } catch (e) { /* the browser refused: the address bar still has it */ }
      document.body.removeChild(i);
    }
  }

  /* ── FAQ page (4.8.6): narrow the questions as you type ── */
  function initFaqFilter(box) {
    var input = box.querySelector('input'), status = box.querySelector('[role="status"]');
    var items = $all('.sp-faq'), index = $all('.sp-faq-index li');
    if (!input || !items.length) { return; }
    box.hidden = false;
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase(), shown = 0;
      items.forEach(function (it, i) {
        var hit = !q || it.textContent.toLowerCase().indexOf(q) !== -1;
        it.hidden = !hit; if (index[i]) { index[i].hidden = !hit; }
        if (hit) { shown++; }
      });
      if (status) { status.textContent = q ? shown + ' / ' + items.length : ''; }
    });
  }

  /* ── "Was this helpful?" (4.8.7): send without leaving the page ── */
  function initFeedback(box) {
    var ask = box.querySelector('[data-sp-fb-ask]'), note = box.querySelector('[data-sp-fb-note]'), thanks = box.querySelector('[data-sp-fb-thanks]');
    if (!ask || !window.fetch || !window.FormData) { return; }
    function send(form, extra, done) {
      var data = new FormData(form);
      if (extra) { data.append(extra.name, extra.value); }
      fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function () { done(); }, function () { done(); });
    }
    ask.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var btn = ev.submitter || ask.querySelector('button[value="yes"]');
      send(ask, { name: 'vote', value: btn.value }, function () {
        ask.hidden = true;
        if (btn.value === 'no' && note) { note.hidden = false; var t = note.querySelector('textarea'); if (t) { t.focus(); } } else if (thanks) { thanks.hidden = false; }
      });
    });
    if (note) {
      note.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var t = note.querySelector('textarea');
        var finish = function () { note.hidden = true; if (thanks) { thanks.hidden = false; } };
        if (!t || !t.value.trim()) { finish(); return; }
        send(note, null, finish);
      });
    }
  }

  /* ── staff directory (4.8.7): filter the cards ── */
  function initStaffDir(box) {
    var filters = box.querySelector('[data-sp-staffdir-filters]'), cards = $all('.sp-staffdir__card', box);
    if (!filters || !cards.length) { return; }
    filters.hidden = false;
    var q = filters.querySelector('#sp-staffdir-q'), dept = filters.querySelector('#sp-staffdir-dept'), lib = filters.querySelector('#sp-staffdir-lib');
    var count = filters.querySelector('[data-sp-staffdir-count]'), none = box.querySelector('[data-sp-staffdir-none]');
    function run() {
      var t = (q.value || '').trim().toLowerCase(), d = dept ? dept.value : '', l = lib && lib.checked, shown = 0;
      cards.forEach(function (c) {
        var hit = (!t || c.getAttribute('data-sp-text').indexOf(t) !== -1) && (!d || c.getAttribute('data-sp-dept') === d) && (!l || c.hasAttribute('data-sp-lib'));
        c.hidden = !hit; if (hit) { shown++; }
      });
      if (count) { count.textContent = (t || d || l) ? shown + ' / ' + cards.length : ''; }
      if (none) { none.hidden = shown > 0; }
    }
    [q, dept, lib].forEach(function (el) { if (el) { el.addEventListener(el.tagName === 'INPUT' && el.type === 'search' ? 'input' : 'change', run); } });
  }

  /* ── "Back to top" on long pages (4.8.6) ── */
  function initBackToTop() {
    if (document.documentElement.scrollHeight < window.innerHeight * 3) { return; }
    var a = document.createElement('a');
    a.href = '#'; a.className = 'sp-back-to-top'; a.textContent = txt('back_to_top', 'Back to top');
    a.hidden = true;
    a.addEventListener('click', function (e) {
      e.preventDefault();
      window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
      var target = document.getElementById('main') || document.querySelector('main, h1');
      if (target) { if (!target.hasAttribute('tabindex')) { target.setAttribute('tabindex', '-1'); } target.focus({ preventScroll: true }); }
    });
    document.body.appendChild(a);
    var tick = false;
    window.addEventListener('scroll', function () {
      if (tick) { return; } tick = true;
      window.requestAnimationFrame(function () { a.hidden = window.scrollY < window.innerHeight * 1.5; tick = false; });
    }, { passive: true });
  }

  /* ── A–Z filter ── */
  function initFilter(input) {
    var wrap = input.closest('.sp-az__filter');
    var target = document.querySelector(input.getAttribute('data-sp-filter'));
    if (!target || !wrap) { return; }
    wrap.hidden = false;
    var status = wrap.querySelector('[role="status"]');
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase(), shown = 0;
      $all('.sp-az__group', target).forEach(function (g) {
        var any = false;
        $all(':scope > ul > li', g).forEach(function (li) {
          var hit = !q || li.textContent.toLowerCase().indexOf(q) !== -1;
          li.hidden = !hit; if (hit) { any = true; shown++; }
        });
        g.hidden = !any;
      });
      if (status) { status.textContent = q ? shown + ' ' + txt('matching', 'matching guides') : ''; }
    });
  }

  /* ── mega menus ── */
  function initMega() {
    var buttons = $all('.sp-mega__open');
    function close(b, focus) {
      b.setAttribute('aria-expanded', 'false');
      var p = document.getElementById(b.getAttribute('aria-controls')); if (p) { p.hidden = true; }
      if (focus) { b.focus(); }
    }
    buttons.forEach(function (b) {
      var p = document.getElementById(b.getAttribute('aria-controls'));
      if (!p) { return; }
      b.addEventListener('click', function () {
        var open = b.getAttribute('aria-expanded') !== 'true';
        buttons.forEach(function (o) { if (o !== b) { close(o, false); } });
        b.setAttribute('aria-expanded', open ? 'true' : 'false'); p.hidden = !open;
      });
      b.parentNode.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && b.getAttribute('aria-expanded') === 'true') { e.preventDefault(); close(b, true); }
      });
      b.parentNode.addEventListener('focusout', function (e) {
        if (e.relatedTarget && !b.parentNode.contains(e.relatedTarget)) { close(b, false); }
      });
    });
    document.addEventListener('click', function (e) {
      buttons.forEach(function (b) { if (b.getAttribute('aria-expanded') === 'true' && !b.parentNode.contains(e.target)) { close(b, false); } });
    });
  }

  /* ── off-canvas drawer ── */
  function initDrawer() {
    var btn = document.querySelector('.sp-drawer-toggle'), drawer = document.getElementById('sp-drawer');
    if (!btn || !drawer) { return; }
    var panel = drawer.querySelector('.sp-drawer__panel'), closeBtn = drawer.querySelector('.sp-drawer__close');
    var main = document.querySelector('.wrapper-full'), foot = document.getElementById('footer');
    function set(open) {
      drawer.setAttribute('data-open', open ? 'true' : 'false');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.body.style.overflow = open ? 'hidden' : '';
      [main, foot].forEach(function (el) { if (el) { if (open) { el.setAttribute('inert', ''); } else { el.removeAttribute('inert'); } } });
      if (open) { var f = panel.querySelector('a, input, button:not(.sp-drawer__close)'); (f || closeBtn).focus(); } else { btn.focus(); }
    }
    btn.addEventListener('click', function () { set(btn.getAttribute('aria-expanded') !== 'true'); });
    if (closeBtn) { closeBtn.addEventListener('click', function () { set(false); }); }
    drawer.addEventListener('click', function (e) { if (e.target === drawer) { set(false); } });
    drawer.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { e.preventDefault(); set(false); return; }
      if (e.key !== 'Tab') { return; }
      var f = $all('a[href], button, input, select, textarea', panel).filter(function (el) { return el.offsetParent !== null; });
      if (!f.length) { return; }
      if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
      else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
    });
  }

  /* ── guide pages ── */
  var uid = 0;
  function boxTitle(p) { var t = p.querySelector('.titlebar_text'); return t ? t.textContent.trim() : ''; }

  function initToc() {
    var tc = document.getElementById('tab-container'), body = document.getElementById('tab-body');
    if (!tc || !body) { return; }
    var nav = tc.querySelector('ul.ui-tabs-nav') || tc.querySelector(':scope > ul');
    var wrap = document.createElement('div'); wrap.className = 'sp-onthispage-wrap';
    var aside = document.createElement('nav'); aside.className = 'sp-onthispage'; aside.setAttribute('aria-labelledby', 'sp-otp-h');
    aside.innerHTML = '<h2 id="sp-otp-h"></h2><ul></ul>';
    aside.querySelector('h2').textContent = txt('on_this_page', 'On this page');
    if (nav && body.classList.contains('yes-tabs')) {
      var grid = document.createElement('div'); grid.className = 'sp-toc-layout';
      nav.parentNode.insertBefore(grid, nav); grid.appendChild(nav); grid.appendChild(wrap);
    } else {
      body.parentNode.insertBefore(wrap, body);
    }
    wrap.appendChild(body); wrap.appendChild(aside);
    function build() {
      var list = aside.querySelector('ul'); list.innerHTML = '';
      $all('.sptab', body).filter(function (t) { return t.offsetParent !== null || !body.classList.contains('yes-tabs'); }).forEach(function (tab) {
        $all('.pluslet', tab).forEach(function (p) {
          var title = boxTitle(p); if (!title) { return; }
          if (!p.id) { p.id = 'sp-box-' + (++uid); }
          var li = document.createElement('li'), a = document.createElement('a');
          a.href = '#' + p.id; a.textContent = title; li.appendChild(a); list.appendChild(li);
        });
      });
      aside.hidden = !list.children.length;
    }
    build();
    if (nav) { nav.addEventListener('click', function () { setTimeout(build, 0); }); nav.addEventListener('keyup', function () { setTimeout(build, 0); }); }
  }

  function initAccordion() {
    $all('#tab-body .pluslet').forEach(function (p, i) {
      var t = p.querySelector('.titlebar_text'), b = p.querySelector('.pluslet_body');
      if (!t || !b || t.querySelector('.sp-acc-btn')) { return; }
      if (!b.id) { b.id = 'sp-acc-' + (++uid); }
      var btn = document.createElement('button');
      btn.type = 'button'; btn.className = 'sp-acc-btn'; btn.setAttribute('aria-controls', b.id);
      while (t.firstChild) { btn.appendChild(t.firstChild); }
      t.appendChild(btn);
      var open = i < 2;
      btn.setAttribute('aria-expanded', open ? 'true' : 'false'); b.hidden = !open;
      btn.addEventListener('click', function () {
        var o = btn.getAttribute('aria-expanded') !== 'true';
        btn.setAttribute('aria-expanded', o ? 'true' : 'false'); b.hidden = !o;
      });
    });
  }

  /* 4.8.9: "/" moves to the page's search box (a field marked data-sp-slash), unless the visitor is typing. */
  function initSlash() {
    if (!document.querySelector('[data-sp-slash]')) { return; }
    document.addEventListener('keydown', function (e) {
      if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented) { return; }
      var t = e.target, tag = (t && t.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || (t && t.isContentEditable)) { return; }
      var box = $all('[data-sp-slash]').filter(function (x) { return x.offsetWidth || x.offsetHeight || x.getClientRects().length; })[0];
      if (!box) { return; }
      e.preventDefault();
      box.focus();
      if (box.select) { box.select(); }
    });
  }

  ready(function () {
    initSlash();
    $all('[data-sp-tabs]').forEach(initTabs);
    initGroups();
    $all('[data-sp-expand-all]').forEach(initExpandAll);
    $all('[data-sp-recent]').forEach(initRecent);
    if (document.body.classList.contains('sp-page-guide')) { rememberGuide(); }
    $all('[data-sp-copy-link]').forEach(initCopyLink);
    $all('[data-sp-faq-filter]').forEach(initFaqFilter);
    $all('[data-sp-feedback]').forEach(initFeedback);
    $all('[data-sp-staffdir]').forEach(initStaffDir);
    initBackToTop();
    $all('[data-sp-filter]').forEach(initFilter);
    initMega();
    initDrawer();
    if (document.body.classList.contains('sp-page-guide')) {
      var g = root.getAttribute('data-sp-layout-guide');
      // wait for the whole page (boxes that load content, the tabs of sp-guide-tabs.js)
      var go = function () { if (g === 'toc') { initToc(); } else if (g === 'accordion') { initAccordion(); } };
      if (document.readyState === 'complete') { go(); } else { window.addEventListener('load', go); }
    }
  });
})();
