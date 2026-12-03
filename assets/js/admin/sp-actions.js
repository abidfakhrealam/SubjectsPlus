/*
 * Staff pages: behaviour that used to sit in inline event handlers (onclick=, onsubmit=), which the
 * strict Content-Security-Policy blocks. Loaded on every staff page by control/includes/header.php.
 *
 *   data-sp-confirm="Question?"   on a link/button: asks before the click acts;
 *                                  on a form: asks before it is submitted
 *   data-sp-call="functionName"   click calls window.functionName(element)
 *   data-sp-navigate               on a <select>: choosing an option opens its value (a URL on this site)
 */
(function () {
  'use strict';
  function closest(target, sel) {
    return target && target.closest ? target.closest(sel) : null;
  }
  document.addEventListener('click', function (e) {
    var el = closest(e.target, '[data-sp-confirm]');
    if (el && el.tagName !== 'FORM' && !window.confirm(el.getAttribute('data-sp-confirm'))) {
      e.preventDefault();
      e.stopImmediatePropagation();
      return;
    }
    var c = closest(e.target, '[data-sp-call]');
    if (c) {
      var fn = window[c.getAttribute('data-sp-call')];
      if (typeof fn === 'function') {
        fn.call(c, c);
      }
    }
  }, true);
  document.addEventListener('change', function (e) {
    var s = e.target;
    if (s && s.matches && s.matches('select[data-sp-navigate]') && s.value) {
      try {
        var u = new URL(s.value, document.baseURI);
        if (u.origin === window.location.origin) {
          window.location.href = u.href;
        }
      } catch (err) { /* not a URL */ }
    }
  });
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f && f.matches && f.matches('form[data-sp-confirm]') && !window.confirm(f.getAttribute('data-sp-confirm'))) {
      e.preventDefault();
      e.stopImmediatePropagation();
    }
  }, true);
})();
