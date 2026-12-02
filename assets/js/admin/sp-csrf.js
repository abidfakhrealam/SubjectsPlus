/*
 * Staff pages: send the session's CSRF token with every same-origin request that changes data, so
 * control/includes/header.php can require it ($sp_csrf_tokens, config.php). Loaded first in the head
 * of every staff page, before jQuery, so all later requests are covered:
 *   - forms (method="post"): a hidden sp_csrf field is added when they are submitted, also by form.submit()
 *   - XMLHttpRequest (jQuery $.ajax / $.post / .load, Dropzone …) and fetch(): an X-CSRF-Token header
 * The token comes from <meta name="sp-csrf">. GET requests are left alone.
 */
(function () {
  'use strict';
  var meta = document.querySelector('meta[name="sp-csrf"]');
  var token = meta ? meta.getAttribute('content') : '';
  if (!token) {
    return;
  }
  var SAFE = /^(GET|HEAD|OPTIONS)$/i;

  function sameOrigin(url) {
    try {
      return new URL(url, document.baseURI).origin === window.location.origin;
    } catch (e) {
      return false;
    }
  }

  // forms
  function addField(form) {
    if (!form || (form.getAttribute('method') || 'get').toLowerCase() !== 'post') {
      return;
    }
    if (!sameOrigin(form.getAttribute('action') || window.location.href)) {
      return;
    }
    var f = form.querySelector('input[name="sp_csrf"]');
    if (!f) {
      f = document.createElement('input');
      f.type = 'hidden';
      f.name = 'sp_csrf';
      form.appendChild(f);
    }
    f.value = token;
  }
  document.addEventListener('submit', function (e) { addField(e.target); }, true);
  var nativeSubmit = HTMLFormElement.prototype.submit;
  HTMLFormElement.prototype.submit = function () {
    addField(this);
    return nativeSubmit.apply(this, arguments);
  };

  // XMLHttpRequest
  var open = XMLHttpRequest.prototype.open;
  var send = XMLHttpRequest.prototype.send;
  XMLHttpRequest.prototype.open = function (method, url) {
    this._spMethod = String(method || 'GET');
    this._spUrl = String(url || '');
    return open.apply(this, arguments);
  };
  XMLHttpRequest.prototype.send = function () {
    if (!SAFE.test(this._spMethod || 'GET') && sameOrigin(this._spUrl)) {
      try { this.setRequestHeader('X-CSRF-Token', token); } catch (e) { /* already sent */ }
    }
    return send.apply(this, arguments);
  };

  // fetch()
  if (window.fetch) {
    var nativeFetch = window.fetch;
    window.fetch = function (input, init) {
      init = init || {};
      var method = init.method || (input && input.method) || 'GET';
      var url = typeof input === 'string' ? input : (input && input.url) || '';
      if (!SAFE.test(method) && sameOrigin(url)) {
        var h = new Headers(init.headers || (input && input.headers) || {});
        h.set('X-CSRF-Token', token);
        init.headers = h;
      }
      return nativeFetch.call(this, input, init);
    };
  }
})();
