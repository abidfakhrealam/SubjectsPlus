/* Guide page tabs (4.8.8): plain, accessible ARIA tabs instead of jQuery UI tabs, and "On this tab", a table of
   contents with reading progress for long tabs.

   Tabs follow the WAI-ARIA tabs pattern: role tablist/tab/tabpanel, aria-selected, one tab in the Tab order, arrow
   keys (Left/Right, or Up/Down for side tabs), Home and End. A tab with an external address opens it instead.
   The address keeps #tab-N so a tab can be linked and the Back button works.

   Older guide scripts call $('#tabs').tabs('select', n), read $('#tabs').data('ui-tabs') and look for
   .ui-tabs-active / .ui-tabs-anchor: a small compatibility layer keeps them working, so jQuery UI's tabs widget is
   not needed on public guide pages any more. */
(function () {
  'use strict';
  var root, list, tabs = [], panels = [], current = -1, vertical = false, listeners = [];

  function txt(key, fallback) {
    var el = document.getElementById('sp-i18n');
    try { var map = el ? JSON.parse(el.textContent) : {}; return map[key] || fallback; } catch (e) { return fallback; }
  }
  function indexOf(ref) {
    if (typeof ref === 'number') { return ref; }
    ref = String(ref).replace(/^#/, '');
    if (/^\d+$/.test(ref)) { return parseInt(ref, 10); }
    var m = ref.match(/^tabs?-(\d+)$/);
    if (m) { return parseInt(m[1], 10); }
    for (var i = 0; i < tabs.length; i++) { if (tabs[i].li.id === ref) { return i; } }
    return -1;
  }
  function visible(i) { return tabs[i] && tabs[i].li.offsetParent !== null && !tabs[i].li.classList.contains('hidden_tab'); }

  function select(ref, opts) {
    var i = indexOf(ref);
    if (i < 0 || i >= tabs.length || !panels[i]) { return; }
    opts = opts || {};
    var ext = tabs[i].li.getAttribute('data-external-link');
    if (ext && !opts.initial) { window.open(ext, '_blank', 'noopener'); return; }
    if (i === current) { return; }
    tabs.forEach(function (t, k) {
      var on = k === i;
      t.a.setAttribute('aria-selected', on ? 'true' : 'false');
      t.a.tabIndex = on ? 0 : -1;
      t.li.classList.toggle('ui-tabs-active', on);
      t.li.classList.toggle('ui-state-active', on);
      t.li.classList.toggle('sp-tab--active', on);
      if (panels[k]) { panels[k].hidden = !on; }
    });
    var previous = current;
    current = i;
    if (opts.focus) { tabs[i].a.focus(); }
    if (!opts.initial && window.history && history.replaceState) {
      history.replaceState(null, '', location.pathname + location.search + '#tab-' + i);
    }
    buildToc(panels[i]);
    var ui = { newTab: tabs[i].li, newPanel: panels[i], oldTab: previous >= 0 ? tabs[previous].li : null, oldPanel: previous >= 0 ? panels[previous] : null };
    listeners.forEach(function (fn) { try { fn({ type: 'tabsactivate' }, ui); } catch (e) { /* a listener's error must not stop the tabs */ } });
    if (window.jQuery) { window.jQuery(root).trigger('tabsactivate', [ui]); }
    root.dispatchEvent(new CustomEvent('sp:tabchange', { detail: { index: i } }));
  }

  function onKey(ev) {
    var keys = vertical ? { prev: 'ArrowUp', next: 'ArrowDown' } : { prev: 'ArrowLeft', next: 'ArrowRight' };
    var i = current, n = tabs.length, step = 0;
    if (ev.key === keys.prev) { step = -1; } else if (ev.key === keys.next) { step = 1; } else if (ev.key === 'Home') { i = -1; step = 1; } else if (ev.key === 'End') { i = n; step = -1; } else { return; }
    ev.preventDefault();
    for (var k = 0; k < n; k++) {
      i = (i + step + n) % n;
      if (visible(i) && !tabs[i].li.getAttribute('data-external-link')) { select(i, { focus: true }); return; }
    }
  }

  /* ── "On this tab": the boxes of a long tab, with reading progress ── */
  var toc, tocObserver, bar;
  function buildToc(panel) {
    if (toc) { toc.remove(); toc = null; }
    if (tocObserver) { tocObserver.disconnect(); tocObserver = null; }
    if (!panel) { return; }
    var heads = Array.prototype.filter.call(panel.querySelectorAll('.pluslet .titlebar_text'), function (h) {
      return h.textContent.trim() !== '' && h.offsetParent !== null;
    });
    if (heads.length < 4) { return; } // short tabs need no contents list
    var layout = document.querySelector('[data-sp-layout-guide]');
    if (layout && layout.getAttribute('data-sp-layout-guide') === 'toc') { return; } // that layout has "On this page" beside the content
    toc = document.createElement('nav');
    toc.className = 'sp-guide-toc';
    toc.setAttribute('aria-label', txt('on_this_tab', 'On this tab'));
    var h = document.createElement('p');
    h.className = 'sp-guide-toc__title';
    h.textContent = txt('on_this_tab', 'On this tab');
    var ol = document.createElement('ol');
    var links = [];
    heads.forEach(function (head, k) {
      var box = head.closest('.pluslet') || head;
      if (!box.id) { box.id = 'sp-box-' + k + '-' + Math.random().toString(36).slice(2, 7); }
      var li = document.createElement('li'), a = document.createElement('a');
      a.href = '#' + box.id;
      a.textContent = head.textContent.replace(/\s+/g, ' ').trim();
      a.addEventListener('click', function (e) {
        e.preventDefault();
        box.scrollIntoView({ behavior: reduced() ? 'auto' : 'smooth', block: 'start' });
        if (!box.hasAttribute('tabindex')) { box.setAttribute('tabindex', '-1'); }
        box.focus({ preventScroll: true });
      });
      li.appendChild(a); ol.appendChild(li); links.push({ a: a, box: box });
    });
    toc.appendChild(h); toc.appendChild(ol);
    panel.insertBefore(toc, panel.firstChild);
    if ('IntersectionObserver' in window) {
      tocObserver = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          links.forEach(function (l) { if (l.box === en.target && en.isIntersecting) { links.forEach(function (o) { o.a.removeAttribute('aria-current'); }); l.a.setAttribute('aria-current', 'true'); } });
        });
      }, { rootMargin: '0px 0px -70% 0px' });
      links.forEach(function (l) { tocObserver.observe(l.box); });
    }
    progress();
  }
  function reduced() { return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches; }
  function progress() {
    var panel = panels[current];
    if (!bar || !panel) { return; }
    var r = panel.getBoundingClientRect(), total = r.height - window.innerHeight * 0.6;
    var done = total > 0 ? Math.min(1, Math.max(0, -r.top / total)) : 1;
    bar.style.transform = 'scaleX(' + (r.height > window.innerHeight * 1.5 ? done : 0) + ')'; // long tabs only
  }

  function init() {
    root = document.getElementById('tabs');
    var container = document.getElementById('tab-container');
    if (!root || !container || root.getAttribute('data-sp-tabs-ready')) { return; }
    var body = document.getElementById('tab-body');
    panels = body ? Array.prototype.slice.call(body.querySelectorAll(':scope > .sptab')) : [];
    list = container.querySelector('ul');
    if (!list || panels.length < 2) { // one tab: no tab list, but still the contents of a long page
      root.classList.remove('hide-tabs-fouc'); container.style.visibility = 'visible';
      if (panels[0]) { current = 0; addBar(); buildToc(panels[0]); }
      return;
    }
    root.setAttribute('data-sp-tabs-ready', '1');
    vertical = root.classList.contains('sp-side-tabs');
    root.classList.add('ui-tabs', 'sp-tabs');
    list.classList.add('ui-tabs-nav', 'sp-tabs__list');
    list.setAttribute('role', 'tablist');
    if (vertical) { list.setAttribute('aria-orientation', 'vertical'); list.setAttribute('aria-labelledby', 'sp-side-tabs-heading'); } else { list.setAttribute('aria-label', txt('guide_sections', 'Sections of this guide')); }
    Array.prototype.forEach.call(list.querySelectorAll(':scope > li'), function (li) {
      var a = li.querySelector('a[href^="#tabs-"]');
      if (!a) { return; }
      var i = parseInt(a.getAttribute('href').slice(6), 10);
      li.setAttribute('role', 'presentation');
      a.setAttribute('role', 'tab');
      a.id = a.id || 'sp-tab-' + i;
      a.classList.add('ui-tabs-anchor');
      a.setAttribute('aria-controls', 'tabs-' + i);
      if (li.getAttribute('data-external-link')) { a.setAttribute('aria-describedby', 'sp-tab-ext'); }
      tabs[i] = { li: li, a: a };
      a.addEventListener('click', function (e) { e.preventDefault(); select(i, { focus: true }); });
    });
    if (!document.getElementById('sp-tab-ext')) {
      var ext = document.createElement('span');
      ext.id = 'sp-tab-ext'; ext.hidden = true; ext.textContent = txt('opens_new_window', 'opens in a new window');
      root.appendChild(ext);
    }
    tabs = tabs.filter(Boolean);
    panels.forEach(function (p, k) {
      p.setAttribute('role', 'tabpanel');
      p.classList.add('ui-tabs-panel');
      p.tabIndex = 0;
      if (tabs[k]) { p.setAttribute('aria-labelledby', tabs[k].a.id); }
      p.hidden = true;
    });
    list.addEventListener('keydown', onKey);
    root.classList.remove('hide-tabs-fouc');
    container.style.visibility = 'visible';
    addBar();
    var m = location.hash.match(/^#tab-(\d+)/), start = m ? parseInt(m[1], 10) : 0;
    select(start < tabs.length ? start : 0, { initial: true });
    window.addEventListener('hashchange', function () {
      var h = location.hash.match(/^#tab-(\d+)/);
      if (h) { select(parseInt(h[1], 10)); }
    });
    if (window.jQuery) { shim(window.jQuery); }
  }
  function addBar() {
    if (bar) { return; }
    bar = document.createElement('div');
    bar.className = 'sp-read-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);
    var tick = false;
    window.addEventListener('scroll', function () {
      if (tick) { return; } tick = true;
      window.requestAnimationFrame(function () { progress(); tick = false; });
    }, { passive: true });
  }

  /* older scripts: $('#tabs').tabs('select', n), .tabs('option', 'active'), .tabs({activate: fn}), .data('ui-tabs') */
  function shim($) {
    var original = $.fn.tabs;
    $(root).data('ui-tabs', { sp: true });
    $.fn.tabs = function (cmd, a, b) {
      if (this.length !== 1 || this[0] !== root) { return original ? original.apply(this, arguments) : this; }
      if (cmd === 'select') { select(a); return this; }
      if (cmd === 'option' && a === 'active') { if (b === undefined) { return current; } select(b); return this; }
      if (cmd && typeof cmd === 'object' && typeof cmd.activate === 'function') { listeners.push(cmd.activate); if (cmd.active !== undefined) { select(cmd.active); } }
      return this;
    };
  }

  window.SpGuideTabs = { init: init, select: select, current: function () { return current; } };
  // loaded at the end of the guide page: the tabs are already there, so set them up before jQuery's ready handlers run
  if (document.getElementById('tab-body') || document.readyState !== 'loading') { init(); } else { document.addEventListener('DOMContentLoaded', init); }
}());
