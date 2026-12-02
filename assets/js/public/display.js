/*
 * SubjectsPlus public display helpers (external file, no inline script needed):
 *  - applies the visitor's display choice (standard / dark / high contrast) before the page paints,
 *    remembered in this browser only (localStorage), and wires up the selector;
 *  - collapsible main navigation on small screens (disclosure button with aria-expanded);
 *  - print buttons on guide pages.
 */
(function () {
  var root = document.documentElement;
  var KEY = 'sp-display';
  function stored() { try { return localStorage.getItem(KEY) || ''; } catch (ignore) { return ''; } }
  function apply(v) {
    if (v === 'dark' || v === 'contrast') { root.setAttribute('data-sp-display', v); } else { root.removeAttribute('data-sp-display'); }
  }
  apply(stored());
  root.classList.add('sp-js');

  function ready(fn) { if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); } }
  ready(function () {
    var sel = document.querySelector('[data-sp-display-select]');
    if (sel) {
      sel.value = stored();
      sel.addEventListener('change', function () {
        try { if (sel.value) { localStorage.setItem(KEY, sel.value); } else { localStorage.removeItem(KEY); } } catch (ignore) { /* private mode */ }
        apply(sel.value);
      });
    }
    var btn = document.querySelector('.sp-nav-toggle');
    var list = document.getElementById('sp-nav-list');
    if (btn && list) {
      btn.hidden = false;
      var mq = window.matchMedia('(max-width: 47.99em)');
      var sync = function () {
        if (mq.matches) { list.setAttribute('data-collapsed', btn.getAttribute('aria-expanded') === 'true' ? 'false' : 'true'); }
        else { list.removeAttribute('data-collapsed'); }
      };
      btn.addEventListener('click', function () {
        btn.setAttribute('aria-expanded', btn.getAttribute('aria-expanded') === 'true' ? 'false' : 'true');
        sync();
      });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && btn.getAttribute('aria-expanded') === 'true' && mq.matches) {
          btn.setAttribute('aria-expanded', 'false'); sync(); btn.focus();
        }
      });
      if (mq.addEventListener) { mq.addEventListener('change', sync); }
      sync();
    }
    document.querySelectorAll('[data-sp-print]').forEach(function (b) {
      b.addEventListener('click', function (e) { e.preventDefault(); window.print(); });
    });
  });
})();
