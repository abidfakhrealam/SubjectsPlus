/**
 * Citation helper (4.8.8): "Copy" buttons for each reference (shown only when JavaScript runs). Copies the text
 * with its italics (HTML) where the browser allows, plain text otherwise.
 */
(function () {
  'use strict';
  var status = document.querySelector('.sp-cite__status');
  function say(msg) { if (status) { status.textContent = ''; setTimeout(function () { status.textContent = msg; }, 50); } }
  function fallback(el) {
    var r = document.createRange(); r.selectNodeContents(el);
    var s = window.getSelection(); s.removeAllRanges(); s.addRange(r);
    var ok = false; try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    s.removeAllRanges();
    return ok;
  }
  [].forEach.call(document.querySelectorAll('.sp-cite__copy'), function (b) {
    b.hidden = false;
    b.addEventListener('click', function () {
      var el = document.getElementById(b.getAttribute('data-copy'));
      if (!el) return;
      var done = function () { say(status ? status.getAttribute('data-copied') : 'Copied.'); b.classList.add('is-copied'); setTimeout(function () { b.classList.remove('is-copied'); }, 1500); };
      if (navigator.clipboard && window.ClipboardItem) {
        var item = new ClipboardItem({ 'text/html': new Blob([el.innerHTML], { type: 'text/html' }), 'text/plain': new Blob([el.textContent], { type: 'text/plain' }) });
        navigator.clipboard.write([item]).then(done, function () { if (fallback(el)) done(); });
      } else if (navigator.clipboard) {
        navigator.clipboard.writeText(el.textContent).then(done, function () { if (fallback(el)) done(); });
      } else if (fallback(el)) done();
    });
  });
})();
