/* Guide print helpers (moved out of the footer's inline script so pages work under a strict CSP).
 * "Print current tab" prints what is visible; "Print all tabs" shows every tab while printing. */
(function () {
  function ready(fn) { if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); } }
  function printAll() {
    var body = document.getElementById('tab-body');
    if (!body) { window.print(); return; }
    var hidden = [];
    Array.prototype.forEach.call(body.children, function (el) {
      if (el.offsetParent === null) { hidden.push(el); el.style.display = 'block'; }
    });
    window.print();
    hidden.forEach(function (el) { el.style.display = ''; });
  }
  window.printView = printAll; // used by older custom templates
  ready(function () {
    var tc = document.getElementById('tab-container');
    if (tc) { tc.style.visibility = 'visible'; } // was the FOUC fix in the inline script
    document.querySelectorAll('.print-img-no-tabs').forEach(function (el) {
      el.addEventListener('click', function (e) { e.preventDefault(); window.print(); });
    });
    document.querySelectorAll('.print-img-tabs').forEach(function (el) {
      el.addEventListener('click', function (e) {
        e.preventDefault();
        if (window.confirm(el.getAttribute('data-sp-print-all-question') || 'Print all tabs? Choose Cancel to print only this tab.')) { printAll(); } else { window.print(); }
      });
    });
    document.querySelectorAll('.uml-quick-links').forEach(function (el) { el.remove(); });
  });
})();
