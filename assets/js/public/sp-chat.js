/**
 * "Ask a librarian" chat button and panel (4.8.8). Settings and texts come from <script type="application/json"
 * id="sp-chat-config"> (control/includes/platform.php, sp_chat_widget()).
 *
 * builtin: asks subjects/chat.php whether someone is available; the visitor starts a chat with a question, then the
 *          page polls for answers (every 3 s while the panel is open, 10 s otherwise). The chat's key (token) is kept
 *          in sessionStorage, so the chat goes on across pages of this tab and ends with the tab.
 * libchat: Springshare's LibChat widget is loaded into the panel the first time it opens.
 * links:   only the WhatsApp / Teams links (also shown under the other modes when set).
 * Messages are added as text, never as HTML. No jQuery.
 */
(function () {
  'use strict';
  var cfgEl = document.getElementById('sp-chat-config');
  var host = document.getElementById('sp-chat');
  if (!cfgEl || !host || !window.fetch) return;
  var cfg;
  try { cfg = JSON.parse(cfgEl.textContent); } catch (e) { return; }
  var T = cfg.text || {};
  var KEY = 'sp-chat-session';
  var state = load();
  var panelOpen = false, timer = null, lastId = state ? state.after || 0 : 0, unread = 0, libLoaded = false, polling = false;

  function load() { try { var s = JSON.parse(sessionStorage.getItem(KEY) || 'null'); return s && s.id && s.token ? s : null; } catch (e) { return null; } }
  function save() { try { if (state) sessionStorage.setItem(KEY, JSON.stringify(state)); else sessionStorage.removeItem(KEY); } catch (e) { /* private mode */ } }
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; }

  // ---- markup
  var launch = el('button', 'sp-chat-launch');
  launch.type = 'button';
  launch.setAttribute('aria-expanded', 'false');
  launch.setAttribute('aria-controls', 'sp-chat-panel');
  var dot = el('span', 'sp-chat-launch__dot');
  dot.setAttribute('aria-hidden', 'true');
  var label = el('span', 'sp-chat-launch__label', cfg.title);
  var badge = el('span', 'sp-chat-launch__badge');
  badge.hidden = true;
  launch.appendChild(dot); launch.appendChild(label); launch.appendChild(badge);

  var panel = el('section', 'sp-chat-panel');
  panel.id = 'sp-chat-panel';
  panel.setAttribute('role', 'dialog');
  panel.setAttribute('aria-labelledby', 'sp-chat-title');
  panel.hidden = true;
  var head = el('div', 'sp-chat-panel__head');
  var h = el('h2', 'sp-chat-panel__title', cfg.title);
  h.id = 'sp-chat-title';
  var status = el('p', 'sp-chat-panel__status');
  status.setAttribute('role', 'status');
  var close = el('button', 'sp-chat-panel__close');
  close.type = 'button';
  close.setAttribute('aria-label', T.close || 'Close');
  close.textContent = '×';
  var titles = el('div');
  titles.appendChild(h); titles.appendChild(status);
  head.appendChild(titles); head.appendChild(close);
  var body = el('div', 'sp-chat-panel__body');
  var foot = el('div', 'sp-chat-panel__links');
  panel.appendChild(head); panel.appendChild(body); panel.appendChild(foot);
  host.appendChild(launch); host.appendChild(panel);
  host.hidden = false;
  document.documentElement.classList.add('sp-has-chat');

  // other ways to reach us
  var links = cfg.links || {};
  if (Object.keys(links).length) {
    foot.appendChild(el('p', 'sp-chat-panel__links-title', T.other));
    Object.keys(links).forEach(function (k) {
      var a = el('a', 'sp-chat-link sp-chat-link--' + k, T[k] || k);
      a.href = links[k]; a.target = '_blank'; a.rel = 'noopener noreferrer';
      foot.appendChild(a);
    });
  } else {
    foot.hidden = true;
  }

  function setOnline(on) {
    launch.classList.toggle('is-online', !!on);
    dot.title = on ? T.online : T.offlineTitle;
  }

  // ---- open / close
  function openPanel() {
    panelOpen = true;
    panel.hidden = false;
    launch.setAttribute('aria-expanded', 'true');
    unread = 0; badge.hidden = true;
    render();
    schedule(0);
  }
  function closePanel(focusButton) {
    panelOpen = false;
    panel.hidden = true;
    launch.setAttribute('aria-expanded', 'false');
    if (focusButton) launch.focus();
    schedule();
  }
  launch.addEventListener('click', function () { panelOpen ? closePanel(false) : openPanel(); });
  // 4.8.9: links marked data-sp-chat-open (the "Ask a librarian" link of the toolbar header) open the panel instead of their page
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('[data-sp-chat-open]') : null;
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button > 0) return;
    e.preventDefault();
    if (!panelOpen) openPanel();
  });
  close.addEventListener('click', function () { closePanel(true); });
  panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); closePanel(true); } });

  function focusFirst() {
    var f = body.querySelector('textarea, input:not([type=hidden]):not([tabindex="-1"]), button');
    if (f) f.focus();
  }

  // ---- what the panel shows
  function render() {
    body.textContent = '';
    if (cfg.mode === 'libchat') {
      status.textContent = '';
      var box = el('div', 'sp-chat-libchat');
      box.id = cfg.libchatId;
      body.appendChild(box);
      if (!libLoaded && cfg.libchat) {
        libLoaded = true;
        var s = document.createElement('script');
        s.src = cfg.libchat; s.async = true;
        document.body.appendChild(s);
      }
      return;
    }
    if (cfg.mode === 'links') {
      status.textContent = '';
      if (cfg.welcome) body.appendChild(el('p', 'sp-chat-panel__text', cfg.welcome));
      return;
    }
    if (state) { renderChat(); return; }
    status.textContent = T.loading;
    fetch(cfg.endpoint + '?action=status', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        setOnline(j.online);
        if (state) return;
        status.textContent = j.online ? T.online : (T.offlineTitle + (j.hours ? ' · ' + j.hours : ''));
        body.textContent = '';
        if (j.online) renderStart(); else body.appendChild(el('p', 'sp-chat-panel__text', cfg.offline));
      })
      .catch(function () { status.textContent = T.error; });
  }

  function field(tag, id, labelText, attrs) {
    var wrap = el('div', 'sp-chat-field');
    var l = el('label', null, labelText);
    l.htmlFor = id;
    var f = document.createElement(tag);
    f.id = id;
    Object.keys(attrs || {}).forEach(function (k) { f.setAttribute(k, attrs[k]); });
    wrap.appendChild(l); wrap.appendChild(f);
    return wrap;
  }

  function renderStart() {
    var form = el('form', 'sp-chat-start');
    if (cfg.welcome) form.appendChild(el('p', 'sp-chat-panel__text', cfg.welcome));
    form.appendChild(field('input', 'sp-chat-name', T.name, { type: 'text', maxlength: '60', autocomplete: 'name' }));
    if (cfg.askEmail) form.appendChild(field('input', 'sp-chat-email', T.email, { type: 'email', maxlength: '254', autocomplete: 'email' }));
    form.appendChild(field('textarea', 'sp-chat-question', T.question, { rows: '3', maxlength: '2000', required: 'required' }));
    var trap = document.createElement('input');
    trap.type = 'text'; trap.name = 'sp_website'; trap.tabIndex = -1; trap.autocomplete = 'off';
    trap.className = 'sp-chat-trap'; trap.setAttribute('aria-hidden', 'true');
    form.appendChild(trap);
    var btn = el('button', 'sp-button sp-chat-btn', T.start);
    btn.type = 'submit';
    form.appendChild(btn);
    var msg = el('p', 'sp-chat-error');
    msg.setAttribute('role', 'alert');
    form.appendChild(msg);
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var q = form.querySelector('#sp-chat-question').value.trim();
      if (!q) { form.querySelector('#sp-chat-question').focus(); return; }
      btn.disabled = true;
      var data = { question: q, name: form.querySelector('#sp-chat-name').value, email: cfg.askEmail ? form.querySelector('#sp-chat-email').value : '', sp_website: trap.value };
      post('start', data).then(function (r) {
        btn.disabled = false;
        if (r.json.result === 'ok') {
          state = { id: r.json.session, token: r.json.token, after: 0, status: 'waiting' };
          lastId = 0; save(); renderChat(); schedule(0);
        } else if (r.json.result === 'offline') {
          render();
        } else {
          msg.textContent = r.json.result === 'busy' ? T.busy : T.error;
        }
      });
    });
    body.appendChild(form);
    focusFirst();
  }

  var log = null, replyForm = null;
  function renderChat() {
    body.textContent = '';
    status.textContent = state.status === 'waiting' ? T.waiting : (state.status === 'closed' ? T.ended : T.inProgress);
    log = el('ol', 'sp-chat-log');
    log.setAttribute('aria-live', 'polite');
    log.setAttribute('aria-label', cfg.title);
    body.appendChild(log);
    lastId = 0;
    if (state.status === 'closed') { renderEnded(); poll(); return; }
    replyForm = el('form', 'sp-chat-reply');
    var f = field('textarea', 'sp-chat-message', T.message, { rows: '2', maxlength: '2000' });
    replyForm.appendChild(f);
    var row = el('div', 'sp-chat-row');
    var send = el('button', 'sp-button sp-chat-btn', T.send);
    send.type = 'submit';
    var end = el('button', 'sp-button sp-chat-btn sp-chat-btn--secondary', T.end);
    end.type = 'button';
    row.appendChild(send); row.appendChild(end);
    replyForm.appendChild(row);
    var ta = f.querySelector('textarea');
    ta.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); replyForm.requestSubmit ? replyForm.requestSubmit() : send.click(); }
    });
    replyForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var v = ta.value.trim();
      if (!v) return;
      ta.value = '';
      post('send', { session: state.id, body: v }, true).then(function (r) {
        if (r.json.result !== 'ok') ta.value = v;
        poll();
      });
    });
    end.addEventListener('click', function () {
      if (!window.confirm(T.endConfirm)) return;
      post('close', { session: state.id }, true).then(function () { poll(); });
    });
    body.appendChild(replyForm);
    poll();
    ta.focus();
  }

  function renderEnded() {
    if (body.querySelector('.sp-chat-rate')) return;
    if (replyForm) { replyForm.remove(); replyForm = null; }
    var box = el('div', 'sp-chat-rate');
    var fs = el('fieldset');
    fs.appendChild(el('legend', null, T.rate));
    for (var i = 1; i <= 5; i++) {
      (function (n) {
        var b = el('button', 'sp-chat-star', '★');
        b.type = 'button';
        b.setAttribute('aria-label', (T.stars || '%d of 5').replace('%d', n));
        b.addEventListener('click', function () {
          post('close', { session: state.id, rating: n }, true).then(function () { fs.replaceWith(el('p', 'sp-chat-panel__text', T.thanks)); });
        });
        fs.appendChild(b);
      })(i);
    }
    box.appendChild(fs);
    var again = el('button', 'sp-button sp-chat-btn sp-chat-btn--secondary', T.newChat);
    again.type = 'button';
    again.addEventListener('click', function () { state = null; save(); stop(); render(); });
    box.appendChild(again);
    body.appendChild(box);
  }

  function linkify(node, s) {
    String(s).split(/(https?:\/\/[^\s<>"']+)/g).forEach(function (p, i) {
      if (i % 2) { var a = el('a', null, p); a.href = p; a.target = '_blank'; a.rel = 'noopener noreferrer'; node.appendChild(a); }
      else p.split('\n').forEach(function (line, j) { if (j) node.appendChild(document.createElement('br')); node.appendChild(document.createTextNode(line)); });
    });
  }
  function addMessage(m) {
    if (!log) return;
    var li = el('li', 'sp-chat-msg sp-chat-msg--' + (m.from === 'staff' || m.from === 'visitor' ? m.from : 'system'));
    if (m.from !== 'system') li.appendChild(el('span', 'sp-chat-msg__meta', (m.from === 'visitor' ? T.you : (m.name || T.librarian)) + ' · ' + m.at));
    var b = el('span', 'sp-chat-msg__body');
    linkify(b, m.body);
    li.appendChild(b);
    log.appendChild(li);
    log.scrollTop = log.scrollHeight;
  }

  // ---- network
  function post(action, data, withToken) {
    var fd = new URLSearchParams();
    fd.append('action', action);
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    var headers = { Accept: 'application/json', 'X-Requested-With': 'sp-chat' };
    if (withToken && state) headers['X-Chat-Token'] = state.token;
    return fetch(cfg.endpoint, { method: 'POST', body: fd, headers: headers, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { status: r.status, json: j || {} }; }); })
      .catch(function () { return { status: 0, json: {} }; });
  }

  function poll() {
    if (!state || polling) return Promise.resolve();
    polling = true;
    var url = cfg.endpoint + '?action=poll&session=' + encodeURIComponent(state.id) + '&after=' + (log ? lastId : 0);
    return fetch(url, { headers: { Accept: 'application/json', 'X-Chat-Token': state.token }, credentials: 'same-origin' })
      .then(function (r) {
        if (r.status === 404) { state = null; save(); stop(); if (panelOpen) render(); return null; }
        return r.json();
      })
      .then(function (j) {
        polling = false;
        if (!j || !state) return;
        var fresh = 0;
        (j.messages || []).forEach(function (m) {
          if (m.id <= lastId) return;
          if (panelOpen) addMessage(m);
          lastId = m.id;
          if (m.from === 'staff') fresh++;
        });
        if (state.status === 'waiting' && j.status === 'active') status.textContent = T.connected;
        else if (j.status === 'waiting') status.textContent = T.waiting;
        state.status = j.status;
        state.after = lastId;
        save();
        setOnline(j.online);
        if (!panelOpen && fresh) { unread += fresh; badge.textContent = String(unread); badge.hidden = false; }
        if (j.status === 'closed') { status.textContent = T.ended; if (panelOpen) renderEnded(); stop(); }
      })
      .catch(function () { polling = false; });
  }
  function stop() { clearTimeout(timer); timer = null; }
  function schedule(delay) {
    stop();
    if (!state || state.status === 'closed') return;
    timer = setTimeout(function () { poll().then(function () { schedule(); }); }, delay != null ? delay : (panelOpen && !document.hidden ? 3000 : 10000));
  }

  // a chat started on another page of this tab goes on
  if (state) {
    label.textContent = cfg.title;
    setOnline(true);
    if (state.status !== 'closed') schedule(0);
  } else if (cfg.mode === 'builtin') {
    fetch(cfg.endpoint + '?action=status', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); }).then(function (j) { setOnline(j.online); }).catch(function () {});
  }
})();
