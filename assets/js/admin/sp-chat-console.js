/**
 * Chat console (4.8.8), control/chat/index.php. Polls api.php every 4 seconds (every 15 when the tab is hidden): the
 * queue, the open conversation and the person's availability, which is also the heartbeat that keeps them
 * "available" for visitors. New chats and messages: the tab title shows a count, an optional desktop notification
 * and a short tone. Messages are shown as text only (links made clickable when they start with http(s)://).
 * The CSRF header of POSTs is added by sp-csrf.js.
 */
(function () {
  'use strict';
  var root = document.getElementById('sp-chat-console');
  if (!root || !window.fetch) return;
  var api = root.getAttribute('data-api');
  var $ = function (id) { return document.getElementById(id); };
  var queueEl = $('sp-chat-queue'), emptyEl = $('sp-chat-empty'), logEl = $('sp-chat-log'), whoEl = $('sp-chat-who');
  var form = $('sp-chat-reply'), text = $('sp-chat-text'), avail = $('sp-chat-available'), presence = $('sp-chat-presence');
  var notifyBtn = $('sp-chat-notify'), heading = $('h-chat-room');
  var current = 0, lastId = 0, seen = {}, firstLoad = true, title = document.title, timer = null, unread = 0, currentStatus = '';

  function post(action, data) {
    var body = new URLSearchParams();
    body.append('action', action);
    Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
    return fetch(api, { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return {}; }); });
  }
  function get(params) {
    return fetch(api + '?' + new URLSearchParams(params).toString(), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); });
  }

  // text only; http(s) links clickable
  function fill(el, s) {
    var parts = String(s).split(/(https?:\/\/[^\s<>"']+)/g);
    parts.forEach(function (p, i) {
      if (i % 2) {
        var a = document.createElement('a');
        a.href = p; a.textContent = p; a.target = '_blank'; a.rel = 'noopener noreferrer';
        el.appendChild(a);
      } else {
        p.split('\n').forEach(function (line, j) {
          if (j) el.appendChild(document.createElement('br'));
          el.appendChild(document.createTextNode(line));
        });
      }
    });
  }
  function addMessage(m) {
    var li = document.createElement('li');
    li.className = 'sp-chat-msg sp-chat-msg--' + (m.from === 'staff' || m.from === 'visitor' ? m.from : 'system');
    var meta = document.createElement('span');
    meta.className = 'sp-chat-msg__meta';
    meta.textContent = (m.from === 'staff' ? (m.name || 'Librarian') : (m.from === 'visitor' ? 'Visitor' : '')) + ' ' + m.at;
    var body = document.createElement('span');
    body.className = 'sp-chat-msg__body';
    fill(body, m.body);
    li.appendChild(meta); li.appendChild(body);
    logEl.appendChild(li);
    li.scrollIntoView({ block: 'nearest' });
  }

  function beep() {
    try {
      var C = window.AudioContext || window.webkitAudioContext; if (!C) return;
      var c = new C(), o = c.createOscillator(), g = c.createGain();
      o.frequency.value = 880; g.gain.value = 0.05; o.connect(g); g.connect(c.destination);
      o.start(); o.stop(c.currentTime + 0.15);
    } catch (e) { /* no sound */ }
  }
  function notify(msg) {
    unread++;
    document.title = '(' + unread + ') ' + title;
    beep();
    if (window.Notification && Notification.permission === 'granted' && document.hidden) {
      try { new Notification('Chat', { body: msg }); } catch (e) { /* not allowed here */ }
    }
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { unread = 0; document.title = title; } });
  if (window.Notification && Notification.permission === 'default') {
    notifyBtn.hidden = false;
    notifyBtn.addEventListener('click', function () { Notification.requestPermission().then(function () { notifyBtn.hidden = true; }); });
  }

  function renderQueue(q) {
    queueEl.textContent = '';
    emptyEl.hidden = q.length > 0;
    q.forEach(function (c) {
      var li = document.createElement('li');
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'sp-chat-queue__item sp-chat-queue__item--' + c.status + (c.id === current ? ' is-current' : '');
      b.setAttribute('aria-pressed', c.id === current ? 'true' : 'false');
      var name = document.createElement('strong');
      name.textContent = (c.name || 'Visitor') + ' · ' + c.started;
      var st = document.createElement('span');
      st.className = 'sp-chat-queue__status';
      st.textContent = c.status === 'waiting' ? 'Waiting for an answer' : (c.status === 'closed' ? 'Ended' : ('With ' + (c.staff || 'a librarian'))) + (c.status !== 'closed' && !c.here ? ' · visitor away' : '');
      var pv = document.createElement('span');
      pv.className = 'sp-chat-queue__preview';
      pv.textContent = c.preview;
      b.appendChild(name); b.appendChild(st); b.appendChild(pv);
      b.addEventListener('click', function () { open(c); });
      li.appendChild(b);
      queueEl.appendChild(li);
      if (!firstLoad && c.status !== 'closed' && (!seen[c.id] || seen[c.id] < c.last) && c.id !== current) {
        notify(seen[c.id] ? 'New message from ' + (c.name || 'a visitor') : 'New chat: ' + c.preview);
      }
      seen[c.id] = c.last;
    });
    firstLoad = false;
  }

  function open(c) {
    current = c.id; lastId = 0; currentStatus = c.status;
    logEl.textContent = '';
    heading.textContent = (c.name || 'Visitor') + ' · ' + c.started;
    whoEl.textContent = [c.email, c.page ? 'from ' + c.page : ''].filter(Boolean).join(' · ');
    form.hidden = c.status === 'closed';
    loadMessages().then(function () { if (!form.hidden) text.focus(); });
    tick(true);
  }
  function loadMessages() {
    if (!current) return Promise.resolve();
    var id = current;
    return get({ action: 'messages', session: id, after: lastId }).then(function (j) {
      if (id !== current) return;
      (j.messages || []).forEach(function (m) { if (m.id <= lastId) return; addMessage(m); lastId = m.id; });
      currentStatus = j.status;
      form.hidden = j.status === 'closed';
    }).catch(function () {});
  }

  function tick(once) {
    get({ action: 'state' }).then(function (j) {
      avail.checked = !!j.available;
      presence.textContent = (j.agents === 1 ? '1 person available' : j.agents + ' people available') + (j.open ? '' : ' · the library is closed now');
      renderQueue(j.queue || []);
    }).catch(function () { presence.textContent = 'Not connected; retrying…'; });
    loadMessages();
    if (once) return;
    clearTimeout(timer);
    timer = setTimeout(tick, document.hidden ? 15000 : 4000);
  }

  avail.addEventListener('change', function () { post('available', { on: avail.checked ? 1 : 0 }).then(function () { tick(true); }); });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var v = text.value.trim();
    if (!v || !current) return;
    text.value = '';
    post('reply', { session: current, body: v }).then(function (j) {
      if (j.result !== 'ok') { text.value = v; whoEl.textContent = j.result === 'closed' ? 'This chat has ended.' : 'Not sent; try again.'; }
      loadMessages();
    });
  });
  text.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); }
  });
  $('sp-chat-end').addEventListener('click', function () {
    if (!current || !window.confirm('End this chat?')) return;
    post('close', { session: current }).then(function () { loadMessages(); tick(true); });
  });
  tick();
})();
