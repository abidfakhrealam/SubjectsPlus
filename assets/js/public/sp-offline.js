/**
 * Guides readable offline (4.8.8), page side. Settings come from data attributes of this script's tag
 * (sp_offline_script() in control/includes/platform.php):
 *   data-sw      the service worker (subjects/sp-sw.js?recent=N), data-scope its scope, data-off="1" when the
 *                feature is switched off (then any earlier service worker is removed with what it stored)
 *   data-text    JSON with the texts
 * On guide pages: a "Save for offline" button in the tools row. On offline.php: the guides on this device.
 * Everywhere: a note while the device is offline.
 */
(function () {
  'use strict';
  var me = document.currentScript || document.querySelector('script[data-sp-offline]');
  if (!me || !('serviceWorker' in navigator) || !window.isSecureContext) return;
  var T = {};
  try { T = JSON.parse(me.getAttribute('data-text') || '{}'); } catch (e) { T = {}; }
  var scope = me.getAttribute('data-scope');

  if (me.getAttribute('data-off') === '1') {
    navigator.serviceWorker.getRegistrations().then(function (regs) {
      regs.forEach(function (r) { if (r.scope === new URL(scope, location.href).href) r.unregister(); });
    });
    if (window.caches) caches.keys().then(function (k) { k.filter(function (n) { return /^sp-/.test(n); }).forEach(function (n) { caches.delete(n); }); });
    return;
  }
  navigator.serviceWorker.register(me.getAttribute('data-sw'), { scope: scope }).catch(function () {});

  function ask(msg) {
    return navigator.serviceWorker.ready.then(function (reg) {
      return new Promise(function (resolve) {
        var ch = new MessageChannel();
        var t = setTimeout(function () { resolve(null); }, 20000);
        ch.port1.onmessage = function (e) { clearTimeout(t); resolve(e.data); };
        (reg.active || navigator.serviceWorker.controller).postMessage(msg, [ch.port2]);
      });
    });
  }
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; }

  // ---- offline note
  var note = el('p', 'sp-offline-note', (T.offline || 'You are offline.') + ' ');
  var noteLink = el('a', null, T.onDevice || 'Guides on this device');
  noteLink.href = new URL('offline.php', new URL(scope, location.href)).href;
  note.appendChild(noteLink);
  note.setAttribute('role', 'status');
  function onlineState() {
    if (navigator.onLine) { if (note.parentNode) note.parentNode.removeChild(note); }
    else if (!note.parentNode) { var m = document.getElementById('main-content') || document.querySelector('main') || document.body; m.insertBefore(note, m.firstChild); }
  }
  window.addEventListener('online', onlineState);
  window.addEventListener('offline', onlineState);
  onlineState();

  // ---- guide pages: Save for offline
  var tabs = document.getElementById('tabs');
  if (tabs && /[?&]subject=/.test(location.search)) {
    var here = location.href.split('#')[0];
    var box = el('div', 'sp-offline-save');
    var btn = el('button', 'sp-button sp-offline-save__btn', T.save || 'Save for offline');
    btn.type = 'button';
    btn.setAttribute('aria-pressed', 'false');
    var st = el('span', 'sp-offline-save__status');
    st.setAttribute('role', 'status');
    box.appendChild(btn); box.appendChild(st);
    var tools = document.querySelector('.sp-guide-tools');
    if (tools) tools.appendChild(box); else tabs.parentNode.insertBefore(box, tabs);
    var saved = false;
    function show(isSaved) {
      saved = isSaved;
      btn.textContent = isSaved ? (T.remove || 'Remove offline copy') : (T.save || 'Save for offline');
      btn.setAttribute('aria-pressed', isSaved ? 'true' : 'false');
    }
    ask({ type: 'list' }).then(function (r) { show(!!(r && r.saved.some(function (x) { return x.url === here; }))); });
    btn.addEventListener('click', function () {
      btn.disabled = true;
      st.textContent = saved ? '' : (T.saving || 'Saving…');
      var assets = [];
      [].forEach.call(document.querySelectorAll('link[rel~="stylesheet"][href], script[src], img[src]'), function (n) { assets.push(n.href || n.src); });
      ask(saved ? { type: 'remove', url: here } : { type: 'save', url: here, title: document.title, assets: assets }).then(function (r) {
        btn.disabled = false;
        if (r && r.ok) { show(!saved); st.textContent = saved ? (T.saved || 'Saved: this guide can be read without a connection on this device.') : (T.removed || 'Removed from this device.'); }
        else st.textContent = T.failed || 'Could not save. Please try again.';
      });
    });
  }

  // ---- offline.php: the guides on this device
  var list = document.getElementById('sp-offline-list');
  if (list) {
    var empty = document.getElementById('sp-offline-empty');
    var render = function () {
      ask({ type: 'list' }).then(function (r) {
        list.textContent = '';
        var items = (r && r.saved) || [];
        var seen = {};
        items.forEach(function (x) { seen[x.url] = 1; });
        var recent = ((r && r.recent) || []).filter(function (u) { return !seen[u]; });
        if (empty) empty.hidden = items.length + recent.length > 0;
        var add = function (url, title, removable) {
          var li = el('li', 'sp-offline-list__item');
          var a = el('a', null, title || url);
          a.href = url;
          li.appendChild(a);
          if (removable) {
            var b = el('button', 'sp-button sp-offline-list__remove', T.removeShort || 'Remove');
            b.type = 'button';
            b.setAttribute('aria-label', (T.removeShort || 'Remove') + ': ' + (title || url));
            b.addEventListener('click', function () { ask({ type: 'remove', url: url }).then(render); });
            li.appendChild(document.createTextNode(' '));
            li.appendChild(b);
          } else {
            li.appendChild(el('span', 'sp-offline-list__recent', ' · ' + (T.recent || 'recently opened')));
          }
          list.appendChild(li);
          return a;
        };
        items.forEach(function (x) { add(x.url, x.title, true); });
        recent.forEach(function (u) {
          var a = add(u, '', false);
          caches.open('sp-recent-v1').then(function (c) { return c.match(u); }).then(function (res) { return res ? res.text() : ''; }).then(function (html) {
            var m = /<title[^>]*>([^<]*)<\/title>/i.exec(html);
            if (m) { var d = document.createElement('textarea'); d.innerHTML = m[1]; a.textContent = d.value.trim() || u; }
          }).catch(function () {});
        });
      });
    };
    render();
  }
})();
