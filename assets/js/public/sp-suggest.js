/* Suggestions as you type (4.8.5), for <input data-sp-suggest="guides|azrecords" data-sp-suggest-url="…/autocomplete_data.php">.
   Replaces the jQuery UI autocomplete on public pages. ARIA combobox with a listbox: arrows move, Enter opens,
   Escape closes; the form still submits normally when no suggestion is chosen. Labels are inserted as text. */
(function () {
  'use strict';
  var n = 0;
  function setup(input) {
    var kind = input.getAttribute('data-sp-suggest');
    var url = input.getAttribute('data-sp-suggest-url');
    if (!kind || !url || input.getAttribute('data-sp-suggest-ready')) { return; }
    input.setAttribute('data-sp-suggest-ready', '1');
    var id = 'sp-suggest-' + (++n);
    var list = document.createElement('ul');
    list.id = id;
    list.className = 'sp-suggest';
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    var wrap = input.parentNode;
    wrap.classList.add('sp-suggest-wrap');
    wrap.appendChild(list);
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', id);
    var items = [], active = -1, timer = null, seq = 0;
    var base = url.replace(/includes\/autocomplete_data\.php.*$/, '');

    function close() { list.hidden = true; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); active = -1; }
    function go(i) {
      var it = items[i];
      if (!it || !it.url) { return; }
      try { window.location.href = new URL(it.url, new URL(base, window.location.href)).href; } catch (e) { window.location.href = it.url; }
    }
    function mark(i) {
      var lis = list.children;
      for (var k = 0; k < lis.length; k++) { lis[k].setAttribute('aria-selected', k === i ? 'true' : 'false'); }
      active = i;
      if (i >= 0 && lis[i]) { input.setAttribute('aria-activedescendant', lis[i].id); lis[i].scrollIntoView({ block: 'nearest' }); } else { input.removeAttribute('aria-activedescendant'); }
    }
    function render(data) {
      list.textContent = '';
      items = (Array.isArray(data) ? data : []).filter(function (x) { return x && x.label && x.url; }).slice(0, 10);
      if (!items.length) { close(); return; }
      items.forEach(function (it, i) {
        var li = document.createElement('li');
        li.id = id + '-' + i;
        li.setAttribute('role', 'option');
        li.setAttribute('aria-selected', 'false');
        var tmp = document.createElement('textarea');
        tmp.innerHTML = String(it.label); // decode &amp; etc. without running markup
        li.textContent = tmp.value;
        li.addEventListener('mousedown', function (e) { e.preventDefault(); go(i); });
        list.appendChild(li);
      });
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      active = -1;
    }
    input.addEventListener('input', function () {
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < 3) { close(); return; }
      timer = setTimeout(function () {
        var mine = ++seq;
        fetch(url + (url.indexOf('?') === -1 ? '?' : '&') + 'collection=' + encodeURIComponent(kind) + '&term=' + encodeURIComponent(q), { credentials: 'same-origin' })
          .then(function (r) { return r.ok ? r.json() : []; })
          .then(function (d) { if (mine === seq) { render(d); } })
          .catch(function () { close(); });
      }, 200);
    });
    input.addEventListener('keydown', function (e) {
      if (list.hidden) { return; }
      if (e.key === 'ArrowDown') { e.preventDefault(); mark(Math.min(items.length - 1, active + 1)); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); mark(Math.max(-1, active - 1)); }
      else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); go(active); }
      else if (e.key === 'Escape') { e.preventDefault(); close(); }
    });
    input.addEventListener('blur', function () { setTimeout(close, 150); });
  }
  function init() { Array.prototype.forEach.call(document.querySelectorAll('input[data-sp-suggest]'), setup); }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
