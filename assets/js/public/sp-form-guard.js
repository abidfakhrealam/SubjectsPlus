/* Public form protection (4.8.6), see lib/SubjectsPlus/Control/FormGuard.php.
   Built-in check: find a number n so that SHA-256("<nonce>:<n>") starts with <bits> zero bits. It runs in small
   steps while the visitor types (no puzzle, nothing sent anywhere); a form sent before it is done waits for it.
   reCAPTCHA v3: asks Google for a token when the form is sent. SHA-256 is written out here because
   crypto.subtle only exists on https:// pages. */
(function () {
  'use strict';
  var K = [0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
    0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
    0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
    0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
    0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
    0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
    0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
    0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2];
  var W = new Array(64);

  // first 32 bits of SHA-256 of an ASCII string (the nonce is base64url, the counter digits)
  function sha256first(str) {
    var n = str.length, words = [], i;
    for (i = 0; i < n; i++) { words[i >> 2] |= (str.charCodeAt(i) & 0xff) << (24 - (i % 4) * 8); }
    words[n >> 2] |= 0x80 << (24 - (n % 4) * 8);
    var len = ((n + 8) >> 6) * 16 + 16;
    for (i = 0; i < len; i++) { words[i] = words[i] | 0; }
    words[len - 1] = n * 8;
    var h0 = 0x6a09e667, h1 = 0xbb67ae85, h2 = 0x3c6ef372, h3 = 0xa54ff53a, h4 = 0x510e527f, h5 = 0x9b05688c, h6 = 0x1f83d9ab, h7 = 0x5be0cd19;
    for (var b = 0; b < len; b += 16) {
      var a = h0, bb = h1, c = h2, d = h3, e = h4, f = h5, g = h6, h = h7, t1, t2, j;
      for (j = 0; j < 64; j++) {
        if (j < 16) { W[j] = words[b + j]; } else {
          var x = W[j - 15], y = W[j - 2];
          W[j] = (((x >>> 7) | (x << 25)) ^ ((x >>> 18) | (x << 14)) ^ (x >>> 3)) + W[j - 7] +
            (((y >>> 17) | (y << 15)) ^ ((y >>> 19) | (y << 13)) ^ (y >>> 10)) + W[j - 16] | 0;
        }
        t1 = h + (((e >>> 6) | (e << 26)) ^ ((e >>> 11) | (e << 21)) ^ ((e >>> 25) | (e << 7))) + ((e & f) ^ (~e & g)) + K[j] + W[j] | 0;
        t2 = (((a >>> 2) | (a << 30)) ^ ((a >>> 13) | (a << 19)) ^ ((a >>> 22) | (a << 10))) + ((a & bb) ^ (a & c) ^ (bb & c)) | 0;
        h = g; g = f; f = e; e = d + t1 | 0; d = c; c = bb; bb = a; a = t1 + t2 | 0;
      }
      h0 = h0 + a | 0; h1 = h1 + bb | 0; h2 = h2 + c | 0; h3 = h3 + d | 0; h4 = h4 + e | 0; h5 = h5 + f | 0; h6 = h6 + g | 0; h7 = h7 + h | 0;
    }
    return h0 >>> 0;
  }

  function solve(field, done) {
    var nonce = field.getAttribute('data-sp-pow');
    var bits = parseInt(field.getAttribute('data-sp-pow-bits'), 10) || 14;
    var limit = Math.pow(2, 32 - bits), counter = 0;
    (function step() {
      var end = counter + 4000;
      for (; counter < end; counter++) {
        if (sha256first(nonce + ':' + counter) < limit) { field.value = String(counter); done(); return; }
      }
      setTimeout(step, 0);
    })();
  }

  // send again with the button that was pressed (its name/value is part of what the page expects)
  function send(form, submitter) {
    if (form.requestSubmit) { try { form.requestSubmit(submitter && submitter.form === form ? submitter : undefined); return; } catch (e) { /* fall through */ } }
    if (submitter && submitter.name) {
      var h = document.createElement('input');
      h.type = 'hidden'; h.name = submitter.name; h.value = submitter.value;
      form.appendChild(h);
    }
    form.submit();
  }

  function setupPow(field) {
    var form = field.form;
    if (!form || field.getAttribute('data-sp-pow-ready')) { return; }
    field.setAttribute('data-sp-pow-ready', '1');
    var status = form.querySelector('[data-sp-pow-status]');
    var ready = false, waiting = false, submitter = null;
    solve(field, function () {
      ready = true;
      if (waiting) {
        if (status) { status.hidden = true; }
        send(form, submitter);
      }
    });
    form.addEventListener('submit', function (ev) {
      if (ready) { return; }
      ev.preventDefault();
      waiting = true;
      submitter = ev.submitter || null;
      if (status) { status.hidden = false; status.textContent = status.getAttribute('data-sp-wait') || 'Checking the form… it will be sent in a moment.'; }
    });
  }

  function setupRecaptcha(field) {
    var form = field.form;
    if (!form || field.getAttribute('data-sp-recaptcha-ready')) { return; }
    field.setAttribute('data-sp-recaptcha-ready', '1');
    var key = field.getAttribute('data-sp-recaptcha'), action = field.getAttribute('data-sp-recaptcha-action') || 'submit', sent = false;
    form.addEventListener('submit', function (ev) {
      if (sent) { return; }
      ev.preventDefault();
      if (!window.grecaptcha) { return; }
      var submitter = ev.submitter || null;
      window.grecaptcha.ready(function () {
        window.grecaptcha.execute(key, { action: action }).then(function (token) {
          field.value = token; sent = true;
          send(form, submitter);
        });
      });
    });
  }

  function init() {
    Array.prototype.forEach.call(document.querySelectorAll('input[data-sp-pow]'), setupPow);
    Array.prototype.forEach.call(document.querySelectorAll('input[data-sp-recaptcha]'), setupRecaptcha);
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
}());
