/**
 * Guides readable offline (4.8.8): the service worker of the public pages (scope: the subjects/ folder).
 *
 * - Pages: network first. When the network fails (offline, or no answer in 6 seconds), a copy saved on this
 *   device is shown: guides saved with "Save for offline", the last guides opened (?recent=N, default 10), or
 *   the offline page (offline.php), which lists the saved guides.
 * - Styles, scripts, fonts and images of this site: the copy on this device, refreshed in the background.
 * - Nothing else is stored: no forms, searches, chat, staff pages or other sites.
 * Registered by assets/js/public/sp-offline.js when Admin → Study tools → offline guides is on; switching it off
 * unregisters it and deletes what it stored.
 */
'use strict';
var VERSION = 'v1';
var SHELL = 'sp-shell-' + VERSION, SAVED = 'sp-saved-' + VERSION, RECENT = 'sp-recent-' + VERSION, ASSETS = 'sp-assets-' + VERSION;
var params = new URL(self.location.href).searchParams;
var RECENT_MAX = Math.max(0, Math.min(50, parseInt(params.get('recent') || '10', 10) || 0));
var SCOPE = self.registration.scope;
var OFFLINE = new URL('offline.php', SCOPE).href;
var INDEX = new URL('sp-saved-index.json', SCOPE).href;

function isGuide(url) { return url.origin === self.location.origin && /\/guide\.php$/.test(url.pathname) && url.searchParams.has('subject'); }
function isAsset(url) {
  return url.origin === self.location.origin && !url.search.match(/[?&](format|action)=/) &&
    /\.(css|js|woff2?|ttf|png|jpe?g|gif|svg|webp|ico)$/i.test(url.pathname) && !/\/sp-sw\.js$/.test(url.pathname);
}
function key(url) { var u = new URL(url); u.hash = ''; return u.href; }

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(SHELL).then(function (c) { return c.add(new Request(OFFLINE, { cache: 'reload' })); }).catch(function () {}).then(function () { return self.skipWaiting(); }));
});
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return /^sp-/.test(k) && [SHELL, SAVED, RECENT, ASSETS].indexOf(k) < 0; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

function timeout(ms, p) {
  return new Promise(function (resolve, reject) {
    var t = setTimeout(function () { reject(new Error('timeout')); }, ms);
    p.then(function (r) { clearTimeout(t); resolve(r); }, function (err) { clearTimeout(t); reject(err); });
  });
}

function trim(cacheName, max) {
  return caches.open(cacheName).then(function (c) {
    return c.keys().then(function (keys) { return Promise.all(keys.slice(0, Math.max(0, keys.length - max)).map(function (k) { return c.delete(k); })); });
  });
}

function fromDevice(req) {
  var k = key(req.url);
  return caches.open(SAVED).then(function (c) { return c.match(k); }).then(function (r) {
    return r || caches.open(RECENT).then(function (c) { return c.match(k); });
  }).then(function (r) {
    return r || caches.open(SHELL).then(function (c) { return c.match(OFFLINE); });
  });
}

self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET') return;
  var url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  if (req.mode === 'navigate') {
    if (!url.href.startsWith(SCOPE)) return;
    e.respondWith(timeout(6000, fetch(req)).then(function (res) {
      if (res.ok && res.type === 'basic' && isGuide(url)) {
        var copy = res.clone(), copy2 = res.clone(), k = key(req.url);
        e.waitUntil(caches.open(SAVED).then(function (c) {
          return c.match(k).then(function (had) { return had ? c.put(k, copy2) : null; });
        }).then(function () {
          if (!RECENT_MAX) return null;
          return caches.open(RECENT).then(function (c) { return c.delete(k).then(function () { return c.put(k, copy); }); }).then(function () { return trim(RECENT, RECENT_MAX); });
        }).catch(function () {}));
      }
      return res;
    }).catch(function () { return fromDevice(req); }));
    return;
  }

  if (isAsset(url)) {
    e.respondWith(caches.open(ASSETS).then(function (c) {
      return c.match(req).then(function (hit) {
        var net = fetch(req).then(function (res) { if (res.ok && res.type === 'basic') { c.put(req, res.clone()); } return res; });
        if (hit) { e.waitUntil(net.catch(function () {}).then(function () { return trim(ASSETS, 300); })); return hit; }
        return net;
      });
    }));
  }
});

// ---- messages from the pages: save, remove, list
function readIndex() {
  return caches.open(SAVED).then(function (c) { return c.match(INDEX); }).then(function (r) { return r ? r.json() : []; }).catch(function () { return []; });
}
function writeIndex(list) {
  return caches.open(SAVED).then(function (c) { return c.put(INDEX, new Response(JSON.stringify(list), { headers: { 'Content-Type': 'application/json' } })); });
}

self.addEventListener('message', function (e) {
  var d = e.data || {}, port = e.ports && e.ports[0];
  var reply = function (v) { if (port) port.postMessage(v); };
  if (d.type === 'save' && typeof d.url === 'string') {
    var u = new URL(d.url, SCOPE);
    if (!isGuide(u)) { reply({ ok: false }); return; }
    var k = key(u.href);
    var assets = (Array.isArray(d.assets) ? d.assets : []).map(function (a) { try { return new URL(a, u.href); } catch (err) { return null; } })
      .filter(function (a) { return a && isAsset(a); }).slice(0, 80);
    e.waitUntil(fetch(k, { credentials: 'same-origin' }).then(function (res) {
      if (!res.ok) throw new Error('status ' + res.status);
      return caches.open(SAVED).then(function (c) { return c.put(k, res); });
    }).then(function () {
      return caches.open(ASSETS).then(function (c) { return Promise.all(assets.map(function (a) { return c.add(a.href).catch(function () {}); })); });
    }).then(readIndex).then(function (list) {
      list = list.filter(function (x) { return x.url !== k; });
      list.unshift({ url: k, title: String(d.title || '').slice(0, 200), saved: new Date().toISOString() });
      return writeIndex(list.slice(0, 100));
    }).then(function () { reply({ ok: true }); }, function () { reply({ ok: false }); }));
  } else if (d.type === 'remove' && typeof d.url === 'string') {
    var rk = key(new URL(d.url, SCOPE).href);
    e.waitUntil(caches.open(SAVED).then(function (c) { return c.delete(rk); }).then(readIndex).then(function (list) {
      return writeIndex(list.filter(function (x) { return x.url !== rk; }));
    }).then(function () { reply({ ok: true }); }, function () { reply({ ok: false }); }));
  } else if (d.type === 'list') {
    e.waitUntil(readIndex().then(function (saved) {
      return caches.open(RECENT).then(function (c) { return c.keys(); }).then(function (keys) {
        reply({ saved: saved, recent: keys.map(function (r) { return r.url; }).reverse() });
      });
    }));
  } else if (d.type === 'clear') {
    e.waitUntil(caches.keys().then(function (keys) { return Promise.all(keys.filter(function (k) { return /^sp-/.test(k); }).map(function (k) { return caches.delete(k); })); })
      .then(function () { reply({ ok: true }); }));
  }
});
